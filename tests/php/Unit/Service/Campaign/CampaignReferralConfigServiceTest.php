<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Tests\Unit\Service\Campaign;

use OCA\Libresign\Db\CampaignMapper;
use OCA\Libresign\Db\CampaignReferralConfig;
use OCA\Libresign\Db\CampaignReferralConfigMapper;
use OCA\Libresign\Enum\Campaign\CampaignStatus;
use OCA\Libresign\Exception\Campaign\CampaignNotFoundException;
use OCA\Libresign\Exception\Campaign\CampaignRuleException;
use OCA\Libresign\Exception\Campaign\InvalidCampaignException;
use OCA\Libresign\Service\Campaign\CampaignReferralConfigService;
use OCA\Libresign\Service\Campaign\ReferralConfigInput;
use OCP\IDBConnection;
use PHPUnit\Framework\MockObject\MockObject;

final class CampaignReferralConfigServiceTest extends \OCA\Libresign\Tests\Unit\TestCase {
	use CampaignFixtures;

	private CampaignMapper&MockObject $campaigns;
	private CampaignReferralConfigMapper&MockObject $configs;
	private IDBConnection&MockObject $db;
	private CampaignReferralConfigService $service;

	public function setUp(): void {
		parent::setUp();
		$this->campaigns = $this->createMock(CampaignMapper::class);
		$this->configs = $this->createMock(CampaignReferralConfigMapper::class);
		$this->db = $this->createMock(IDBConnection::class);
		$this->service = new CampaignReferralConfigService($this->campaigns, $this->configs, $this->db);
	}

	private function input(): ReferralConfigInput {
		return new ReferralConfigInput('FIRST_SIGNATURE', 'SIGN_DOCUMENT', 3);
	}

	public function testCreatesTheConfigurationOfADraftUnderTheCampaignLock(): void {
		$this->campaigns->expects($this->once())->method('findByIdForUpdate')->with(5)->willReturn($this->campaign(CampaignStatus::DRAFT));
		$this->configs->method('findByCampaignId')->willReturn(null);
		$this->configs->expects($this->once())->method('insert')->willReturnCallback(function (CampaignReferralConfig $config) {
			$this->assertSame(5, $config->getCampaignId());
			$this->assertSame('FIRST_SIGNATURE', $config->getQualifyingAction());
			$this->assertSame(3, $config->getRewardUses());
			return $config;
		});
		$this->db->expects($this->once())->method('commit');

		$this->service->save(5, $this->input());
	}

	public function testReplacesAnExistingConfiguration(): void {
		$this->campaigns->method('findByIdForUpdate')->willReturn($this->campaign(CampaignStatus::DRAFT));
		$this->configs->method('findByCampaignId')->willReturn($this->referralConfig('FIRST_LOGIN'));
		$this->configs->expects($this->never())->method('insert');
		$this->configs->expects($this->once())->method('update')->willReturnArgument(0);

		$this->assertSame('FIRST_SIGNATURE', $this->service->save(5, $this->input())->getQualifyingAction());
	}

	/**
	 * @dataProvider lockedStatuses
	 */
	public function testConfigurationIsFrozenOnceTheCampaignIsLive(CampaignStatus $status): void {
		$this->campaigns->method('findByIdForUpdate')->willReturn($this->campaign($status));
		$this->configs->expects($this->never())->method('insert');
		$this->configs->expects($this->never())->method('update');
		$this->db->expects($this->once())->method('rollBack');

		$this->expectException(InvalidCampaignException::class);
		$this->service->save(5, $this->input());
	}

	public static function lockedStatuses(): array {
		return [[CampaignStatus::ACTIVE], [CampaignStatus::RETIRED]];
	}

	public function testInvalidInputNeverOpensATransaction(): void {
		$this->db->expects($this->never())->method('beginTransaction');
		$this->expectException(InvalidCampaignException::class);
		$this->service->save(5, new ReferralConfigInput('LINK_CLICKED', 'SIGN_DOCUMENT', 3));
	}

	public function testUnknownCampaignIsReported(): void {
		$this->campaigns->method('findByIdForUpdate')->willReturn(null);
		$this->expectException(CampaignNotFoundException::class);
		$this->service->save(99, $this->input());
	}

	public function testNoConfigurationIsActivatable(): void {
		$this->configs->method('findByCampaignId')->willReturn(null);
		$this->service->assertActivatable(5);
		$this->addToAssertionCount(1);
	}

	public function testAStoredInvitationSentConfigurationIsActivatable(): void {
		$this->configs->method('findByCampaignId')->willReturn($this->referralConfig('INVITATION_SENT'));
		$this->service->assertActivatable(5);
		$this->addToAssertionCount(1);
	}

	public function testAnInvitationSentConfigurationCanBeSavedOnADraft(): void {
		$this->campaigns->method('findByIdForUpdate')->willReturn($this->campaign(CampaignStatus::DRAFT));
		$this->configs->method('findByCampaignId')->willReturn(null);
		$this->configs->expects($this->once())->method('insert')->willReturnArgument(0);
		$saved = $this->service->save(5, new ReferralConfigInput('INVITATION_SENT', 'SIGN_DOCUMENT', 1));
		$this->assertSame('INVITATION_SENT', $saved->getQualifyingAction());
	}

	public function testAStoredConfigurationIsRevalidatedAtActivation(): void {
		$this->configs->method('findByCampaignId')->willReturn($this->referralConfig('LINK_CLICKED'));
		$this->expectException(InvalidCampaignException::class);
		$this->service->assertActivatable(5);
	}
	public function testAMerchandisingCampaignRefusesReferralConfigurationAndRollsBack(): void {
		$featured = $this->campaign(CampaignStatus::DRAFT);
		$featured->setCode('FEATURED_OFFERS_CAMPAIGN');
		$this->campaigns->method('findByIdForUpdate')->willReturn($featured);
		$this->configs->expects($this->never())->method('insert');
		$this->configs->expects($this->never())->method('update');
		$this->db->expects($this->once())->method('rollBack');
		$this->db->expects($this->never())->method('commit');

		try {
			$this->service->save(5, $this->input());
			$this->fail('Referral configuration must not attach to a merchandising campaign');
		} catch (CampaignRuleException $e) {
			$this->assertSame(CampaignRuleException::PURPOSE_MISMATCH, $e->errorCode);
			$this->assertSame(409, $e->httpStatus);
		}
	}

	public function testAReferralCampaignAcceptsItsConfiguration(): void {
		$invite = $this->campaign(CampaignStatus::DRAFT);
		$invite->setCode('INVITE_USER_CAMPAIGN');
		$this->campaigns->method('findByIdForUpdate')->willReturn($invite);
		$this->configs->method('findByCampaignId')->willReturn(null);
		$this->configs->expects($this->once())->method('insert')->willReturnArgument(0);
		$this->db->expects($this->once())->method('commit');

		$this->service->save(5, $this->input());
	}
}
