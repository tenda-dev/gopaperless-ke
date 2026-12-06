<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Controller;

use OCA\Libresign\Db\CampaignMapper;
use OCA\Libresign\Exception\Campaign\CampaignNotFoundException;
use OCA\Libresign\Exception\Campaign\InvalidCampaignException;
use OCA\Libresign\Service\Campaign\CampaignAccessService;
use OCA\Libresign\Service\Campaign\CampaignOfferService;
use OCA\Libresign\Service\Campaign\CampaignReferralConfigService;
use OCA\Libresign\Service\Campaign\CampaignService;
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
	) {
		parent::__construct($request, $userSession, $access, $logger);
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[ApiRoute(verb: 'GET', url: '/api/{apiVersion}/admin/campaigns', requirements: ['apiVersion' => '(v1)'])]
	public function list(): DataResponse {
		return $this->manage(fn (): DataResponse => new DataResponse([
			'success' => true,
			'campaigns' => array_map($this->serializeCampaign(...), $this->campaignMapper->listAll()),
		]));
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
				'campaign' => $this->serializeCampaign($campaign),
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
			$campaign = $this->campaigns->createDraft($code, $name, $userId, $this->parseDate($startsAt), $this->parseDate($endsAt));

			return new DataResponse(['success' => true, 'campaign' => $this->serializeCampaign($campaign)]);
		});
	}

	#[NoAdminRequired]
	#[ApiRoute(verb: 'PUT', url: '/api/{apiVersion}/admin/campaigns/{id}', requirements: ['apiVersion' => '(v1)', 'id' => '\d+'])]
	public function update(int $id, string $name, ?string $startsAt = null, ?string $endsAt = null): DataResponse {
		return $this->manage(fn (): DataResponse => new DataResponse([
			'success' => true,
			'campaign' => $this->serializeCampaign($this->campaigns->update($id, $name, $this->parseDate($startsAt), $this->parseDate($endsAt))),
		]));
	}

	#[NoAdminRequired]
	#[ApiRoute(verb: 'POST', url: '/api/{apiVersion}/admin/campaigns/{id}/activate', requirements: ['apiVersion' => '(v1)', 'id' => '\d+'])]
	public function activate(int $id): DataResponse {
		return $this->manage(fn (): DataResponse => new DataResponse([
			'success' => true,
			'campaign' => $this->serializeCampaign($this->campaigns->activate($id)),
		]));
	}

	#[NoAdminRequired]
	#[ApiRoute(verb: 'POST', url: '/api/{apiVersion}/admin/campaigns/{id}/retire', requirements: ['apiVersion' => '(v1)', 'id' => '\d+'])]
	public function retire(int $id): DataResponse {
		return $this->manage(fn (): DataResponse => new DataResponse([
			'success' => true,
			'campaign' => $this->serializeCampaign($this->campaigns->retire($id)),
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
}
