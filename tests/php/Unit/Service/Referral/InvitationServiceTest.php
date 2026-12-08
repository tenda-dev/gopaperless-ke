<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Tests\Unit\Service\Referral;

use OCA\Libresign\Db\CampaignMapper;
use OCA\Libresign\Db\CampaignReferralConfigMapper;
use OCA\Libresign\Db\ReferralInvitation;
use OCA\Libresign\Db\ReferralInvitationMapper;
use OCA\Libresign\Enum\Campaign\CampaignStatus;
use OCA\Libresign\Enum\Referral\InvitationStatus;
use OCA\Libresign\Exception\Campaign\CampaignNotFoundException;
use OCA\Libresign\Exception\Campaign\InvalidCampaignException;
use OCA\Libresign\Service\Referral\InvitationService;
use OCA\Libresign\Service\Referral\ReferralLinkBuilder;
use OCA\Libresign\Service\Referral\ReferralTokenService;
use OCA\Libresign\Tests\Unit\Service\Campaign\CampaignFixtures;
use PHPUnit\Framework\MockObject\MockObject;

final class InvitationServiceTest extends \OCA\Libresign\Tests\Unit\TestCase {
	use CampaignFixtures;

	private CampaignMapper&MockObject $campaigns;
	private CampaignReferralConfigMapper&MockObject $configs;
	private ReferralInvitationMapper&MockObject $invitations;
	private ReferralLinkBuilder&MockObject $links;
	private InvitationService $service;

	public function setUp(): void {
		parent::setUp();
		$this->campaigns = $this->createMock(CampaignMapper::class);
		$this->configs = $this->createMock(CampaignReferralConfigMapper::class);
		$this->invitations = $this->createMock(ReferralInvitationMapper::class);
		$this->links = $this->createMock(ReferralLinkBuilder::class);
		$this->service = new InvitationService($this->campaigns, $this->configs, $this->invitations, new ReferralTokenService(), $this->links);
	}

	public function testStoresOnlyTheHashAndPutsTheRawTokenInTheLinkOnly(): void {
		$this->campaigns->method('findByUuid')->willReturn($this->campaign());
		$this->configs->method('findByCampaignId')->willReturn($this->referralConfig());
		$stored = null;
		$this->invitations->method('insert')->willReturnCallback(function (ReferralInvitation $invitation) use (&$stored) {
			$stored = $invitation;

			return $invitation;
		});
		$linkedToken = null;
		$this->links->method('build')->willReturnCallback(function (string $raw) use (&$linkedToken) {
			$linkedToken = $raw;

			return 'https://example.test/p/ref/' . $raw;
		});

		$created = $this->service->create('uuid', 'alice');

		$this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', (string)$linkedToken);
		$this->assertSame(hash('sha256', (string)$linkedToken), $stored?->getTokenHash());
		$this->assertNotSame($linkedToken, $stored?->getTokenHash());
		$this->assertSame('alice', $stored?->getInviterUserId());
		$this->assertSame(InvitationStatus::ACTIVE, $stored?->getStatusEnum());
		$this->assertSame('https://example.test/p/ref/' . $linkedToken, $created->link);
		foreach (get_object_vars($stored) as $value) {
			$this->assertNotSame($linkedToken, $value, 'the raw token is not held on the entity');
		}
	}

	public function testTokenExpiryIsSnapshottedFromTheConfigurationTtl(): void {
		$this->campaigns->method('findByUuid')->willReturn($this->campaign());
		$config = $this->referralConfig();
		$config->setReferralTokenTtl(7 * 86400);
		$this->configs->method('findByCampaignId')->willReturn($config);
		$this->invitations->method('insert')->willReturnArgument(0);
		$this->links->method('build')->willReturn('x');

		$before = time();
		$created = $this->service->create('uuid', 'alice');
		$after = time();

		$expiry = $created->invitation->getTokenExpiresAt()->getTimestamp();
		$this->assertGreaterThanOrEqual($before + 7 * 86400, $expiry);
		$this->assertLessThanOrEqual($after + 7 * 86400, $expiry);
	}

