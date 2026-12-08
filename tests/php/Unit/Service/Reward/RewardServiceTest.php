<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Tests\Unit\Service\Reward;

use OCA\Libresign\Db\CampaignReferralConfigMapper;
use OCA\Libresign\Db\CampaignReward;
use OCA\Libresign\Db\CampaignRewardMapper;
use OCA\Libresign\Db\Entitlement;
use OCA\Libresign\Db\PaymentMapper;
use OCA\Libresign\Enum\Reward\RewardOutcome;
use OCA\Libresign\Enum\Reward\RewardStatus;
use OCA\Libresign\Service\Entitlement\EntitlementService;
use OCA\Libresign\Service\Referral\Policy\ReferralPolicy;
use OCA\Libresign\Service\Referral\Policy\ReferralPolicyService;
use OCA\Libresign\Service\Reward\ConversionRef;
use OCA\Libresign\Service\Reward\RewardService;
use OCA\Libresign\Tests\Unit\Service\Campaign\CampaignFixtures;
use OCP\IDBConnection;
use OCP\IUserManager;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\LoggerInterface;

final class RewardServiceTest extends \OCA\Libresign\Tests\Unit\TestCase {
	use CampaignFixtures;

	private CampaignRewardMapper&MockObject $rewards;
	private CampaignReferralConfigMapper&MockObject $configs;
	private EntitlementService&MockObject $entitlements;
	private IUserManager&MockObject $users;
	private IDBConnection&MockObject $db;
	private ReferralPolicyService&MockObject $policy;
	private ?ReferralPolicy $globalPolicy = null;
	private RewardService $service;

	public function setUp(): void {
		parent::setUp();
		$this->rewards = $this->createMock(CampaignRewardMapper::class);
		$this->configs = $this->createMock(CampaignReferralConfigMapper::class);
		$this->entitlements = $this->createMock(EntitlementService::class);
		$this->users = $this->createMock(IUserManager::class);
		$this->db = $this->createMock(IDBConnection::class);
		$this->policy = $this->createMock(ReferralPolicyService::class);
		$this->policy->method('get')->willReturnCallback(fn () => $this->globalPolicy ?? new ReferralPolicy());
		$this->service = new RewardService(
			$this->rewards,
			$this->configs,
			$this->entitlements,
			$this->users,
			$this->db,
			$this->policy,
			$this->createMock(LoggerInterface::class),
		);
		$this->users->method('userExists')->willReturn(true);
	}

	private function ref(): ConversionRef {
		return new ConversionRef(42, 5, 'inviter');
	}

	private function entitlement(int $id = 900): Entitlement {
		$entitlement = new Entitlement();
		$entitlement->setId($id);

		return $entitlement;
	}

	private function reward(RewardStatus $status, ?string $reason = null): CampaignReward {
		$reward = new CampaignReward();
		$reward->setId(11);
		$reward->setCampaignId(5);
		$reward->setConversionId(42);
		$reward->setBeneficiary('INVITER');
		$reward->setBeneficiaryUserId('inviter');
		$reward->setProductCode('SIGN_DOCUMENT');
		$reward->setUses(3);
		$reward->setStatusEnum($status);
		$reward->setReason($reason);

		return $reward;
	}

	public function testIssuesAPromotionalEntitlementAndStampsTheLedger(): void {
		$this->rewards->method('findByConversionAndBeneficiary')->willReturn(null);
		$this->configs->method('findByCampaignIdForUpdate')->with(5)->willReturn($this->referralConfig());
		$this->rewards->method('insert')->willReturnCallback(function (CampaignReward $reward) {
			$this->assertSame('SIGN_DOCUMENT', $reward->getProductCode(), 'snapshot of the configuration');
			$this->assertSame(3, $reward->getUses());
			$this->assertSame(RewardStatus::CLAIMED, $reward->getStatusEnum());
			$reward->setId(11);

			return $reward;
		});
		$this->entitlements->expects($this->once())->method('createPromotional')->with('inviter', 'SIGN_DOCUMENT', 3)->willReturn($this->entitlement());
		$this->rewards->method('update')->willReturnArgument(0);
		$this->db->expects($this->once())->method('beginTransaction');
		$this->db->expects($this->once())->method('commit');
		$this->db->expects($this->never())->method('rollBack');

		$result = $this->service->issue($this->ref());

		$this->assertSame(RewardOutcome::ISSUED, $result->outcome);
		$this->assertSame(RewardStatus::ISSUED, $result->reward?->getStatusEnum());
		$this->assertSame(900, $result->reward?->getEntitlementId());
		$this->assertNotNull($result->reward?->getGrantedAt());
	}

