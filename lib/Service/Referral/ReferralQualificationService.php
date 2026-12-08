<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Service\Referral;

use OCA\Libresign\Db\CampaignMapper;
use OCA\Libresign\Db\CampaignReferralConfig;
use OCA\Libresign\Db\CampaignReferralConfigMapper;
use OCA\Libresign\Db\ReferralConversion;
use OCA\Libresign\Db\ReferralConversionMapper;
use OCA\Libresign\Db\ReferralInteraction;
use OCA\Libresign\Db\ReferralInteractionMapper;
use OCA\Libresign\Db\ReferralInvitation;
use OCA\Libresign\Db\ReferralInvitationMapper;
use OCA\Libresign\Enum\Campaign\CampaignStatus;
use OCA\Libresign\Enum\Referral\ConversionStatus;
use OCA\Libresign\Enum\Referral\InvitationStatus;
use OCA\Libresign\Enum\Referral\ReferralQualifyingAction;
use OCA\Libresign\Enum\Referral\ReferralTrigger;
use OCA\Libresign\Enum\Reward\RewardOutcome;
use OCA\Libresign\Service\Referral\Evaluator\FirstLoginEvaluator;
use OCA\Libresign\Service\Referral\Evaluator\FirstPaidPurchaseEvaluator;
use OCA\Libresign\Service\Referral\Evaluator\FirstSignatureEvaluator;
use OCA\Libresign\Service\Referral\Evaluator\HandoffEvaluator;
use OCA\Libresign\Service\Referral\Evaluator\LinkClickedEvaluator;
use OCA\Libresign\Service\Referral\Evaluator\QualifyingActionEvaluator;
use OCA\Libresign\Service\Referral\Evaluator\RegistrationCompletedEvaluator;
use OCA\Libresign\Service\Referral\Policy\ReferralUsageService;
use OCA\Libresign\Service\Reward\ConversionRef;
use OCA\Libresign\Service\Reward\RewardService;
use OCP\DB\Exception;
use OCP\IDBConnection;
use Psr\Log\LoggerInterface;

/**
 * Turns referral events into conversions and hands qualified conversions to
 * the reward service.
 *
 * Two shapes of conversion exist. A confirmed click qualifies at once and
 * needs no account. An account-based action (registration, first login, first
 * signature, first paid purchase) is bound to the invited user when their
 * account first appears, from the continuity cookie, and qualifies later when
 * its action happens inside the attribution window. Only accounts seen for
 * the first time are bound, so an existing user never becomes "invited".
 *
 * Entry points never throw: a referral problem must not break signing,
 * payment or authentication, so failures are logged and left for
 * reconciliation.
 */
class ReferralQualificationService {
	/** @var array<string, QualifyingActionEvaluator> keyed by action value */
	private array $evaluators = [];

	/**
	 * @param list<QualifyingActionEvaluator>|null $evaluators the stateless
	 *                                                         built-in set when null; a narrower set is only for tests
	 */
	public function __construct(
		private CampaignMapper $campaignMapper,
		private CampaignReferralConfigMapper $configMapper,
		private ReferralInvitationMapper $invitationMapper,
		private ReferralInteractionMapper $interactionMapper,
		private ReferralConversionMapper $conversionMapper,
		private ReferralAttributionService $attribution,
		private RewardService $rewardService,
		private IDBConnection $db,
		private LoggerInterface $logger,
		private ReferralUsageService $usage,
		?array $evaluators = null,
	) {
		$evaluators ??= [
			new LinkClickedEvaluator(),
			new RegistrationCompletedEvaluator(),
			new FirstLoginEvaluator(),
			new FirstSignatureEvaluator(),
			new FirstPaidPurchaseEvaluator(),
			new HandoffEvaluator(),
		];
		foreach ($evaluators as $evaluator) {
			$this->evaluators[$evaluator->action()->value] = $evaluator;
		}
	}

