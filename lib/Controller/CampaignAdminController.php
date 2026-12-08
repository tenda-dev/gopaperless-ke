<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Controller;

use OCA\Libresign\Db\Campaign;
use OCA\Libresign\Db\CampaignMapper;
use OCA\Libresign\Enum\Campaign\CampaignStatus;
use OCA\Libresign\Exception\Campaign\CampaignNotFoundException;
use OCA\Libresign\Exception\Campaign\InvalidCampaignException;
use OCA\Libresign\Service\Campaign\CampaignAccessService;
use OCA\Libresign\Service\Campaign\CampaignOfferService;
use OCA\Libresign\Service\Campaign\CampaignReferralConfigService;
use OCA\Libresign\Service\Campaign\CampaignService;
use OCA\Libresign\Service\Campaign\CampaignTypeCatalogue;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * Campaign lifecycle and the Offers a Campaign promotes. Translates HTTP to
 * the Campaign services; the rules live there.
 */
class CampaignAdminController extends ACampaignController {
	public function __construct(
		IRequest $request,
		IUserSession $userSession,
		CampaignAccessService $access,
		LoggerInterface $logger,
		private CampaignService $campaigns,
		private CampaignMapper $campaignMapper,
		private CampaignOfferService $campaignOffers,
		private CampaignReferralConfigService $referralConfig,
		private CampaignTypeCatalogue $typeCatalogue,
	) {
		parent::__construct($request, $userSession, $access, $logger);
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[ApiRoute(verb: 'GET', url: '/api/{apiVersion}/admin/campaigns', requirements: ['apiVersion' => '(v1)'])]
	public function list(): DataResponse {
		return $this->manage(fn (): DataResponse => new DataResponse([
			'success' => true,
			'campaigns' => array_map($this->presentCampaign(...), $this->campaignMapper->listAll()),
		]));
	}

	/**
	 * The canonical campaign types that can be created, with the state of each.
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[ApiRoute(verb: 'GET', url: '/api/{apiVersion}/admin/campaigns/types', requirements: ['apiVersion' => '(v1)'])]
	public function types(): DataResponse {
		return $this->manage(fn (): DataResponse => new DataResponse(['success' => true, 'types' => $this->typeCatalogue->types()]));
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[ApiRoute(verb: 'GET', url: '/api/{apiVersion}/admin/campaigns/{id}', requirements: ['apiVersion' => '(v1)', 'id' => '\d+'])]
	public function show(int $id): DataResponse {
		return $this->manage(function () use ($id): DataResponse {
			$campaign = $this->campaignMapper->findById($id) ?? throw new CampaignNotFoundException('Campaign not found');
			$config = $this->referralConfig->get($id);

			return new DataResponse([
				'success' => true,
				'campaign' => $this->presentCampaign($campaign),
				'referralConfig' => $config === null ? null : $this->serializeReferralConfig($config),
				'offers' => array_map($this->serializeCampaignOffer(...), $this->campaignOffers->listActive($id)),
			]);
		});
	}

	#[NoAdminRequired]
	#[ApiRoute(verb: 'POST', url: '/api/{apiVersion}/admin/campaigns', requirements: ['apiVersion' => '(v1)'])]
	public function create(string $code, string $name, ?string $startsAt = null, ?string $endsAt = null): DataResponse {
		return $this->manage(function () use ($code, $name, $startsAt, $endsAt): DataResponse {
			$userId = $this->userSession->getUser()?->getUID() ?? throw new InvalidCampaignException('Not signed in');
			$this->typeCatalogue->assertFunctionalityAvailable(trim($code));
			$campaign = $this->campaigns->createDraft($code, $name, $userId, $this->parseDate($startsAt), $this->parseDate($endsAt));

			return new DataResponse(['success' => true, 'campaign' => $this->presentCampaign($campaign)]);
		});
	}

	#[NoAdminRequired]
	#[ApiRoute(verb: 'PUT', url: '/api/{apiVersion}/admin/campaigns/{id}', requirements: ['apiVersion' => '(v1)', 'id' => '\d+'])]
	public function update(int $id, string $name, ?string $startsAt = null, ?string $endsAt = null): DataResponse {
		return $this->manage(fn (): DataResponse => new DataResponse([
			'success' => true,
			'campaign' => $this->presentCampaign($this->campaigns->update($id, $name, $this->parseDate($startsAt), $this->parseDate($endsAt))),
		]));
	}

	/**
	 * Display name only, for a draft or an active campaign.
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'PUT', url: '/api/{apiVersion}/admin/campaigns/{id}/name', requirements: ['apiVersion' => '(v1)', 'id' => '\d+'])]
	public function rename(int $id, string $name): DataResponse {
		return $this->manage(fn (): DataResponse => new DataResponse([
			'success' => true,
			'campaign' => $this->presentCampaign($this->campaigns->rename($id, $name)),
		]));
	}

	#[NoAdminRequired]
	#[ApiRoute(verb: 'POST', url: '/api/{apiVersion}/admin/campaigns/{id}/activate', requirements: ['apiVersion' => '(v1)', 'id' => '\d+'])]
	public function activate(int $id): DataResponse {
		return $this->manage(fn (): DataResponse => new DataResponse([
			'success' => true,
			'campaign' => $this->presentCampaign($this->campaigns->activate($id)),
		]));
	}

	#[NoAdminRequired]
	#[ApiRoute(verb: 'POST', url: '/api/{apiVersion}/admin/campaigns/{id}/retire', requirements: ['apiVersion' => '(v1)', 'id' => '\d+'])]
	public function retire(int $id): DataResponse {
		return $this->manage(fn (): DataResponse => new DataResponse([
			'success' => true,
			'campaign' => $this->presentCampaign($this->campaigns->retire($id)),
		]));
	}

	#[NoAdminRequired]
	#[ApiRoute(verb: 'POST', url: '/api/{apiVersion}/admin/campaigns/{id}/offers', requirements: ['apiVersion' => '(v1)', 'id' => '\d+'])]
	public function associateOffer(int $id, int $offerId): DataResponse {
		return $this->manage(fn (): DataResponse => new DataResponse([
			'success' => true,
			'offer' => $this->serializeCampaignOffer($this->campaignOffers->associate($id, $offerId)),
		]));
	}

	#[NoAdminRequired]
	#[ApiRoute(verb: 'DELETE', url: '/api/{apiVersion}/admin/campaigns/{id}/offers/{offerId}', requirements: ['apiVersion' => '(v1)', 'id' => '\d+', 'offerId' => '\d+'])]
	public function dissociateOffer(int $id, int $offerId): DataResponse {
		return $this->manage(function () use ($id, $offerId): DataResponse {
			$this->campaignOffers->dissociate($id, $offerId);

			return new DataResponse(['success' => true]);
		});
	}

	/**
	 * The campaign plus whether (and, if not, why not) it can be activated, so
	 * the interface explains an unavailable Activate without restating rules.
	 *
	 * @return array<string, mixed>
	 */
	private function presentCampaign(Campaign $campaign): array {
		$blockers = $this->campaigns->activationBlockers($campaign);

		return $this->serializeCampaign($campaign) + [
			'activation' => [
				'ready' => $campaign->getStatusEnum() === CampaignStatus::DRAFT && $blockers === [],
				'blockers' => $blockers,
			],
		];
	}
}
