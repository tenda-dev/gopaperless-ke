<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Tests\Unit\Service\Referral;

use OCA\Libresign\Db\CampaignMapper;
use OCA\Libresign\Db\CampaignReferralConfigMapper;
use OCA\Libresign\Db\ReferralAttribution;
use OCA\Libresign\Db\ReferralAttributionMapper;
use OCA\Libresign\Db\ReferralInteraction;
use OCA\Libresign\Db\ReferralInvitation;
use OCA\Libresign\Db\ReferralInvitationMapper;
use OCA\Libresign\Enum\Campaign\CampaignStatus;
use OCA\Libresign\Service\Referral\ReferralAccountAttributionService;
use OCA\Libresign\Service\Referral\ReferralAttributionService;
use OCA\Libresign\Service\Referral\RegisteredAccountLookup;
use OCA\Libresign\Tests\Unit\Service\Campaign\CampaignFixtures;
use OCP\IUser;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\LoggerInterface;

/**
 * Strategy A account attribution over test doubles. It proves our decisions
 * (paths, precedence, eligibility, first-wins handling); the unique index and
 * the SQL behind the eligibility query are runtime checks.
 */
final class ReferralAccountAttributionServiceTest extends \OCA\Libresign\Tests\Unit\TestCase {
	use CampaignFixtures;

	private ReferralAttributionService&MockObject $interactions;
	private ReferralInvitationMapper&MockObject $invitations;
	private CampaignMapper&MockObject $campaigns;
	private CampaignReferralConfigMapper&MockObject $configs;
	private ReferralAttributionMapper&MockObject $attributions;
	private RegisteredAccountLookup&MockObject $accounts;
	private ReferralAccountAttributionService $service;
	/** @var list<ReferralAttribution> */
	private array $stored = [];
	private string $action = 'INVITATION_SENT';
	private CampaignStatus $campaignStatus = CampaignStatus::ACTIVE;

	public function setUp(): void {
		parent::setUp();
		$this->interactions = $this->createMock(ReferralAttributionService::class);
		$this->invitations = $this->createMock(ReferralInvitationMapper::class);
		$this->campaigns = $this->createMock(CampaignMapper::class);
		$this->configs = $this->createMock(CampaignReferralConfigMapper::class);
		$this->attributions = $this->createMock(ReferralAttributionMapper::class);
		$this->accounts = $this->createMock(RegisteredAccountLookup::class);

		$this->campaigns->method('findById')->willReturnCallback(fn () => $this->campaign($this->campaignStatus));
		$this->configs->method('findByCampaignId')->willReturnCallback(fn () => $this->referralConfig($this->action, 1));
		$this->attributions->method('findByCampaignAndUser')->willReturnCallback(function (int $campaign, string $user): ?ReferralAttribution {
			foreach ($this->stored as $a) {
				if ($a->getCampaignId() === $campaign && $a->getInvitedUserId() === $user) {
					return $a;
				}
			}

			return null;
		});
		$this->attributions->method('insert')->willReturnCallback(function (ReferralAttribution $a): ReferralAttribution {
			$this->stored[] = $a;

			return $a;
		});
		$this->service = new ReferralAccountAttributionService(
			$this->interactions, $this->invitations, $this->campaigns, $this->configs,
			$this->attributions, $this->accounts, $this->createMock(LoggerInterface::class),
		);
	}

	private function user(string $uid = 'bob'): IUser {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);

