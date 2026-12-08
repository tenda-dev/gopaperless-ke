<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Service\Reward;

use OCA\Libresign\Db\CampaignReferralConfigMapper;
use OCA\Libresign\Db\CampaignReward;
use OCA\Libresign\Db\CampaignRewardMapper;
use OCA\Libresign\Enum\Referral\ReferralBeneficiary;
use OCA\Libresign\Enum\Reward\RewardOutcome;
use OCA\Libresign\Enum\Reward\RewardStatus;
use OCA\Libresign\Service\Entitlement\EntitlementService;
use OCA\Libresign\Service\Referral\Policy\ReferralPolicyService;
use OCP\DB\Exception;
use OCP\IDBConnection;
use OCP\IUserManager;
use Psr\Log\LoggerInterface;

/**
 * Issues a Campaign's promotional entitlement to the beneficiary exactly once
 * per qualified conversion, through the entitlement ledger. It never creates a
 * payment.
 *
 * Callers must not hold a transaction: issuance runs its own, and it is the
 * transaction that makes "claim the reward" and "create the entitlement" one
 * indivisible step. A failed attempt is recorded and recovered later by
 * reconciliation; it is never allowed to surface into signing, payment or
 * authentication flows, so issue() reports failure as a result, not an
 * exception.
 */
class RewardService {
	/** Longest audit reason kept; the column holds 255 characters. */
	private const REASON_MAX_LENGTH = 255;

	public function __construct(
		private CampaignRewardMapper $rewardMapper,
		private CampaignReferralConfigMapper $configMapper,
		private EntitlementService $entitlementService,
		private IUserManager $userManager,
		private IDBConnection $db,
		private ReferralPolicyService $policy,
		private LoggerInterface $logger,
	) {
	}

	public function issue(ConversionRef $ref): RewardResult {
		try {
			$existing = $this->rewardMapper->findByConversionAndBeneficiary($ref->conversionId, $ref->beneficiary->value);
			if ($existing?->getStatusEnum() === RewardStatus::ISSUED) {
				return new RewardResult(RewardOutcome::ALREADY_ISSUED, $existing);
			}

			if (!$this->userManager->userExists($ref->beneficiaryUserId)) {
				return $this->recordBeneficiaryMissing($ref, $existing);
			}

			return $this->attempt($ref);
		} catch (\Throwable $e) {
			$this->logger->error('Reward issuance could not start', ['exception' => $e, 'conversionId' => $ref->conversionId]);

			return new RewardResult(RewardOutcome::FAILED);
		}
	}

	/**
	 * Retries a reward that was recorded but never issued. Used by
	 * reconciliation; the snapshot already on the row is honoured.
	 */
	public function retry(CampaignReward $reward): RewardResult {
		return $this->issue(new ConversionRef(
			$reward->getConversionId(),
			$reward->getCampaignId(),
			$reward->getBeneficiaryUserId(),
			ReferralBeneficiary::from($reward->getBeneficiary()),
		));
	}

	private function attempt(ConversionRef $ref): RewardResult {
		$this->db->beginTransaction();

		try {
			// One lock per Campaign serialises the cap check with the claim, so
			// two conversions racing for the last reward cannot both win. The
			// per-conversion unique key still guards a duplicate of the same one.
			$config = $this->configMapper->findByCampaignIdForUpdate($ref->campaignId);
			if ($config === null) {
				$this->db->rollBack();

				return new RewardResult(RewardOutcome::NOT_CONFIGURED);
			}

			$reward = $this->rewardMapper->findByConversionAndBeneficiary($ref->conversionId, $ref->beneficiary->value);
			if ($reward !== null) {
				if ($reward->getStatusEnum() === RewardStatus::ISSUED) {
					$this->db->commit();

					return new RewardResult(RewardOutcome::ALREADY_ISSUED, $reward);
				}
				$reward = $this->rewardMapper->findByIdForUpdate($reward->getId()) ?? $reward;
				// A failed attempt writes its owed row after releasing the lock, so
				// another conversion may have taken the last slot in between. The
				// owed row is therefore re-checked against what was actually issued.
				$cap = $config->getMaxRewardsPerCampaign() ?? $this->policy->get()->campaignRewardBudget;
				if ($cap !== null && $this->rewardMapper->countIssued($ref->campaignId) >= $cap) {
					$this->db->commit();

					return new RewardResult(RewardOutcome::CAP_REACHED);
				}
			} else {
				// The Campaign's own cap wins; with none, the global Campaign
				// reward budget applies (unset = unlimited). The unit is a
				// reward, the same unit the Campaign cap counts.
				$cap = $config->getMaxRewardsPerCampaign() ?? $this->policy->get()->campaignRewardBudget;
				if ($cap !== null && $this->rewardMapper->countAgainstCap($ref->campaignId) >= $cap) {
					$this->db->commit();

					return new RewardResult(RewardOutcome::CAP_REACHED);
				}

				$reward = new CampaignReward();
				$reward->setCampaignId($ref->campaignId);
				$reward->setConversionId($ref->conversionId);
				$reward->setBeneficiary($ref->beneficiary->value);
				$reward->setBeneficiaryUserId($ref->beneficiaryUserId);
				// Snapshot: later edits to the configuration never alter this reward.
				$reward->setProductCode($config->getRewardProductCode());
				$reward->setUses($config->getRewardUses());
				$reward->setReference('conversion:' . $ref->conversionId);
				$reward = $this->rewardMapper->insert($reward);
			}

			$entitlement = $this->entitlementService->createPromotional(
				$reward->getBeneficiaryUserId(),
				$reward->getProductCode(),
				$reward->getUses(),
			);

			$reward->setEntitlementId($entitlement->getId());
			$reward->setStatusEnum(RewardStatus::ISSUED);
			$reward->setGrantedAt(new \DateTime('now', new \DateTimeZone('UTC')));
			$reward->setReason(null);
			$reward = $this->rewardMapper->update($reward);
			$this->db->commit();

			return new RewardResult(RewardOutcome::ISSUED, $reward);
		} catch (\Throwable $e) {
			$this->db->rollBack();
			if ($e instanceof Exception && $e->getReason() === Exception::REASON_UNIQUE_CONSTRAINT_VIOLATION) {
				// Lost a race for the same conversion: whoever won owns the outcome.
				$winner = $this->rewardMapper->findByConversionAndBeneficiary($ref->conversionId, $ref->beneficiary->value);
				if ($winner?->getStatusEnum() === RewardStatus::ISSUED) {
					return new RewardResult(RewardOutcome::ALREADY_ISSUED, $winner);
				}
			}

			$this->logger->error('Reward issuance failed', ['exception' => $e, 'conversionId' => $ref->conversionId]);

			return $this->recordFailure($ref, $e);
		}
	}

