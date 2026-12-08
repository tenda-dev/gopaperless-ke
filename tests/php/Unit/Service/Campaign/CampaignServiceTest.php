<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Tests\Unit\Service\Campaign;

use OCA\Libresign\Db\Campaign;
use OCA\Libresign\Db\CampaignMapper;
use OCA\Libresign\Enum\Campaign\CampaignPurpose;
use OCA\Libresign\Enum\Campaign\CampaignStatus;
use OCA\Libresign\Exception\Campaign\CampaignExistsException;
use OCA\Libresign\Exception\Campaign\CampaignNotFoundException;
use OCA\Libresign\Exception\Campaign\CampaignRuleException;
use OCA\Libresign\Exception\Campaign\InvalidCampaignException;
use OCA\Libresign\Service\Campaign\CampaignReferralConfigService;
use OCA\Libresign\Service\Campaign\CampaignService;
use OCP\IDBConnection;
use PHPUnit\Framework\MockObject\MockObject;

final class CampaignServiceTest extends \OCA\Libresign\Tests\Unit\TestCase {
	use CampaignFixtures;

	private CampaignMapper&MockObject $campaigns;
	private CampaignReferralConfigService&MockObject $referralConfig;
	private IDBConnection&MockObject $db;
	private CampaignService $service;

	public function setUp(): void {
		parent::setUp();
		$this->campaigns = $this->createMock(CampaignMapper::class);
		$this->referralConfig = $this->createMock(CampaignReferralConfigService::class);
		$this->db = $this->createMock(IDBConnection::class);
		$this->service = new CampaignService($this->campaigns, $this->referralConfig, $this->db);
	}