	public function testEveryInvitationGetsAFreshToken(): void {
		$this->campaigns->method('findByUuid')->willReturn($this->campaign());
		$this->configs->method('findByCampaignId')->willReturn($this->referralConfig());
		$hashes = [];
		$this->invitations->method('insert')->willReturnCallback(function (ReferralInvitation $invitation) use (&$hashes) {
			$hashes[] = $invitation->getTokenHash();

			return $invitation;
		});
		$this->links->method('build')->willReturn('x');

		$this->service->create('uuid', 'alice');
		$this->service->create('uuid', 'alice');

		$this->assertCount(2, array_unique($hashes));
	}

	/**
	 * @dataProvider campaignsNotAcceptingReferrals
	 */
	public function testInvitationsAreRefusedUnlessTheCampaignAcceptsActivity(CampaignStatus $status): void {
		$this->campaigns->method('findByUuid')->willReturn($this->campaign($status));
		$this->configs->method('findByCampaignId')->willReturn($this->referralConfig());
		$this->invitations->expects($this->never())->method('insert');
		$this->expectException(InvalidCampaignException::class);
		$this->service->create('uuid', 'alice');
	}

	public static function campaignsNotAcceptingReferrals(): array {
		return [[CampaignStatus::DRAFT], [CampaignStatus::RETIRED]];
	}

	public function testACampaignOutsideItsWindowIsRefused(): void {
		$campaign = $this->campaign();
		$campaign->setEndsAt(new \DateTime('2020-01-01'));
		$this->campaigns->method('findByUuid')->willReturn($campaign);
		$this->configs->method('findByCampaignId')->willReturn($this->referralConfig());
		$this->expectException(InvalidCampaignException::class);
		$this->service->create('uuid', 'alice');
	}

	public function testACampaignWithoutAReferralProgrammeIsRefused(): void {
		$this->campaigns->method('findByUuid')->willReturn($this->campaign());
		$this->configs->method('findByCampaignId')->willReturn(null);
		$this->expectException(InvalidCampaignException::class);
		$this->service->create('uuid', 'alice');
	}

	public function testUnknownCampaignIsReported(): void {
		$this->campaigns->method('findByUuid')->willReturn(null);
		$this->expectException(CampaignNotFoundException::class);
		$this->service->create('nope', 'alice');
	}

	public function testOnlyTheInviterCanRevokeAndOthersCannotProbeIds(): void {
		$invitation = new ReferralInvitation();
		$invitation->setId(3);
		$invitation->setInviterUserId('alice');
		$this->invitations->method('findById')->willReturn($invitation);
		$this->invitations->expects($this->never())->method('update');

		$this->expectException(CampaignNotFoundException::class);
		$this->service->revoke(3, 'mallory');
	}

	public function testRevokingStopsTheLinkAndIsIdempotent(): void {
		$invitation = new ReferralInvitation();
		$invitation->setId(3);
		$invitation->setInviterUserId('alice');
		$invitation->setTokenExpiresAt(new \DateTime('+1 day'));
		$this->invitations->method('findById')->willReturn($invitation);
		$this->invitations->expects($this->once())->method('update')->willReturnArgument(0);

		$this->assertSame(InvitationStatus::REVOKED, $this->service->revoke(3, 'alice')->getStatusEnum());
		$this->assertSame(InvitationStatus::REVOKED, $this->service->revoke(3, 'alice')->getStatusEnum());
		$this->assertFalse($invitation->isUsableAt(new \DateTime()));
	}

