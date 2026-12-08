<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Tests\Unit\Service\Referral;

use OCA\Libresign\Db\CampaignMapper;
use OCA\Libresign\Db\CampaignReferralConfigMapper;
use OCA\Libresign\Db\ReferralInteraction;
use OCA\Libresign\Db\ReferralInteractionMapper;
use OCA\Libresign\Db\ReferralInvitation;
use OCA\Libresign\Db\ReferralInvitationMapper;
use OCA\Libresign\Enum\Campaign\CampaignStatus;
use OCA\Libresign\Enum\Referral\InvitationStatus;
use OCA\Libresign\Service\Referral\InteractionOutcome;
use OCA\Libresign\Service\Referral\InteractionService;
use OCA\Libresign\Service\Referral\ReferralTokenService;
use OCA\Libresign\Tests\Unit\Service\Campaign\CampaignFixtures;
use PHPUnit\Framework\MockObject\MockObject;

final class InteractionServiceTest extends \OCA\Libresign\Tests\Unit\TestCase {
	use CampaignFixtures;

	private const FINGERPRINT = 'fp-visitor';

	private ReferralTokenService $tokens;
	private string $raw;
	private ReferralInvitationMapper&MockObject $invitations;
	private CampaignMapper&MockObject $campaigns;
	private CampaignReferralConfigMapper&MockObject $configs;
	private ReferralInteractionMapper&MockObject $interactions;
	private InteractionService $service;

	public function setUp(): void {
		parent::setUp();
		$this->tokens = new ReferralTokenService();
		$this->raw = $this->tokens->generate();
		$this->invitations = $this->createMock(ReferralInvitationMapper::class);
		$this->campaigns = $this->createMock(CampaignMapper::class);
		$this->configs = $this->createMock(CampaignReferralConfigMapper::class);
		$this->interactions = $this->createMock(ReferralInteractionMapper::class);
		$this->service = new InteractionService($this->tokens, $this->invitations, $this->campaigns, $this->configs, $this->interactions);
	}

	private function invitation(string $expires = '+10 days', InvitationStatus $status = InvitationStatus::ACTIVE): ReferralInvitation {
		$invitation = new ReferralInvitation();
		$invitation->setId(3);
		$invitation->setCampaignId(5);
		$invitation->setInviterUserId('alice');
		$invitation->setTokenHash($this->tokens->hash($this->raw));
		$invitation->setTokenExpiresAt(new \DateTime($expires, new \DateTimeZone('UTC')));
		$invitation->setStatusEnum($status);

		return $invitation;
	}

	private function liveCampaign(?\OCA\Libresign\Db\CampaignReferralConfig $config = null, CampaignStatus $status = CampaignStatus::ACTIVE): void {
		$this->campaigns->method('findById')->willReturn($this->campaign($status));
		$this->configs->method('findByCampaignId')->willReturn($config ?? $this->referralConfig('LINK_CLICKED', 2, 100));
	}

	public function testAConfirmedClickIsRecordedWithItsOwnAttributionDeadline(): void {
		$this->invitations->method('findByTokenHash')->willReturn($this->invitation());
		$config = $this->referralConfig('LINK_CLICKED', 2, 100);
		$config->setAttributionWindow(5 * 86400);
		$this->liveCampaign($config);
		$this->interactions->method('findByInvitationAndDedupKey')->willReturn(null);
		$this->interactions->expects($this->once())->method('insert')->willReturnArgument(0);

		$before = time();
		$result = $this->service->confirm($this->raw, self::FINGERPRINT);

		$this->assertSame(InteractionOutcome::RECORDED, $result->outcome);
		$interaction = $result->interaction;
		$this->assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', (string)$interaction?->getInteractionId());
		$this->assertSame(self::FINGERPRINT, $interaction?->getFingerprintHash());
		$this->assertGreaterThanOrEqual($before + 5 * 86400, $interaction?->getAttributionExpiresAt()->getTimestamp());
		$this->assertSame(64, strlen((string)$interaction?->getDedupKey()));
	}

	public function testAttributionOutlivesTheTokenThatStartedIt(): void {
		// The token has a day left but the attribution window is thirty days.
		$this->invitations->method('findByTokenHash')->willReturn($this->invitation('+1 day'));
		$this->liveCampaign();
		$this->interactions->method('findByInvitationAndDedupKey')->willReturn(null);
		$this->interactions->method('insert')->willReturnArgument(0);

		$result = $this->service->confirm($this->raw, self::FINGERPRINT);

		$this->assertGreaterThan(
			$this->invitation('+1 day')->getTokenExpiresAt()->getTimestamp() + 20 * 86400,
			$result->interaction?->getAttributionExpiresAt()->getTimestamp(),
		);
	}

	public function testARepeatFromTheSameVisitorTheSameDayIsAnIdempotentNoOp(): void {
		$this->invitations->method('findByTokenHash')->willReturn($this->invitation());
		$this->liveCampaign();
		$existing = new ReferralInteraction();
		$existing->setInteractionId('11111111-2222-4333-8444-555555555555');
		$this->interactions->method('findByInvitationAndDedupKey')->willReturn($existing);
		$this->interactions->expects($this->never())->method('insert');

		$result = $this->service->confirm($this->raw, self::FINGERPRINT);

		$this->assertSame(InteractionOutcome::ALREADY_RECORDED, $result->outcome);
		$this->assertSame($existing, $result->interaction);
		$this->assertTrue($result->hasInteraction());
	}

