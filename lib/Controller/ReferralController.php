<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Controller;

use OCA\Libresign\AppInfo\Application;
use OCA\Libresign\Db\ReferralInvitation;
use OCA\Libresign\Exception\Campaign\CampaignNotFoundException;
use OCA\Libresign\Exception\Campaign\InvalidCampaignException;
use OCA\Libresign\Exception\Campaign\InvitationRenewalRequiredException;
use OCA\Libresign\Exception\Campaign\InvitationSendBusyException;
use OCA\Libresign\Exception\Campaign\InvitationSendFailedException;
use OCA\Libresign\Exception\Campaign\RecipientUnavailableException;
use OCA\Libresign\Exception\Campaign\ReferralLimitExceededException;
use OCA\Libresign\Exception\LibresignException;
use OCA\Libresign\Service\Campaign\CampaignAccessService;
use OCA\Libresign\Service\Referral\InvitationEmailService;
use OCA\Libresign\Service\Referral\InvitationSendResult;
use OCA\Libresign\Service\Referral\InvitationService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use OCP\AppFramework\Http\DataResponse;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * Referral links for the signed-in user. Any authenticated user may invite
 * while campaigns are enabled; managing campaigns is a separate permission.
 * The raw token appears only in the creation response.
 */
class ReferralController extends AEnvironmentAwareController {
	public function __construct(
		IRequest $request,
		private IUserSession $userSession,
		private CampaignAccessService $access,
		private InvitationService $invitations,
		private InvitationEmailService $emails,
		private LoggerInterface $logger,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[UserRateLimit(limit: 30, period: 60)]
	#[ApiRoute(verb: 'GET', url: '/api/{apiVersion}/referral/campaigns', requirements: ['apiVersion' => '(v1)'])]
	public function campaigns(): DataResponse {
		return $this->guard(function (): DataResponse {
			$campaigns = [];
			foreach ($this->invitations->availableCampaigns() as $entry) {
				$campaigns[] = [
					'uuid' => $entry['campaign']->getUuid(),
					'name' => $entry['campaign']->getName(),
					'rewardProductCode' => $entry['config']->getRewardProductCode(),
					'rewardUses' => $entry['config']->getRewardUses(),
					'qualifyingAction' => $entry['config']->getQualifyingAction(),
				];
			}

			return new DataResponse(['success' => true, 'campaigns' => $campaigns]);
		});
	}

	#[NoAdminRequired]
	#[UserRateLimit(limit: 10, period: 60)]
	#[ApiRoute(verb: 'POST', url: '/api/{apiVersion}/referral/invitations', requirements: ['apiVersion' => '(v1)'])]
	public function create(string $campaignUuid, ?string $recipientEmail = null, ?string $recipientName = null): DataResponse {
		return $this->guard(function () use ($campaignUuid, $recipientEmail, $recipientName): DataResponse {
			$recipientEmail = $recipientEmail === null ? '' : trim($recipientEmail);
			if ($recipientEmail === '') {
				$created = $this->invitations->create($campaignUuid, $this->userId());

				return new DataResponse([
					'success' => true,
					'invitation' => $this->serialize($created->invitation),
					// Shown once; the raw token is not stored and cannot be fetched again.
					'link' => $created->link,
				]);
			}

			return $this->sendResponse(fn () => $this->emails->createAndSend($campaignUuid, $this->userId(), $recipientEmail, trim((string)$recipientName)));
		});
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[UserRateLimit(limit: 30, period: 60)]
	#[ApiRoute(verb: 'GET', url: '/api/{apiVersion}/referral/invitations', requirements: ['apiVersion' => '(v1)'])]
	public function list(string $campaignUuid): DataResponse {
		return $this->guard(fn (): DataResponse => new DataResponse([
			'success' => true,
			'invitations' => array_map($this->serialize(...), $this->invitations->listForInviter($campaignUuid, $this->userId())),
		]));
	}

	/**
	 * Renews the inviter's own expired invitation (new link, same invitation)
	 * and sends it again when it was an email invitation.
	 */
	#[NoAdminRequired]
	#[UserRateLimit(limit: 10, period: 60)]
	#[ApiRoute(verb: 'POST', url: '/api/{apiVersion}/referral/invitations/{id}/renew', requirements: ['apiVersion' => '(v1)', 'id' => '\d+'])]
	public function renew(int $id, ?string $recipientName = null): DataResponse {
		return $this->guard(fn (): DataResponse => $this->sendResponse(
			fn () => $this->emails->renewAndSend($id, $this->userId(), trim((string)$recipientName)),
			renewed: true,
		));
	}

	#[NoAdminRequired]
	#[UserRateLimit(limit: 30, period: 60)]
	#[ApiRoute(verb: 'POST', url: '/api/{apiVersion}/referral/invitations/{id}/revoke', requirements: ['apiVersion' => '(v1)', 'id' => '\d+'])]
	public function revoke(int $id): DataResponse {
		return $this->guard(fn (): DataResponse => new DataResponse([
			'success' => true,
			'invitation' => $this->serialize($this->invitations->revoke($id, $this->userId())),
		]));
	}

	/**
	 * @param callable(): DataResponse $work
	 */
	/**
	 * One mapping of the send outcomes for an email invitation, shared by
	 * create and renew. Responses never carry transport errors, and the
	 * "cannot be invited" answer is one for every reason.
	 *
	 * @param callable(): InvitationSendResult $send
	 */
	private function sendResponse(callable $send, bool $renewed = false): DataResponse {
		try {
			$sent = $send();
		} catch (\InvalidArgumentException) {
			return new DataResponse(['success' => false, 'code' => 'INVALID_RECIPIENT', 'error' => 'Enter a valid email address.'], Http::STATUS_BAD_REQUEST);
		} catch (RecipientUnavailableException) {
			// The same answer for a registered address and for an address someone
			// else already invited, so neither can be probed.
			return new DataResponse(['success' => false, 'code' => 'RECIPIENT_UNAVAILABLE', 'error' => 'This address cannot be invited. Try a different email address.'], Http::STATUS_UNPROCESSABLE_ENTITY);
		} catch (InvitationRenewalRequiredException $e) {
			// The inviter's own invitation: safe to describe and to return.
			return new DataResponse([
				'success' => false,
				'code' => 'RENEWAL_REQUIRED',
				'error' => 'This invitation has expired. Renew it to send it again.',
				'invitation' => $this->serialize($e->invitation),
			], Http::STATUS_CONFLICT);
		} catch (InvitationSendBusyException) {
			return new DataResponse(['success' => false, 'code' => 'SEND_COOLDOWN', 'error' => 'This invitation was sent a moment ago. Wait a few minutes before sending it again.'], Http::STATUS_TOO_MANY_REQUESTS);
		} catch (ReferralLimitExceededException $e) {
			// Nothing was created.
			return new DataResponse(['success' => false, 'code' => $e->limit, 'error' => 'You have reached the daily invitation limit. Try again tomorrow.'], Http::STATUS_TOO_MANY_REQUESTS);
		} catch (InvitationSendFailedException $e) {
			if ($e->getPrevious() instanceof ReferralLimitExceededException) {
				// The invitation exists but no email was sent; its link can still be shared.
				return new DataResponse([
					'success' => false,
					'code' => $e->getPrevious()->limit,
					'error' => 'You have reached the daily email limit. Try again tomorrow.',
					'invitation' => $this->serialize($e->created->invitation),
					'link' => $e->created->link,
				], Http::STATUS_TOO_MANY_REQUESTS);
			}
			$this->logger->error('Invitation email was not handed off', ['exception' => $e->getPrevious() ?? $e]);
			// The invitation exists, so the inviter can still share its link; nothing was recorded as sent.
			return new DataResponse([
				'success' => false,
				'code' => 'SEND_FAILED',
				'error' => 'The invitation was created but the email could not be sent.',
				'invitation' => $this->serialize($e->created->invitation),
				'link' => $e->created->link,
			], Http::STATUS_BAD_GATEWAY);
		}

		$response = [
			'success' => true,
			'invitation' => $this->serialize($sent->created->invitation),
			'link' => $sent->created->link,
			'resent' => $sent->reused && !$renewed,
			'renewed' => $renewed,
		];
		// A renewed link-only invitation has no recipient and sends nothing.
		if (!$renewed || $sent->created->invitation->getRecipientEmail() !== null) {
			$response['emailHandedOff'] = true;
		}

		return new DataResponse($response);
	}

	private function guard(callable $work): DataResponse {
		try {
			$this->access->assertEnabled();
		} catch (LibresignException) {
			return new DataResponse(['success' => false, 'error' => 'Forbidden'], Http::STATUS_FORBIDDEN);
		}

		try {
			return $work();
		} catch (InvalidCampaignException $e) {
			return new DataResponse(['success' => false, 'code' => 'INVALID_CAMPAIGN', 'error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		} catch (CampaignNotFoundException $e) {
			return new DataResponse(['success' => false, 'code' => 'NOT_FOUND', 'error' => $e->getMessage()], Http::STATUS_NOT_FOUND);
		} catch (\Throwable $e) {
			$this->logger->error('Referral invitation request failed', ['exception' => $e]);

			return new DataResponse(['success' => false, 'error' => 'The request could not be completed.'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}
	}

	private function userId(): string {
		$uid = $this->userSession->getUser()?->getUID() ?? '';
		if ($uid === '') {
			throw new InvalidCampaignException('Not signed in');
		}

		return $uid;
	}

	/**
	 * @return array<string, mixed>
	 */
	private function serialize(ReferralInvitation $invitation): array {
		return [
			'id' => $invitation->getId(),
			'status' => $invitation->getStatus(),
			'tokenExpiresAt' => $invitation->getTokenExpiresAt()->format(DATE_ATOM),
			'createdAt' => $invitation->getCreatedAt()->format(DATE_ATOM),
		];
	}
}