		return $user;
	}

	private function invitation(int $id = 3, string $inviter = 'alice', int $campaign = 5): ReferralInvitation {
		$invitation = new ReferralInvitation();
		$invitation->setId($id);
		$invitation->setCampaignId($campaign);
		$invitation->setInviterUserId($inviter);

		return $invitation;
	}

	private function cookieFor(ReferralInvitation $invitation): void {
		$interaction = new ReferralInteraction();
		$interaction->setInvitationId($invitation->getId());
		$interaction->setCampaignId($invitation->getCampaignId());
		$interaction->setInteractionId('11111111-2222-4333-8444-555555555555');
		$this->interactions->method('resolve')->willReturn($interaction);
		$this->invitations->method('findById')->willReturn($invitation);
	}

	public function testTheCookiePathAttributesTheAccountWithItsInteraction(): void {
		$this->cookieFor($this->invitation());
		$this->invitations->expects($this->never())->method('findEligibleForEmailAttribution');

		$this->service->attribute($this->user(), 'cookie');

		$this->assertCount(1, $this->stored);
		$this->assertSame([5, 3, 'bob', '11111111-2222-4333-8444-555555555555'], [
			$this->stored[0]->getCampaignId(), $this->stored[0]->getInvitationId(),
			$this->stored[0]->getInvitedUserId(), $this->stored[0]->getInteractionId(),
		]);
	}

	public function testTheCookieWinsOverAnEmailMatch(): void {
		$this->cookieFor($this->invitation(3));
		$this->accounts->method('candidateEmails')->willReturn(['bob@example.test']);
		$this->invitations->method('findEligibleForEmailAttribution')->willReturn([$this->invitation(1)]);

		$this->service->attribute($this->user(), 'cookie');

		$this->assertCount(1, $this->stored);
		$this->assertSame(3, $this->stored[0]->getInvitationId());
		$this->assertNotNull($this->stored[0]->getInteractionId());
	}

	public function testWithoutACookieTheInvitedEmailAttributesTheAccountWithNoInteraction(): void {
		$this->interactions->method('resolve')->willReturn(null);
		$this->accounts->method('candidateEmails')->willReturn(['bob@example.test']);
		$this->invitations->expects($this->once())->method('findEligibleForEmailAttribution')
			->with(['bob@example.test'], $this->anything())->willReturn([$this->invitation(7)]);

		$this->service->attribute($this->user(), null);

		$this->assertCount(1, $this->stored);
		$this->assertSame(7, $this->stored[0]->getInvitationId());
		$this->assertNull($this->stored[0]->getInteractionId());
	}

	public function testTheLowestInvitationIdWinsWithinACampaign(): void {
		$this->interactions->method('resolve')->willReturn(null);
		$this->accounts->method('candidateEmails')->willReturn(['a@example.test', 'b@example.test']);
		$this->invitations->method('findEligibleForEmailAttribution')->willReturn([$this->invitation(4), $this->invitation(9)]);

		$this->service->attribute($this->user(), null);

		$this->assertCount(1, $this->stored, 'one account, one invitation per campaign');
		$this->assertSame(4, $this->stored[0]->getInvitationId());
	}

	public function testAnAccountIsAttributedOncePerCampaign(): void {
		$this->interactions->method('resolve')->willReturn(null);
		$this->accounts->method('candidateEmails')->willReturn(['bob@example.test']);
		$this->invitations->method('findEligibleForEmailAttribution')->willReturn([$this->invitation(4, 'alice', 5), $this->invitation(6, 'dave', 8)]);

		$this->service->attribute($this->user(), null);

		$this->assertSame([5, 8], array_map(fn (ReferralAttribution $a) => $a->getCampaignId(), $this->stored));
	}

	public function testFirstWinsAnExistingAttributionIsNeverReplaced(): void {
		$existing = new ReferralAttribution();
		$existing->setCampaignId(5);
		$existing->setInvitationId(1);
		$existing->setInvitedUserId('bob');
		$this->stored[] = $existing;
		$this->cookieFor($this->invitation(3));

		$this->service->attribute($this->user(), 'cookie');

		$this->assertCount(1, $this->stored);
		$this->assertSame(1, $this->stored[0]->getInvitationId());
	}

	public function testALosingConcurrentInsertIsNotAnError(): void {
		$this->attributions = $this->createMock(ReferralAttributionMapper::class);
		$this->attributions->method('findByCampaignAndUser')->willReturn(null);
		$this->attributions->method('insert')->willThrowException($this->uniqueConstraintViolation());
		$service = new ReferralAccountAttributionService(
			$this->interactions, $this->invitations, $this->campaigns, $this->configs,
			$this->attributions, $this->accounts, $this->createMock(LoggerInterface::class),
		);
		$this->cookieFor($this->invitation());

		$service->attribute($this->user(), 'cookie');
		$this->addToAssertionCount(1);
	}

	public function testOtherDatabaseFailuresPropagateToTheListenerWhichSwallowsThem(): void {
		$this->attributions = $this->createMock(ReferralAttributionMapper::class);
		$this->attributions->method('findByCampaignAndUser')->willReturn(null);
		$this->attributions->method('insert')->willThrowException(new \OCP\DB\Exception('down'));
		$service = new ReferralAccountAttributionService(
			$this->interactions, $this->invitations, $this->campaigns, $this->configs,
			$this->attributions, $this->accounts, $this->createMock(LoggerInterface::class),
		);
		$this->cookieFor($this->invitation());

		$this->expectException(\OCP\DB\Exception::class);
		$service->attribute($this->user(), 'cookie');
	}

	public function testSelfReferralIsNeverAttributed(): void {
		$this->cookieFor($this->invitation(3, 'bob'));
		$this->accounts->method('candidateEmails')->willReturn(['bob@example.test']);
		$this->invitations->method('findEligibleForEmailAttribution')->willReturn([$this->invitation(3, 'bob')]);

		$this->service->attribute($this->user('bob'), 'cookie');

		$this->assertSame([], $this->stored);
	}

	/**
	 * Strategy B: the cookie is for the existing pending-conversion flow, and the
	 * hand-off eligibility query never returns B campaigns, so nothing is written.
	 */
	public function testAStrategyBCampaignGetsNoAttributionRowFromItsCookie(): void {
		$this->action = 'FIRST_SIGNATURE';
		$this->cookieFor($this->invitation());
		$this->accounts->method('candidateEmails')->willReturn([]);

		$this->service->attribute($this->user(), 'cookie');

		$this->assertSame([], $this->stored);
	}

	public function testARetiredCampaignTakesNoNewAttribution(): void {
		$this->campaignStatus = CampaignStatus::RETIRED;
		$this->cookieFor($this->invitation());
		$this->accounts->method('candidateEmails')->willReturn([]);

		$this->service->attribute($this->user(), 'cookie');

		$this->assertSame([], $this->stored);
	}

	public function testAnAccountWithNoEmailCandidatesQueriesNothing(): void {
		$this->interactions->method('resolve')->willReturn(null);
		$this->accounts->method('candidateEmails')->willReturn([]);
		$this->invitations->expects($this->never())->method('findEligibleForEmailAttribution');

		$this->service->attribute($this->user(), null);

		$this->assertSame([], $this->stored);
	}

	public function testAnEmptyUidIsIgnored(): void {
		$this->interactions->expects($this->never())->method('resolve');

		$this->service->attribute($this->user(''), 'cookie');
	}

	public function testItCreatesNoConversionAndHasNoRoomToTouchRecoveryOrRewards(): void {
		$dependencies = array_map(
			static fn (\ReflectionParameter $parameter) => (string)$parameter->getType(),
			(new \ReflectionClass(ReferralAccountAttributionService::class))->getConstructor()->getParameters(),
		);
		foreach ($dependencies as $type) {
			$this->assertStringNotContainsString('Conversion', $type);
			$this->assertStringNotContainsString('Reward', $type);
			$this->assertStringNotContainsString('Qualification', $type);
		}
	}

	public function testTheEligibilityQueryRequiresHandoffActiveStatusAndAnUnexpiredToken(): void {
		$mapper = (string)file_get_contents(dirname(__DIR__, 5) . '/lib/Db/ReferralInvitationMapper.php');
		$start = strpos($mapper, 'function findEligibleForEmailAttribution');
		$body = substr($mapper, $start, strpos($mapper, 'public function claimSend') - $start);

		$this->assertStringContainsString("isNotNull('i.mail_handoff_at')", $body);
		$this->assertStringContainsString("eq('i.status'", $body);
		$this->assertStringContainsString('InvitationStatus::ACTIVE', $body);
		$this->assertStringContainsString("gt('i.token_expires_at'", $body);
		$this->assertStringContainsString('ReferralQualifyingAction::INVITATION_SENT', $body, 'only hand-off campaigns');
		$this->assertStringContainsString("orderBy('i.id', 'ASC')", $body);
	}
}
