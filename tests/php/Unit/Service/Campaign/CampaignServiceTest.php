<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Tests\Unit\Service\Campaign;

use OCA\Libresign\Db\Campaign;
use OCA\Libresign\Db\CampaignMapper;
use OCA\Libresign\Enum\Campaign\CampaignStatus;
use OCA\Libresign\Exception\Campaign\CampaignNotFoundException;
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

	public function testActiveCampaignKeepsItsStartButMayRenameAndMoveItsEnd(): void {
		$campaign = $this->campaign(CampaignStatus::ACTIVE);
		$campaign->setStartsAt(new \DateTime('2026-01-01 00:00:00'));
		$this->campaigns->method('findByIdForUpdate')->willReturn($campaign);
		$this->campaigns->method('update')->willReturnArgument(0);

		$updated = $this->service->update(5, 'Renamed', new \DateTimeImmutable('2026-01-01 00:00:00'), new \DateTimeImmutable('2030-01-01'));
		$this->assertSame('Renamed', $updated->getName());
		$this->assertSame('2030-01-01', $updated->getEndsAt()?->format('Y-m-d'));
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
}