	/**
	 * A visitor confirmed a referral link.
	 */
	public function onLinkConfirmed(ReferralInteraction $interaction): void {
		try {
			$now = $this->now();
			$campaign = $this->campaignMapper->findById($interaction->getCampaignId());
			$config = $this->configMapper->findByCampaignId($interaction->getCampaignId());
			if ($campaign === null || $config === null || !$campaign->acceptsActivityAt($now)) {
				return;
			}
			$context = new QualificationContext(ReferralTrigger::LINK_CONFIRMED, $now, null, $interaction);
			if (!$this->evaluatorFor($config)?->qualifies($context)) {
				return;
			}

			$conversion = new ReferralConversion();
			$conversion->setCampaignId($campaign->getId());
			$conversion->setInvitationId($interaction->getInvitationId());
			$conversion->setInteractionId($interaction->getInteractionId());
			$conversion->setQualifyingAction($config->getQualifyingAction());
			$conversion->setConversionKey(ReferralConversionKey::forClick($interaction->getInvitationId(), $interaction->getInteractionId()));

			$this->qualify($conversion, $config);
		} catch (\Throwable $e) {
			$this->logger->error('Referral click qualification failed', ['exception' => $e]);
		}
	}

	/**
	 * Processes the recorded hand-off of an invitation: the first-hand-off call
	 * and the recovery job both come through here.
	 *
	 * An invitation that is no longer active (revoked or expired) never
	 * qualifies. The daily rewardable limit is taken for the day of the
	 * hand-off, inside the same transaction as the conversion, so a retry on a
	 * later day cannot bypass it and a rollback gives the slot back.
	 *
	 * The conversion has no invited account and no interaction; its identity is
	 * the invitation alone, so repeating this never makes a second conversion,
	 * and the reward service issues once per conversion.
	 */
	public function onInvitationHandedOff(ReferralInvitation $invitation): void {
		try {
			$now = $this->now();
			if ($invitation->getStatusEnum() !== InvitationStatus::ACTIVE) {
				return;
			}
			$campaign = $this->campaignMapper->findById($invitation->getCampaignId());
			$config = $this->configMapper->findByCampaignId($invitation->getCampaignId());
			if ($campaign === null || $config === null || !$campaign->acceptsActivityAt($now)) {
				return;
			}
			if (!$this->evaluatorFor($config)?->qualifies(new QualificationContext(ReferralTrigger::INVITATION_HANDED_OFF, $now))) {
				return;
			}

			$conversion = new ReferralConversion();
			$conversion->setCampaignId($campaign->getId());
			$conversion->setInvitationId($invitation->getId());
			$conversion->setQualifyingAction($config->getQualifyingAction());
			$conversion->setConversionKey(ReferralConversionKey::forHandoff($invitation->getId()));

			if ($this->conversionMapper->findByKey($conversion->getConversionKey()) !== null) {
				// Already processed; reward settlement is reconciliation's job.
				return;
			}
			$inviter = $invitation->getInviterUserId();
			$day = $this->usage->prepareRewardable($inviter, $invitation->getMailHandoffAt() ?? $now);

			$this->qualify($conversion, $config, $inviter, $day);
		} catch (\Throwable $e) {
			$this->logger->error('Referral hand-off qualification failed', ['exception' => $e, 'invitationId' => $invitation->getId()]);
		}
	}

	/**
	 * An event happened for a signed-in account. $attributionCookie is the
	 * continuity cookie when the event occurred in the visitor's own request.
	 */
	public function onAccountEvent(ReferralTrigger $trigger, string $userId, ?string $attributionCookie = null): void {
		if ($userId === '') {
			return;
		}

		try {
			$now = $this->now();
			if ($trigger === ReferralTrigger::ACCOUNT_CREATED || $trigger === ReferralTrigger::FIRST_LOGIN) {
				$this->bindNewAccount($userId, $attributionCookie, $now);
			}

			foreach ($this->conversionMapper->findPendingByInvitedUser($userId) as $conversion) {
				$this->evaluatePending($conversion, new QualificationContext($trigger, $now, $userId));
			}
		} catch (\Throwable $e) {
			$this->logger->error('Referral account event failed', ['exception' => $e, 'trigger' => $trigger->value]);
		}
	}

	/**
	 * Settles the reward of a qualified conversion and records the result.
	 * Safe to repeat: the reward service issues once per conversion.
	 */
	public function settleReward(ReferralConversion $conversion): void {
		try {
			$invitation = $this->invitationMapper->findById($conversion->getInvitationId());
			if ($invitation === null) {
				return;
			}
			$result = $this->rewardService->issue(new ConversionRef(
				$conversion->getId(),
				$conversion->getCampaignId(),
				$invitation->getInviterUserId(),
			));

			$status = match (true) {
				$result->isGranted() => ConversionStatus::REWARDED,
				// Nothing will ever be issued for these; leaving them qualified
				// would have reconciliation retry them forever.
				$result->outcome === RewardOutcome::CAP_REACHED, $result->outcome === RewardOutcome::BENEFICIARY_MISSING => ConversionStatus::FAILED,
				default => null,
			};
			if ($status !== null && $conversion->getStatusEnum() !== $status) {
				$conversion->setStatusEnum($status);
				$this->conversionMapper->update($conversion);
			}
		} catch (\Throwable $e) {
			$this->logger->error('Referral reward settlement failed', ['exception' => $e, 'conversionId' => $conversion->getId()]);
		}
	}

