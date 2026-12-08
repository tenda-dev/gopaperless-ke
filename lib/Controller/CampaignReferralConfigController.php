<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Controller;

use OCA\Libresign\Db\CampaignMapper;
use OCA\Libresign\Exception\Campaign\CampaignNotFoundException;
use OCA\Libresign\Service\Campaign\CampaignAccessService;
use OCA\Libresign\Service\Campaign\CampaignReferralConfigService;
use OCA\Libresign\Service\Campaign\ReferralConfigInput;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * Referral configuration of a Campaign. Kept apart from the Campaign
 * lifecycle endpoints because the two change for different reasons.
 */
class CampaignReferralConfigController extends ACampaignController {
	public function __construct(
		IRequest $request,
		IUserSession $userSession,
		CampaignAccessService $access,
		LoggerInterface $logger,
		private CampaignReferralConfigService $referralConfig,
		private CampaignMapper $campaignMapper,
	) {
		parent::__construct($request, $userSession, $access, $logger);
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[ApiRoute(verb: 'GET', url: '/api/{apiVersion}/admin/campaigns/{id}/referral-config', requirements: ['apiVersion' => '(v1)', 'id' => '\d+'])]
	public function show(int $id): DataResponse {
		return $this->manage(function () use ($id): DataResponse {
			if ($this->campaignMapper->findById($id) === null) {
				throw new CampaignNotFoundException('Campaign not found');
			}
			$config = $this->referralConfig->get($id);

			return new DataResponse([
				'success' => true,
				'referralConfig' => $config === null ? null : $this->serializeReferralConfig($config),
			]);
		});
	}

	/**
	 * Lifetimes are in seconds. Editable while the campaign is a draft only.
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'PUT', url: '/api/{apiVersion}/admin/campaigns/{id}/referral-config', requirements: ['apiVersion' => '(v1)', 'id' => '\d+'])]
	public function save(
		int $id,
		string $qualifyingAction,
		string $rewardProductCode,
		int $rewardUses,
		int $referralTokenTtl,
		int $attributionWindow,
		?int $maxConversionsPerInvitation = null,
		?int $maxRewardsPerCampaign = null,
	): DataResponse {
		return $this->manage(function () use ($id, $qualifyingAction, $rewardProductCode, $rewardUses, $referralTokenTtl, $attributionWindow, $maxConversionsPerInvitation, $maxRewardsPerCampaign): DataResponse {
			$config = $this->referralConfig->save($id, new ReferralConfigInput(
				strtoupper(trim($qualifyingAction)),
				strtoupper(trim($rewardProductCode)),
				$rewardUses,
				$referralTokenTtl,
				$attributionWindow,
				$maxConversionsPerInvitation,
				$maxRewardsPerCampaign,
			));

			return new DataResponse(['success' => true, 'referralConfig' => $this->serializeReferralConfig($config)]);
		});
	}
}