	/**
	 * The failed attempt was rolled back, including its claim, so the failure
	 * is written afterwards: it keeps the reward owed and visible to
	 * reconciliation. Recording must not itself throw.
	 */
	private function recordFailure(ConversionRef $ref, \Throwable $cause): RewardResult {
		$reason = mb_substr($cause::class . ': ' . $cause->getMessage(), 0, self::REASON_MAX_LENGTH);

		try {
			$reward = $this->rewardMapper->findByConversionAndBeneficiary($ref->conversionId, $ref->beneficiary->value);
			if ($reward === null) {
				$config = $this->configMapper->findByCampaignId($ref->campaignId);
				if ($config === null) {
					return new RewardResult(RewardOutcome::FAILED);
				}
				$reward = new CampaignReward();
				$reward->setCampaignId($ref->campaignId);
				$reward->setConversionId($ref->conversionId);
				$reward->setBeneficiary($ref->beneficiary->value);
				$reward->setBeneficiaryUserId($ref->beneficiaryUserId);
				$reward->setProductCode($config->getRewardProductCode());
				$reward->setUses($config->getRewardUses());
				$reward->setReference('conversion:' . $ref->conversionId);
				$reward->setStatusEnum(RewardStatus::FAILED);
				$reward->setReason($reason);
				$reward = $this->rewardMapper->insert($reward);
			} elseif ($reward->getStatusEnum() !== RewardStatus::ISSUED) {
				$reward->setStatusEnum(RewardStatus::FAILED);
				$reward->setReason($reason);
				$reward = $this->rewardMapper->update($reward);
			}

			return new RewardResult(RewardOutcome::FAILED, $reward);
		} catch (\Throwable $recordingError) {
			$this->logger->error('Reward failure could not be recorded', ['exception' => $recordingError, 'conversionId' => $ref->conversionId]);

			return new RewardResult(RewardOutcome::FAILED);
		}
	}

	private function recordBeneficiaryMissing(ConversionRef $ref, ?CampaignReward $existing): RewardResult {
		try {
			if ($existing === null) {
				$config = $this->configMapper->findByCampaignId($ref->campaignId);
				if ($config === null) {
					return new RewardResult(RewardOutcome::NOT_CONFIGURED);
				}
				$existing = new CampaignReward();
				$existing->setCampaignId($ref->campaignId);
				$existing->setConversionId($ref->conversionId);
				$existing->setBeneficiary($ref->beneficiary->value);
				$existing->setBeneficiaryUserId($ref->beneficiaryUserId);
				$existing->setProductCode($config->getRewardProductCode());
				$existing->setUses($config->getRewardUses());
				$existing->setReference('conversion:' . $ref->conversionId);
				$existing->setStatusEnum(RewardStatus::FAILED);
				$existing->setReason(CampaignRewardMapper::REASON_BENEFICIARY_MISSING);
				$this->rewardMapper->insert($existing);
			}
		} catch (\Throwable $e) {
			$this->logger->warning('Missing-beneficiary reward could not be recorded', ['exception' => $e, 'conversionId' => $ref->conversionId]);
		}

		return new RewardResult(RewardOutcome::BENEFICIARY_MISSING, $existing);
	}
}