	/**
	 * First step of recovering a long-pending conversion. Closes it as expired
	 * when it can no longer qualify (its Campaign was retired, or its
	 * attribution window has closed) and otherwise returns the interaction it is
	 * attributed to. Null means there is nothing to evaluate now.
	 *
	 * Closing is conditional on the row still being pending, so a conversion
	 * qualified concurrently by its own listener is never overwritten.
	 * Unlike the event entry points this throws, so the caller can isolate and
	 * log the failure per record.
	 *
	 * @throws \Throwable
	 */
	public function openPendingInteraction(ReferralConversion $conversion): ?ReferralInteraction {
		$campaign = $this->campaignMapper->findById($conversion->getCampaignId());
		if ($campaign === null || $this->configMapper->findByCampaignId($conversion->getCampaignId()) === null) {
			return null;
		}
		if ($campaign->getStatusEnum() === CampaignStatus::RETIRED) {
			$this->conversionMapper->closePending($conversion->getId(), ConversionStatus::EXPIRED);

			return null;
		}
		$interaction = $this->attributableInteraction($conversion, $this->now());
		if ($interaction === null) {
			$this->conversionMapper->closePending($conversion->getId(), ConversionStatus::EXPIRED);
		}

		return $interaction;
	}

	/**
	 * Evaluates a pending conversion against a trigger the caller has verified
	 * actually happened, through the same evaluator, Campaign rules and
	 * qualification path as the live event. Re-checks the conversion's state
	 * under the Campaign lock, so repeating it never qualifies or rewards twice.
	 *
	 * @throws \Throwable
	 */
	public function applyVerifiedEvent(ReferralConversion $conversion, ReferralTrigger $trigger): void {
		$this->evaluatePending($conversion, new QualificationContext($trigger, $this->now(), $conversion->getInvitedUserId()));
	}

	/**
	 * Binds a newly seen account to the referral it arrived through. The
	 * conversion starts pending; it qualifies when its action happens.
	 */
	private function bindNewAccount(string $userId, ?string $attributionCookie, \DateTimeInterface $now): void {
		$interaction = $this->attribution->resolve($attributionCookie, $now);
		if ($interaction === null) {
			return;
		}
		$invitation = $this->invitationMapper->findById($interaction->getInvitationId());
		$campaign = $this->campaignMapper->findById($interaction->getCampaignId());
		$config = $this->configMapper->findByCampaignId($interaction->getCampaignId());
		if ($invitation === null || $campaign === null || $config === null) {
			return;
		}
		// Click campaigns qualify at the click; there is nothing to bind. A
		// hand-off campaign qualifies on the inviter's own event, never on an
		// invited account, and a conversion row bound to the invitee would be
		// read as "hand-off processed" by the recovery scan, so none is made.
		// A retired Campaign takes no new activity. Inviting yourself never counts.
		if (in_array($config->getQualifyingActionEnum(), [ReferralQualifyingAction::LINK_CLICKED, ReferralQualifyingAction::INVITATION_SENT], true)
			|| !$campaign->acceptsActivityAt($now)
			|| $invitation->getInviterUserId() === $userId) {
			return;
		}

		$key = ReferralConversionKey::forUser($campaign->getId(), $userId);
		if ($this->conversionMapper->findByKey($key) !== null) {
			return;
		}

		$conversion = new ReferralConversion();
		$conversion->setCampaignId($campaign->getId());
		$conversion->setInvitationId($invitation->getId());
		$conversion->setInteractionId($interaction->getInteractionId());
		$conversion->setInvitedUserId($userId);
		$conversion->setQualifyingAction($config->getQualifyingAction());
		$conversion->setConversionKey($key);

		try {
			$this->conversionMapper->insert($conversion);
		} catch (Exception $e) {
			// Registration and first login race to bind the same account.
			if ($e->getReason() !== Exception::REASON_UNIQUE_CONSTRAINT_VIOLATION) {
				throw $e;
			}
		}
	}