	public function testAvailableCampaignsListsOnlyActiveOnesWithAProgramme(): void {
		$withProgramme = $this->campaign(CampaignStatus::ACTIVE, 5);
		$without = $this->campaign(CampaignStatus::ACTIVE, 6);
		$this->campaigns->method('listByStatus')->with(CampaignStatus::ACTIVE)->willReturn([$withProgramme, $without]);
		$this->configs->method('findByCampaignId')->willReturnCallback(fn (int $id) => $id === 5 ? $this->referralConfig() : null);

		$available = $this->service->availableCampaigns();

		$this->assertCount(1, $available);
		$this->assertSame(5, $available[0]['campaign']->getId());
	}
	public function testMerchandisingCampaignsAreNeverOfferedAsReferralProgrammes(): void {
		$referral = $this->campaign(CampaignStatus::ACTIVE, 5);
		$referral->setCode('INVITE_USER_CAMPAIGN');
		$featured = $this->campaign(CampaignStatus::ACTIVE, 6);
		$featured->setCode('FEATURED_OFFERS_CAMPAIGN');
		$this->campaigns->method('listByStatus')->willReturn([$featured, $referral]);
		// Even a configuration that somehow exists for the merchandising campaign is ignored.
		$this->configs->method('findByCampaignId')->willReturnCallback(fn (int $id) => $this->referralConfig('FIRST_SIGNATURE', null, null, $id));

		$available = $this->service->availableCampaigns();

		$this->assertSame([5], array_map(static fn (array $row) => $row['campaign']->getId(), $available));
	}

	public function testReferralAndCustomCampaignsWithAProgrammeStayDiscoverable(): void {
		$referral = $this->campaign(CampaignStatus::ACTIVE, 5);
		$referral->setCode('INVITE_USER_CAMPAIGN');
		$custom = $this->campaign(CampaignStatus::ACTIVE, 6);
		$custom->setCode('LAUNCH');
		$customWithout = $this->campaign(CampaignStatus::ACTIVE, 7);
		$customWithout->setCode('PLAIN');
		$this->campaigns->method('listByStatus')->willReturn([$referral, $custom, $customWithout]);
		$this->configs->method('findByCampaignId')->willReturnCallback(fn (int $id) => $id === 7 ? null : $this->referralConfig('FIRST_SIGNATURE', null, null, $id));

		$available = $this->service->availableCampaigns();

		$this->assertSame([5, 6], array_map(static fn (array $row) => $row['campaign']->getId(), $available));
	}

	public function testAnInactiveReferralCampaignIsNotDiscoverable(): void {
		$expired = $this->campaign(CampaignStatus::ACTIVE, 5);
		$expired->setCode('INVITE_USER_CAMPAIGN');
		$expired->setEndsAt(new \DateTime('2020-01-01'));
		$this->campaigns->method('listByStatus')->willReturn([$expired]);
		$this->configs->method('findByCampaignId')->willReturn($this->referralConfig());

		$this->assertSame([], $this->service->availableCampaigns());
	}

	public function testCreatingAnInvitationNeverRecordsAHandoffOrTouchesRewards(): void {
		$this->campaigns->method('findByUuid')->willReturn($this->campaign());
		$this->configs->method('findByCampaignId')->willReturn($this->referralConfig());
		$this->invitations->expects($this->never())->method('recordMailHandoff');
		$stored = null;
		$this->invitations->method('insert')->willReturnCallback(function (ReferralInvitation $invitation) use (&$stored) {
			$stored = $invitation;

			return $invitation;
		});
		$this->links->method('build')->willReturn('https://example.test/p/ref/x');

		$this->service->create('uuid', 'alice');

		$this->assertNull($stored?->getMailHandoffAt());
	}

	public function testInvitationServiceHasNoRoomToCreateConversionsOrRewards(): void {
		$dependencies = array_map(
			static fn (\ReflectionParameter $parameter) => (string)$parameter->getType(),
			(new \ReflectionClass(InvitationService::class))->getConstructor()->getParameters(),
		);
		foreach ($dependencies as $type) {
			$this->assertStringNotContainsString('Reward', $type);
			$this->assertStringNotContainsString('Conversion', $type);
			$this->assertStringNotContainsString('Qualification', $type);
			$this->assertStringNotContainsString('Mailer', $type);
		}
	}
}