	public function testCreatesADraftWithServerGeneratedUuidAndUtcWindow(): void {
		$this->campaigns->method('insert')->willReturnArgument(0);

		$campaign = $this->service->createDraft(' LAUNCH ', ' Launch ', 'admin', new \DateTimeImmutable('2026-01-01 03:00:00+03:00'));

		$this->assertSame('LAUNCH', $campaign->getCode());
		$this->assertSame('Launch', $campaign->getName());
		$this->assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $campaign->getUuid());
		$this->assertSame('2026-01-01 00:00:00', $campaign->getStartsAt()?->format('Y-m-d H:i:s'));
	}

	public function testRejectsAnInvalidDraftWithoutInserting(): void {
		$this->campaigns->expects($this->never())->method('insert');
		$this->expectException(InvalidCampaignException::class);
		$this->service->createDraft('bad code', 'Launch', 'admin');
	}

	public function testDuplicateCodeIsReportedToTheAdministrator(): void {
		$this->campaigns->method('insert')->willThrowException($this->uniqueConstraintViolation());
		$this->expectException(InvalidCampaignException::class);
		$this->expectExceptionMessage('already exists');
		$this->service->createDraft('LAUNCH', 'Launch', 'admin');
	}

	public function testActivationValidatesReferralConfigurationAndCommits(): void {
		$campaign = $this->campaign(CampaignStatus::DRAFT);
		$this->campaigns->method('findByIdForUpdate')->with(5)->willReturn($campaign);
		$this->campaigns->method('update')->willReturnArgument(0);
		$this->referralConfig->expects($this->once())->method('assertActivatable')->with(5);
		$this->db->expects($this->once())->method('beginTransaction');
		$this->db->expects($this->once())->method('commit');

		$this->assertSame(CampaignStatus::ACTIVE, $this->service->activate(5)->getStatusEnum());
	}

	public function testInvalidReferralConfigurationBlocksActivationAndRollsBack(): void {
		$campaign = $this->campaign(CampaignStatus::DRAFT);
		$this->campaigns->method('findByIdForUpdate')->willReturn($campaign);
		$this->referralConfig->method('assertActivatable')->willThrowException(new InvalidCampaignException('bad config'));
		$this->campaigns->expects($this->never())->method('update');
		$this->db->expects($this->once())->method('rollBack');
		$this->db->expects($this->never())->method('commit');

		$this->expectException(InvalidCampaignException::class);
		$this->service->activate(5);
	}

	public function testActivatingAnActiveCampaignIsANoOp(): void {
		$this->campaigns->method('findByIdForUpdate')->willReturn($this->campaign(CampaignStatus::ACTIVE));
		$this->campaigns->expects($this->never())->method('update');

		$this->assertSame(CampaignStatus::ACTIVE, $this->service->activate(5)->getStatusEnum());
	}

	public function testARetiredCampaignCanNeverBeReactivated(): void {
		$this->campaigns->method('findByIdForUpdate')->willReturn($this->campaign(CampaignStatus::RETIRED));
		$this->campaigns->expects($this->never())->method('update');
		$this->expectException(InvalidCampaignException::class);
		$this->service->activate(5);
	}

	public function testACampaignWhoseWindowAlreadyEndedCannotBeActivated(): void {
		$campaign = $this->campaign(CampaignStatus::DRAFT);
		$campaign->setEndsAt(new \DateTime('2020-01-01'));
		$this->campaigns->method('findByIdForUpdate')->willReturn($campaign);
		$this->expectException(InvalidCampaignException::class);
		$this->expectExceptionMessage('already ended');
		$this->service->activate(5);
	}

	public function testRetireIsFinalAndIdempotent(): void {
		$campaign = $this->campaign(CampaignStatus::ACTIVE);
		$this->campaigns->method('findByIdForUpdate')->willReturn($campaign);
		$this->campaigns->expects($this->once())->method('update')->willReturnArgument(0);

		$this->assertSame(CampaignStatus::RETIRED, $this->service->retire(5)->getStatusEnum());
		$this->assertSame(CampaignStatus::RETIRED, $this->service->retire(5)->getStatusEnum());
	}

	public function testUnknownCampaignRollsBackAndIsReported(): void {
		$this->campaigns->method('findByIdForUpdate')->willReturn(null);
		$this->db->expects($this->once())->method('rollBack');
		$this->expectException(CampaignNotFoundException::class);
		$this->service->retire(99);
	}

	public function testActiveCampaignCannotChangeItsWindowOrBeEditedThroughUpdate(): void {
		$campaign = $this->campaign(CampaignStatus::ACTIVE);
		$campaign->setStartsAt(new \DateTime('2026-01-01 00:00:00'));
		$campaign->setEndsAt(new \DateTime('2027-01-01 00:00:00'));
		$this->campaigns->method('findByIdForUpdate')->willReturn($campaign);
		$this->campaigns->expects($this->never())->method('update');

		try {
			// Same start, a later end: the extension that is no longer allowed.
			$this->service->update(5, 'Launch', new \DateTimeImmutable('2026-01-01 00:00:00'), new \DateTimeImmutable('2030-01-01'));
			$this->fail('Extending the end of an active campaign must be rejected');
		} catch (CampaignRuleException $e) {
			$this->assertSame(CampaignRuleException::CAMPAIGN_NOT_DRAFT, $e->errorCode);
			$this->assertSame(409, $e->httpStatus);
		}
		$this->assertSame('2027-01-01', $campaign->getEndsAt()?->format('Y-m-d'));
	}

	public function testActiveCampaignCanBeRenamedWithoutTouchingAnythingElse(): void {
		$campaign = $this->campaign(CampaignStatus::ACTIVE);
		$campaign->setStartsAt(new \DateTime('2026-01-01 00:00:00'));
		$campaign->setEndsAt(new \DateTime('2027-01-01 00:00:00'));
		$campaign->setCodeUniqueKey('LAUNCH');
		$this->campaigns->method('findByIdForUpdate')->willReturn($campaign);
		$this->campaigns->expects($this->once())->method('update')->willReturnArgument(0);

		$renamed = $this->service->rename(5, '  New name ');

		$this->assertSame('New name', $renamed->getName());
		$this->assertSame('LAUNCH', $renamed->getCode());
		$this->assertSame('LAUNCH', $renamed->getCodeUniqueKey());
		$this->assertSame(CampaignStatus::ACTIVE, $renamed->getStatusEnum());
		$this->assertSame('2026-01-01', $renamed->getStartsAt()?->format('Y-m-d'));
		$this->assertSame('2027-01-01', $renamed->getEndsAt()?->format('Y-m-d'));
	}

	public function testADraftCanBeRenamedAndRejectsABlankName(): void {
		$this->campaigns->method('findByIdForUpdate')->willReturn($this->campaign(CampaignStatus::DRAFT));
		$this->campaigns->method('update')->willReturnArgument(0);
		$this->assertSame('Spring', $this->service->rename(5, 'Spring')->getName());

		$this->expectException(InvalidCampaignException::class);
		$this->service->rename(5, '   ');
	}

	public function testARetiredCampaignCannotBeRenamed(): void {
		$this->campaigns->method('findByIdForUpdate')->willReturn($this->campaign(CampaignStatus::RETIRED));
		$this->campaigns->expects($this->never())->method('update');

		try {
			$this->service->rename(5, 'Anything');
			$this->fail('A retired campaign must not be renamed');
		} catch (CampaignRuleException $e) {
			$this->assertSame(CampaignRuleException::CAMPAIGN_RETIRED, $e->errorCode);
		}
	}

	public function testADraftKeepsItsEditableWindow(): void {
		$this->campaigns->method('findByIdForUpdate')->willReturn($this->campaign(CampaignStatus::DRAFT));
		$this->campaigns->method('update')->willReturnArgument(0);

		$updated = $this->service->update(5, 'Renamed', new \DateTimeImmutable('2026-02-01'), new \DateTimeImmutable('2026-03-01'));

		$this->assertSame('Renamed', $updated->getName());
		$this->assertSame('2026-02-01', $updated->getStartsAt()?->format('Y-m-d'));
		$this->assertSame('2026-03-01', $updated->getEndsAt()?->format('Y-m-d'));
		$this->assertSame('LAUNCH', $updated->getCode());
	}

	public function testActiveCampaignRejectsAChangedStart(): void {
		$campaign = $this->campaign(CampaignStatus::ACTIVE);
		$campaign->setStartsAt(new \DateTime('2026-01-01 00:00:00'));
		$this->campaigns->method('findByIdForUpdate')->willReturn($campaign);
		$this->campaigns->expects($this->never())->method('update');
		$this->expectException(InvalidCampaignException::class);
		$this->service->update(5, 'Launch', new \DateTimeImmutable('2026-02-01'), null);
	}

	public function testRetiredCampaignCannotBeEdited(): void {
		$this->campaigns->method('findByIdForUpdate')->willReturn($this->campaign(CampaignStatus::RETIRED));
		$this->expectException(InvalidCampaignException::class);
		$this->service->update(5, 'Launch', null, null);
	}

	public function testEveryTransitionRunsUnderTheCampaignRowLock(): void {
		$this->campaigns->expects($this->exactly(2))->method('findByIdForUpdate')->willReturn($this->campaign(CampaignStatus::DRAFT));
		$this->campaigns->method('update')->willReturnArgument(0);
		$this->service->activate(5);
		$this->service->retire(5);
	}
	public function testACustomCampaignKeepsItsCodeAsItsUniquenessKey(): void {
		$this->campaigns->method('insert')->willReturnArgument(0);

		$campaign = $this->service->createDraft('LAUNCH', 'Launch', 'admin');

		$this->assertSame('LAUNCH', $campaign->getCodeUniqueKey());
		$this->assertSame(CampaignPurpose::CUSTOM, $campaign->getPurpose());
	}

	public function testAnExactCanonicalCodeCreatesACanonicalDraftWithItsKey(): void {
		$this->campaigns->method('insert')->willReturnArgument(0);

		$campaign = $this->service->createDraft('FEATURED_OFFERS_CAMPAIGN', 'Featured Offers', 'admin');

		$this->assertSame(CampaignStatus::DRAFT, $campaign->getStatusEnum());
		$this->assertSame('FEATURED_OFFERS_CAMPAIGN', $campaign->getCodeUniqueKey());
		$this->assertSame(CampaignPurpose::MERCHANDISING, $campaign->getPurpose());
	}

	public function testACanonicalCodeHeldByANonRetiredCampaignIsRefusedWithoutInserting(): void {
		$existing = $this->campaign(CampaignStatus::ACTIVE, 9);
		$this->campaigns->method('findNonRetiredByCode')->with('INVITE_USER_CAMPAIGN')->willReturn($existing);
		$this->campaigns->expects($this->never())->method('insert');

		try {
			$this->service->createDraft('INVITE_USER_CAMPAIGN', 'Invite', 'admin');
			$this->fail('A second non-retired canonical campaign must be refused');
		} catch (CampaignExistsException $e) {
			$this->assertSame($existing, $e->existing);
		}
	}

	public function testALosingConcurrentCreateIsReportedAgainstTheWinner(): void {
		$winner = $this->campaign(CampaignStatus::DRAFT, 11);
		// The friendly pre-check saw nothing (both requests passed it); the
		// unique key then rejected the second insert, and the winner is found.
		$this->campaigns->method('findNonRetiredByCode')->willReturnOnConsecutiveCalls(null, $winner);
		$this->campaigns->method('insert')->willThrowException($this->uniqueConstraintViolation());

		try {
			$this->service->createDraft('FEATURED_OFFERS_CAMPAIGN', 'Featured Offers', 'admin');
			$this->fail('The losing create must be refused');
		} catch (CampaignExistsException $e) {
			$this->assertSame($winner, $e->existing);
			$this->assertNotNull($e->getPrevious());
		}
	}

	/**
	 * @dataProvider canonicalLookalikes
	 */
	public function testACustomCodeThatImitatesACanonicalOneIsRefused(string $code): void {
		$this->campaigns->expects($this->never())->method('insert');

		try {
			$this->service->createDraft($code, 'Imitation', 'admin');
			$this->fail('Lookalike codes must be refused');
		} catch (CampaignRuleException $e) {
			$this->assertSame(CampaignRuleException::USE_CANONICAL_TYPE, $e->errorCode);
			$this->assertSame(422, $e->httpStatus);
		}
	}

	public static function canonicalLookalikes(): array {
		return [
			'lower' => ['featured_offers_campaign'],
			'mixed' => ['Featured_Offers_Campaign'],
			'invite lower' => ['invite_user_campaign'],
			'invite mixed padded' => ['  Invite_User_Campaign '],
		];
	}

	public function testRetiringACanonicalCampaignReleasesItsKeyAndKeepsItsIdentity(): void {
		$campaign = $this->campaign(CampaignStatus::ACTIVE);
		$campaign->setCode('FEATURED_OFFERS_CAMPAIGN');
		$campaign->setCodeUniqueKey('FEATURED_OFFERS_CAMPAIGN');
		$uuid = $campaign->getUuid();
		$this->campaigns->method('findByIdForUpdate')->willReturn($campaign);
		$this->campaigns->expects($this->once())->method('update')->willReturnArgument(0);

		$retired = $this->service->retire(5);

		$this->assertNull($retired->getCodeUniqueKey());
		$this->assertSame('FEATURED_OFFERS_CAMPAIGN', $retired->getCode());
		$this->assertSame($uuid, $retired->getUuid());
		$this->assertSame(CampaignStatus::RETIRED, $retired->getStatusEnum());
	}

	public function testRetiringACustomCampaignKeepsItsKeyForever(): void {
		$campaign = $this->campaign(CampaignStatus::ACTIVE);
		$campaign->setCodeUniqueKey('LAUNCH');
		$this->campaigns->method('findByIdForUpdate')->willReturn($campaign);
		$this->campaigns->method('update')->willReturnArgument(0);

		$this->assertSame('LAUNCH', $this->service->retire(5)->getCodeUniqueKey());
	}

	private function canonical(string $code, CampaignStatus $status = CampaignStatus::DRAFT): Campaign {
		$campaign = $this->campaign($status);
		$campaign->setCode($code);

		return $campaign;
	}

	public function testAFeaturedOffersCampaignActivatesWithoutOffersOrReferralConfiguration(): void {
		$this->campaigns->method('findByIdForUpdate')->willReturn($this->canonical('FEATURED_OFFERS_CAMPAIGN'));
		$this->campaigns->method('update')->willReturnArgument(0);
		$this->referralConfig->expects($this->never())->method('get');
		$this->referralConfig->expects($this->never())->method('assertActivatable');

		$this->assertSame(CampaignStatus::ACTIVE, $this->service->activate(5)->getStatusEnum());
	}

	public function testAReferralCampaignCannotActivateWithoutAReferralConfiguration(): void {
		$this->campaigns->method('findByIdForUpdate')->willReturn($this->canonical('INVITE_USER_CAMPAIGN'));
		$this->referralConfig->method('get')->with(5)->willReturn(null);
		$this->campaigns->expects($this->never())->method('update');

		try {
			$this->service->activate(5);
			$this->fail('A referral campaign without configuration must not activate');
		} catch (CampaignRuleException $e) {
			$this->assertSame(CampaignRuleException::ACTIVATION_BLOCKED, $e->errorCode);
			$this->assertSame('REFERRAL_CONFIG_REQUIRED', $e->context['blockers'][0]['code']);
		}
	}

	public function testAReferralCampaignWithAValidConfigurationActivates(): void {
		$this->campaigns->method('findByIdForUpdate')->willReturn($this->canonical('INVITE_USER_CAMPAIGN'));
		$this->campaigns->method('update')->willReturnArgument(0);
		$this->referralConfig->method('get')->willReturn($this->referralConfig());
		$this->referralConfig->expects($this->once())->method('assertActivatable')->with(5);

		$this->assertSame(CampaignStatus::ACTIVE, $this->service->activate(5)->getStatusEnum());
	}

	public function testAReferralCampaignWithAnInvalidConfigurationReportsWhy(): void {
		$this->campaigns->method('findByIdForUpdate')->willReturn($this->canonical('INVITE_USER_CAMPAIGN'));
		$this->referralConfig->method('get')->willReturn($this->referralConfig());
		$this->referralConfig->method('assertActivatable')->willThrowException(new InvalidCampaignException('caps are required'));

		try {
			$this->service->activate(5);
			$this->fail('An invalid configuration must block activation');
		} catch (CampaignRuleException $e) {
			$this->assertSame('REFERRAL_CONFIG_INVALID', $e->context['blockers'][0]['code']);
			$this->assertStringContainsString('caps are required', $e->getMessage());
		}
	}

	public function testActivationBlockersOnlyDescribeADraft(): void {
		$this->assertSame([], $this->service->activationBlockers($this->canonical('INVITE_USER_CAMPAIGN', CampaignStatus::ACTIVE)));
		$this->assertSame([], $this->service->activationBlockers($this->canonical('INVITE_USER_CAMPAIGN', CampaignStatus::RETIRED)));
	}

	public function testAFeaturedWindowThatAlreadyEndedStillBlocks(): void {
		$campaign = $this->canonical('FEATURED_OFFERS_CAMPAIGN');
		$campaign->setEndsAt(new \DateTime('2020-01-01'));

		$this->assertSame('WINDOW_ENDED', $this->service->activationBlockers($campaign)[0]['code']);
	}
}