	public function testAnIssuedRewardIsNeverIssuedTwice(): void {
		$this->rewards->method('findByConversionAndBeneficiary')->willReturn($this->reward(RewardStatus::ISSUED));
		$this->entitlements->expects($this->never())->method('createPromotional');
		$this->db->expects($this->never())->method('beginTransaction');

		$this->assertSame(RewardOutcome::ALREADY_ISSUED, $this->service->issue($this->ref())->outcome);
	}

	public function testALoserOfTheCampaignLockSeesTheWinnersIssuedReward(): void {
		// Not issued when first looked at, issued by the time the lock is acquired.
		$this->rewards->method('findByConversionAndBeneficiary')->willReturnOnConsecutiveCalls(null, $this->reward(RewardStatus::ISSUED));
		$this->configs->method('findByCampaignIdForUpdate')->willReturn($this->referralConfig());
		$this->entitlements->expects($this->never())->method('createPromotional');
		$this->rewards->expects($this->never())->method('insert');
		$this->db->expects($this->once())->method('commit');

		$this->assertSame(RewardOutcome::ALREADY_ISSUED, $this->service->issue($this->ref())->outcome);
	}

	public function testTheCampaignCapStopsFurtherRewardsAndCreatesNoRow(): void {
		$this->rewards->method('findByConversionAndBeneficiary')->willReturn(null);
		$this->configs->method('findByCampaignIdForUpdate')->willReturn($this->referralConfig(maxPerCampaign: 10));
		$this->rewards->method('countAgainstCap')->with(5)->willReturn(10);
		$this->rewards->expects($this->never())->method('insert');
		$this->entitlements->expects($this->never())->method('createPromotional');

		$this->assertSame(RewardOutcome::CAP_REACHED, $this->service->issue($this->ref())->outcome);
	}

	public function testTheLastRewardUnderTheCapIsStillIssued(): void {
		$this->rewards->method('findByConversionAndBeneficiary')->willReturn(null);
		$this->configs->method('findByCampaignIdForUpdate')->willReturn($this->referralConfig(maxPerCampaign: 10));
		$this->rewards->method('countAgainstCap')->willReturn(9);
		$this->rewards->method('insert')->willReturnArgument(0);
		$this->rewards->method('update')->willReturnArgument(0);
		$this->entitlements->method('createPromotional')->willReturn($this->entitlement());

		$this->assertSame(RewardOutcome::ISSUED, $this->service->issue($this->ref())->outcome);
	}

	public function testACampaignWithoutConfigurationRewardsNothing(): void {
		$this->rewards->method('findByConversionAndBeneficiary')->willReturn(null);
		$this->configs->method('findByCampaignIdForUpdate')->willReturn(null);
		$this->db->expects($this->once())->method('rollBack');
		$this->entitlements->expects($this->never())->method('createPromotional');

		$this->assertSame(RewardOutcome::NOT_CONFIGURED, $this->service->issue($this->ref())->outcome);
	}

	public function testAnEntitlementFailureRollsBackTheClaimAndLeavesAFailedRowForReconciliation(): void {
		$this->rewards->method('findByConversionAndBeneficiary')->willReturn(null);
		$this->configs->method('findByCampaignIdForUpdate')->willReturn($this->referralConfig());
		$this->configs->method('findByCampaignId')->willReturn($this->referralConfig());
		$inserted = [];
		$this->rewards->method('insert')->willReturnCallback(function (CampaignReward $reward) use (&$inserted) {
			$inserted[] = $reward->getStatus();

			return $reward;
		});
		$this->entitlements->method('createPromotional')->willThrowException(new \RuntimeException('ledger down'));
		$this->db->expects($this->once())->method('rollBack');
		$this->db->expects($this->never())->method('commit');

		$result = $this->service->issue($this->ref());

		$this->assertSame(RewardOutcome::FAILED, $result->outcome);
		$this->assertSame(['claimed', 'failed'], $inserted, 'claim inside the rolled-back transaction, failure recorded after it');
		$this->assertStringContainsString('ledger down', (string)$result->reward?->getReason());
	}

	public function testAFailedRewardIsRetriedFromItsSnapshotAndIssuedOnce(): void {
		$failed = $this->reward(RewardStatus::FAILED, 'RuntimeException: ledger down');
		$this->rewards->method('findByConversionAndBeneficiary')->willReturn($failed);
		$this->rewards->method('findByIdForUpdate')->willReturn($failed);
		$this->configs->method('findByCampaignIdForUpdate')->willReturn($this->referralConfig());
		$this->rewards->expects($this->never())->method('insert');
		$this->rewards->method('update')->willReturnArgument(0);
		$this->entitlements->expects($this->once())->method('createPromotional')->with('inviter', 'SIGN_DOCUMENT', 3)->willReturn($this->entitlement(901));

		$result = $this->service->retry($failed);

		$this->assertSame(RewardOutcome::ISSUED, $result->outcome);
		$this->assertSame(901, $failed->getEntitlementId());
		$this->assertNull($failed->getReason(), 'the failure reason is cleared once issued');
	}