	public function testDifferentVisitorsAreDifferentInteractions(): void {
		$this->invitations->method('findByTokenHash')->willReturn($this->invitation());
		$this->liveCampaign();
		$keys = [];
		$this->interactions->method('findByInvitationAndDedupKey')->willReturnCallback(function (int $id, string $key) use (&$keys) {
			$keys[] = $key;

			return null;
		});
		$this->interactions->method('insert')->willReturnArgument(0);

		$this->service->confirm($this->raw, 'visitor-a');
		$this->service->confirm($this->raw, 'visitor-b');

		$this->assertCount(2, array_unique($keys));
	}

	public function testAConcurrentDuplicateInsertResolvesToTheWinner(): void {
		$this->invitations->method('findByTokenHash')->willReturn($this->invitation());
		$this->liveCampaign();
		$winner = new ReferralInteraction();
		$winner->setInteractionId('11111111-2222-4333-8444-555555555555');
		$this->interactions->method('findByInvitationAndDedupKey')->willReturnOnConsecutiveCalls(null, $winner);
		$this->interactions->method('insert')->willThrowException($this->uniqueConstraintViolation());

		$result = $this->service->confirm($this->raw, self::FINGERPRINT);

		$this->assertSame(InteractionOutcome::ALREADY_RECORDED, $result->outcome);
		$this->assertSame($winner, $result->interaction);
	}

	public function testAnExpiredTokenStartsNoNewInteraction(): void {
		$this->invitations->method('findByTokenHash')->willReturn($this->invitation('-1 hour'));
		$this->interactions->expects($this->never())->method('insert');

		$result = $this->service->confirm($this->raw, self::FINGERPRINT);

		$this->assertSame(InteractionOutcome::EXPIRED, $result->outcome);
		$this->assertFalse($result->hasInteraction());
	}

	public function testARevokedLinkLooksLikeAnUnknownOne(): void {
		$this->invitations->method('findByTokenHash')->willReturn($this->invitation('+10 days', InvitationStatus::REVOKED));
		$this->interactions->expects($this->never())->method('insert');

		$this->assertSame(InteractionOutcome::INVALID, $this->service->confirm($this->raw, self::FINGERPRINT)->outcome);
	}

	public function testUnknownAndMalformedTokensRecordNothing(): void {
		$this->invitations->method('findByTokenHash')->willReturn(null);
		$this->interactions->expects($this->never())->method('insert');

		$this->assertSame(InteractionOutcome::INVALID, $this->service->confirm($this->raw, self::FINGERPRINT)->outcome);
		$this->assertSame(InteractionOutcome::INVALID, $this->service->confirm('not-a-token', self::FINGERPRINT)->outcome);
	}

	/**
	 * @dataProvider inactiveCampaigns
	 */
	public function testNoInteractionsOnceTheCampaignStopsAcceptingActivity(CampaignStatus $status): void {
		$this->invitations->method('findByTokenHash')->willReturn($this->invitation());
		$this->liveCampaign(null, $status);
		$this->interactions->expects($this->never())->method('insert');

		$this->assertSame(InteractionOutcome::INACTIVE, $this->service->confirm($this->raw, self::FINGERPRINT)->outcome);
	}

	public static function inactiveCampaigns(): array {
		return [[CampaignStatus::DRAFT], [CampaignStatus::RETIRED]];
	}

	public function testASignedInInviterOpeningTheirOwnLinkNeverCounts(): void {
		$this->invitations->method('findByTokenHash')->willReturn($this->invitation());
		$this->interactions->expects($this->never())->method('insert');

		$this->assertSame(InteractionOutcome::OWN_LINK, $this->service->confirm($this->raw, self::FINGERPRINT, 'alice')->outcome);
	}

	public function testLinkUsabilityCheckHasNoSideEffects(): void {
		$this->invitations->method('findByTokenHash')->willReturn($this->invitation());
		$this->liveCampaign();
		$this->interactions->expects($this->never())->method('insert');

		$this->assertTrue($this->service->isLinkUsable($this->raw));
		$this->assertFalse($this->service->isLinkUsable('garbage'));
	}

	public function testAHandoffCampaignGivesTheVisitorOneTokenLifetimeNotTheHiddenAttributionWindow(): void {
		$this->invitations->method('findByTokenHash')->willReturn($this->invitation('+1 day'));
		$config = $this->referralConfig('INVITATION_SENT', 1);
		$config->setReferralTokenTtl(7 * 86400);
		$config->setAttributionWindow(90 * 86400);
		$this->liveCampaign($config);
		$this->interactions->method('findByInvitationAndDedupKey')->willReturn(null);
		$this->interactions->method('insert')->willReturnArgument(0);

		$before = time();
		$result = $this->service->confirm($this->raw, self::FINGERPRINT);

		$deadline = $result->interaction?->getAttributionExpiresAt()->getTimestamp();
		$this->assertGreaterThanOrEqual($before + 7 * 86400, $deadline);
		$this->assertLessThan($before + 8 * 86400, $deadline, 'the 90-day window plays no part');
		$this->assertGreaterThan(
			$this->invitation('+1 day')->getTokenExpiresAt()->getTimestamp(),
			$deadline,
			'registration can finish after the token that started it has expired',
		);
	}

	public function testAClickCampaignStillUsesItsConfiguredAttributionWindow(): void {
		$this->invitations->method('findByTokenHash')->willReturn($this->invitation());
		$config = $this->referralConfig('FIRST_SIGNATURE', 1);
		$config->setReferralTokenTtl(7 * 86400);
		$config->setAttributionWindow(30 * 86400);
		$this->liveCampaign($config);
		$this->interactions->method('findByInvitationAndDedupKey')->willReturn(null);
		$this->interactions->method('insert')->willReturnArgument(0);

		$before = time();
		$result = $this->service->confirm($this->raw, self::FINGERPRINT);

		$this->assertGreaterThanOrEqual($before + 30 * 86400, $result->interaction?->getAttributionExpiresAt()->getTimestamp());
	}
}