	private function evaluatePending(ReferralConversion $conversion, QualificationContext $context): void {
		$campaign = $this->campaignMapper->findById($conversion->getCampaignId());
		$config = $this->configMapper->findByCampaignId($conversion->getCampaignId());
		if ($campaign === null || $config === null) {
			return;
		}

		// No new qualification once the Campaign stopped accepting activity;
		// a pending conversion that can no longer qualify is closed out.
		if ($campaign->getStatusEnum() === CampaignStatus::RETIRED) {
			$this->close($conversion, ConversionStatus::EXPIRED);

			return;
		}
		if (!$campaign->acceptsActivityAt($context->now)) {
			return;
		}
		if (!$this->evaluatorFor($config)?->qualifies($context)) {
			return;
		}

		if ($this->attributableInteraction($conversion, $context->now) === null) {
			$this->close($conversion, ConversionStatus::EXPIRED);

			return;
		}

		$this->qualify($conversion, $config);
	}

	/**
	 * The interaction a conversion is attributed to, when its attribution
	 * window is still open at $at.
	 */
	private function attributableInteraction(ReferralConversion $conversion, \DateTimeInterface $at): ?ReferralInteraction {
		$interactionId = $conversion->getInteractionId();
		$interaction = $interactionId === null ? null : $this->interactionMapper->findByInteractionId($interactionId);

		return $interaction !== null && $interaction->isAttributableAt($at) ? $interaction : null;
	}

	/**
	 * Qualifies a conversion, new (a click) or pending (an account action),
	 * and then settles its reward.
	 *
	 * The per-invitation cap is counted and the conversion written while
	 * holding the Campaign's configuration lock, the same lock reward issuance
	 * takes. Without it two concurrent qualifications could both read "one
	 * slot left" and both take it. Reward settlement runs after the lock is
	 * released, in its own transaction.
	 */
	private function qualify(ReferralConversion $conversion, CampaignReferralConfig $config, ?string $rewardableInviter = null, ?string $rewardableDay = null): void {
		$this->db->beginTransaction();

		try {
			if ($this->configMapper->findByCampaignIdForUpdate($conversion->getCampaignId()) === null) {
				$this->db->rollBack();

				return;
			}

			$stored = $conversion->getId() === null
				? $this->conversionMapper->findByKey($conversion->getConversionKey())
				: $this->conversionMapper->findById($conversion->getId());
			if ($stored !== null) {
				$conversion = $stored;
				if ($conversion->getStatusEnum() !== ConversionStatus::PENDING) {
					// Already qualified or closed by a concurrent request.
					$this->db->commit();

					return;
				}
			}

			$cap = $config->getMaxConversionsPerInvitation();
			if ($cap !== null && $this->conversionMapper->countQualifiedByInvitation($conversion->getInvitationId()) >= $cap) {
				if ($stored !== null) {
					$conversion->setStatusEnum(ConversionStatus::EXPIRED);
					$this->conversionMapper->update($conversion);
				}
				$this->db->commit();

				return;
			}

			// Daily rewardable limit (hand-off conversions only). Taken here, inside
			// the transaction: refusing it writes nothing, and a rollback below
			// returns the slot with the rest of the work.
			if ($rewardableInviter !== null && $rewardableDay !== null && $stored === null
				&& !$this->usage->tryReserveRewardable($rewardableInviter, $rewardableDay)) {
				$this->db->rollBack();
				$this->logger->info('Referral hand-off not rewardable: daily limit reached', ['invitationId' => $conversion->getInvitationId()]);

				return;
			}

			$conversion->setStatusEnum(ConversionStatus::QUALIFIED);
			$conversion->setQualifiedAt(new \DateTime('now', new \DateTimeZone('UTC')));
			$conversion = $stored === null ? $this->conversionMapper->insert($conversion) : $this->conversionMapper->update($conversion);
			$this->db->commit();
		} catch (\Throwable $e) {
			$this->db->rollBack();
			if ($e instanceof Exception && $e->getReason() === Exception::REASON_UNIQUE_CONSTRAINT_VIOLATION) {
				// The same conversion was created concurrently; its creator settles it.
				return;
			}
			throw $e;
		}

		$this->settleReward($conversion);
	}

	private function close(ReferralConversion $conversion, ConversionStatus $status): void {
		$conversion->setStatusEnum($status);
		$this->conversionMapper->update($conversion);
	}

	private function evaluatorFor(CampaignReferralConfig $config): ?QualifyingActionEvaluator {
		return $this->evaluators[$config->getQualifyingAction()] ?? null;
	}

	private function now(): \DateTimeImmutable {
		return new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
	}
}