	public function testALosingUniqueRaceReportsTheWinnersReward(): void {
		$this->rewards->method('findByConversionAndBeneficiary')->willReturnOnConsecutiveCalls(null, null, $this->reward(RewardStatus::ISSUED));
		$this->configs->method('findByCampaignIdForUpdate')->willReturn($this->referralConfig());
		$this->rewards->method('insert')->willThrowException($this->uniqueConstraintViolation());
		$this->entitlements->expects($this->never())->method('createPromotional');
		$this->db->expects($this->once())->method('rollBack');

		$this->assertSame(RewardOutcome::ALREADY_ISSUED, $this->service->issue($this->ref())->outcome);
	}

	public function testAMissingBeneficiaryIsRecordedButNeverIssuedOrRetried(): void {
		$users = $this->createMock(IUserManager::class);
		$users->method('userExists')->with('inviter')->willReturn(false);
		$service = new RewardService($this->rewards, $this->configs, $this->entitlements, $users, $this->db, $this->policy, $this->createMock(LoggerInterface::class));
		$this->rewards->method('findByConversionAndBeneficiary')->willReturn(null);
		$this->configs->method('findByCampaignId')->willReturn($this->referralConfig());
		$this->rewards->expects($this->once())->method('insert')->willReturnCallback(function (CampaignReward $reward) {
			$this->assertSame(CampaignRewardMapper::REASON_BENEFICIARY_MISSING, $reward->getReason());
			$this->assertSame(RewardStatus::FAILED, $reward->getStatusEnum());

			return $reward;
		});
		$this->entitlements->expects($this->never())->method('createPromotional');
		$this->db->expects($this->never())->method('beginTransaction');

		$this->assertSame(RewardOutcome::BENEFICIARY_MISSING, $service->issue($this->ref())->outcome);
	}

	public function testIssuanceNeverThrowsIntoTheCaller(): void {
		$this->rewards->method('findByConversionAndBeneficiary')->willThrowException(new \RuntimeException('db gone'));

		$this->assertSame(RewardOutcome::FAILED, $this->service->issue($this->ref())->outcome);
	}

	public function testRewardsNeverCreateOrTouchPayments(): void {
		$constructor = new \ReflectionMethod(RewardService::class, '__construct');
		foreach ($constructor->getParameters() as $parameter) {
			$this->assertNotSame(PaymentMapper::class, (string)$parameter->getType(), 'a reward is not a payment');
		}
	}

	public function testTheGlobalCampaignRewardBudgetStopsRewardsWhenTheCampaignHasNoCapOfItsOwn(): void {
		$this->globalPolicy = new ReferralPolicy(campaignRewardBudget: 3);
		$this->rewards->method('findByConversionAndBeneficiary')->willReturn(null);
		$this->configs->method('findByCampaignIdForUpdate')->willReturn($this->referralConfig());
		$this->rewards->method('countAgainstCap')->willReturn(3);
		$this->rewards->expects($this->never())->method('insert');
		$this->entitlements->expects($this->never())->method('createPromotional');

		$this->assertSame(RewardOutcome::CAP_REACHED, $this->service->issue($this->ref())->outcome);
	}

	public function testTheGlobalBudgetStillAdmitsTheLastReward(): void {
		$this->globalPolicy = new ReferralPolicy(campaignRewardBudget: 3);
		$this->rewards->method('findByConversionAndBeneficiary')->willReturn(null);
		$this->configs->method('findByCampaignIdForUpdate')->willReturn($this->referralConfig());
		$this->rewards->method('countAgainstCap')->willReturn(2);
		$this->rewards->method('insert')->willReturnArgument(0);
		$this->rewards->method('update')->willReturnArgument(0);
		$this->entitlements->method('createPromotional')->willReturn($this->entitlement());

		$this->assertSame(RewardOutcome::ISSUED, $this->service->issue($this->ref())->outcome);
	}

	public function testACampaignsOwnCapOverridesTheGlobalBudget(): void {
		$this->globalPolicy = new ReferralPolicy(campaignRewardBudget: 3);
		$this->rewards->method('findByConversionAndBeneficiary')->willReturn(null);
		$this->configs->method('findByCampaignIdForUpdate')->willReturn($this->referralConfig(maxPerCampaign: 10));
		$this->rewards->method('countAgainstCap')->willReturn(5);
		$this->rewards->method('insert')->willReturnArgument(0);
		$this->rewards->method('update')->willReturnArgument(0);
		$this->entitlements->method('createPromotional')->willReturn($this->entitlement());

		$this->assertSame(RewardOutcome::ISSUED, $this->service->issue($this->ref())->outcome);
	}

