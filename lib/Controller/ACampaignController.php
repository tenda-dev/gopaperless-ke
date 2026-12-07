<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Controller;

use OCA\Libresign\AppInfo\Application;
use OCA\Libresign\Db\Campaign;
use OCA\Libresign\Db\CampaignOffer;
use OCA\Libresign\Db\CampaignReferralConfig;
use OCA\Libresign\Exception\Campaign\CampaignExistsException;
use OCA\Libresign\Exception\Campaign\CampaignNotFoundException;
use OCA\Libresign\Exception\Campaign\CampaignRuleException;
use OCA\Libresign\Exception\Campaign\InvalidCampaignException;
use OCA\Libresign\Exception\LibresignException;
use OCA\Libresign\Service\Campaign\CampaignAccessService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\DataResponse;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * Shared behaviour of the campaign management endpoints: the access gate runs
 * before anything else, and domain failures map to one response shape.
 *
 * The endpoints are #[NoAdminRequired] because members of `campaign_managers`
 * are not Nextcloud administrators; the gate in manage() is therefore the
 * authorization boundary and must wrap every endpoint body.
 *
 * Order of checks: access (403) first, then request validation, so an
 * unauthorized caller learns nothing about the parameter rules.
 */
abstract class ACampaignController extends AEnvironmentAwareController {
	public function __construct(
		IRequest $request,
		protected IUserSession $userSession,
		protected CampaignAccessService $access,
		protected LoggerInterface $logger,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/**
	 * @param callable(): DataResponse $work
	 */
	protected function manage(callable $work): DataResponse {
		try {
			$this->access->assertManage($this->userSession->getUser());
		} catch (LibresignException) {
			return new DataResponse(['success' => false, 'error' => 'Forbidden'], Http::STATUS_FORBIDDEN);
		}

		try {
			return $work();
		} catch (CampaignExistsException $e) {
			return new DataResponse([
				'success' => false,
				'code' => 'CAMPAIGN_EXISTS',
				'error' => $e->getMessage(),
				'existing' => $e->existing === null ? null : [
					'id' => $e->existing->getId(),
					'uuid' => $e->existing->getUuid(),
					'status' => $e->existing->getStatusEnum()->value,
				],
			], Http::STATUS_CONFLICT);
		} catch (CampaignRuleException $e) {
			return new DataResponse(['success' => false, 'code' => $e->errorCode, 'error' => $e->getMessage()] + $e->context, $e->httpStatus);
		} catch (InvalidCampaignException $e) {
			return new DataResponse(['success' => false, 'code' => 'INVALID_CAMPAIGN', 'error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		} catch (CampaignNotFoundException) {
			return new DataResponse(['success' => false, 'code' => 'CAMPAIGN_NOT_FOUND', 'error' => 'Campaign not found'], Http::STATUS_NOT_FOUND);
		} catch (\Throwable $e) {
			$this->logger->error('Campaign administration failed', ['exception' => $e]);

			return new DataResponse(['success' => false, 'error' => 'The request could not be completed.'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}
	}

	protected function parseDate(?string $value): ?\DateTimeImmutable {
		if ($value === null || trim($value) === '') {
			return null;
		}
		try {
			return new \DateTimeImmutable($value);
		} catch (\Exception) {
			throw new InvalidCampaignException('Invalid date: ' . $value);
		}
	}

	/**
	 * @return array<string, mixed>
	 */
	protected function serializeCampaign(Campaign $campaign): array {
		return [
			'id' => $campaign->getId(),
			'uuid' => $campaign->getUuid(),
			'code' => $campaign->getCode(),
			// Derived from the code, never stored: the interface renders it and
			// holds no copy of which code means what.
			'purpose' => $campaign->getPurpose()->value,
			'canonical' => $campaign->getCanonical() !== null,
			'name' => $campaign->getName(),
			'status' => $campaign->getStatusEnum()->value,
			'startsAt' => $campaign->getStartsAt()?->format(DATE_ATOM),
			'endsAt' => $campaign->getEndsAt()?->format(DATE_ATOM),
			'createdBy' => $campaign->getCreatedBy(),
			'createdAt' => $campaign->getCreatedAt()->format(DATE_ATOM),
			'updatedAt' => $campaign->getUpdatedAt()->format(DATE_ATOM),
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	protected function serializeReferralConfig(CampaignReferralConfig $config): array {
		return [
			'campaignId' => $config->getCampaignId(),
			'qualifyingAction' => $config->getQualifyingAction(),
			'beneficiary' => $config->getBeneficiary(),
			'rewardProductCode' => $config->getRewardProductCode(),
			'rewardUses' => $config->getRewardUses(),
			'referralTokenTtl' => $config->getReferralTokenTtl(),
			'attributionWindow' => $config->getAttributionWindow(),
			'maxConversionsPerInvitation' => $config->getMaxConversionsPerInvitation(),
			'maxRewardsPerCampaign' => $config->getMaxRewardsPerCampaign(),
			'updatedAt' => $config->getUpdatedAt()->format(DATE_ATOM),
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	protected function serializeCampaignOffer(CampaignOffer $link): array {
		return [
			'offerId' => $link->getOfferId(),
			'offerCode' => $link->getOfferCode(),
			'sort' => $link->getSort(),
		];
	}
}