	public function testAZeroGlobalBudgetIssuesNothing(): void {
		$this->globalPolicy = new ReferralPolicy(campaignRewardBudget: 0);
		$this->rewards->method('findByConversionAndBeneficiary')->willReturn(null);
		$this->configs->method('findByCampaignIdForUpdate')->willReturn($this->referralConfig());
		$this->rewards->method('countAgainstCap')->willReturn(0);
		$this->entitlements->expects($this->never())->method('createPromotional');

		$this->assertSame(RewardOutcome::CAP_REACHED, $this->service->issue($this->ref())->outcome);
	}

	public function testNoBudgetAndNoCapMeansNoLimit(): void {
		$this->rewards->method('findByConversionAndBeneficiary')->willReturn(null);
		$this->configs->method('findByCampaignIdForUpdate')->willReturn($this->referralConfig());
		$this->rewards->expects($this->never())->method('countAgainstCap');
		$this->rewards->method('insert')->willReturnArgument(0);
		$this->rewards->method('update')->willReturnArgument(0);
		$this->entitlements->method('createPromotional')->willReturn($this->entitlement());

		$this->assertSame(RewardOutcome::ISSUED, $this->service->issue($this->ref())->outcome);
	}

	public function testAnOwedRewardIsNotIssuedOnceTheCampaignCapIsAlreadyFilledByIssuedRewards(): void {
		// The failure row was written after another conversion took the last slot.
		$failed = $this->reward(RewardStatus::FAILED, 'RuntimeException: ledger down');
		$this->rewards->method('findByConversionAndBeneficiary')->willReturn($failed);
		$this->rewards->method('findByIdForUpdate')->willReturn($failed);
		$this->configs->method('findByCampaignIdForUpdate')->willReturn($this->referralConfig(maxPerCampaign: 10));
		$this->rewards->method('countIssued')->with(5)->willReturn(10);
		$this->entitlements->expects($this->never())->method('createPromotional');

		$this->assertSame(RewardOutcome::CAP_REACHED, $this->service->retry($failed)->outcome);
	}

	public function testAnOwedRewardIsIssuedWhileIssuedRewardsAreUnderTheCap(): void {
		$failed = $this->reward(RewardStatus::FAILED, 'RuntimeException: ledger down');
		$this->rewards->method('findByConversionAndBeneficiary')->willReturn($failed);
		$this->rewards->method('findByIdForUpdate')->willReturn($failed);
		$this->configs->method('findByCampaignIdForUpdate')->willReturn($this->referralConfig(maxPerCampaign: 10));
		$this->rewards->method('countIssued')->willReturn(9);
		$this->rewards->method('update')->willReturnArgument(0);
		$this->entitlements->method('createPromotional')->willReturn($this->entitlement());

		$this->assertSame(RewardOutcome::ISSUED, $this->service->retry($failed)->outcome);
	}

	public function testAnOwedRewardRespectsTheGlobalBudgetWhenTheCampaignHasNoCap(): void {
		$this->globalPolicy = new ReferralPolicy(campaignRewardBudget: 3);
		$failed = $this->reward(RewardStatus::FAILED, 'RuntimeException: ledger down');
		$this->rewards->method('findByConversionAndBeneficiary')->willReturn($failed);
		$this->rewards->method('findByIdForUpdate')->willReturn($failed);
		$this->configs->method('findByCampaignIdForUpdate')->willReturn($this->referralConfig());
		$this->rewards->method('countIssued')->willReturn(3);
		$this->entitlements->expects($this->never())->method('createPromotional');

		$this->assertSame(RewardOutcome::CAP_REACHED, $this->service->retry($failed)->outcome);
	}

	public function testAnOwedRewardWithNoCapAndNoBudgetIsNeverCounted(): void {
		$failed = $this->reward(RewardStatus::FAILED, 'RuntimeException: ledger down');
		$this->rewards->method('findByConversionAndBeneficiary')->willReturn($failed);
		$this->rewards->method('findByIdForUpdate')->willReturn($failed);
		$this->configs->method('findByCampaignIdForUpdate')->willReturn($this->referralConfig());
		$this->rewards->expects($this->never())->method('countIssued');
		$this->rewards->method('update')->willReturnArgument(0);
		$this->entitlements->method('createPromotional')->willReturn($this->entitlement());

		$this->assertSame(RewardOutcome::ISSUED, $this->service->retry($failed)->outcome);
	}
}
