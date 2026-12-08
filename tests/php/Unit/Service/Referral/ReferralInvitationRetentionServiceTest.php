<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Tests\Unit\Service\Referral;

use OCA\Libresign\Db\ReferralInvitationMapper;
use OCA\Libresign\Service\Referral\InvitationSendPolicy;
use OCA\Libresign\Service\Referral\ReferralInvitationRetentionService;

final class ReferralInvitationRetentionServiceTest extends \OCA\Libresign\Tests\Unit\TestCase {
	public function testExpiredCiphertextsAreClearedNowAndRecipientsOnlyAfterTheRetentionPeriod(): void {
		$now = new \DateTimeImmutable('2026-12-08 12:00:00', new \DateTimeZone('UTC'));
		$mapper = $this->createMock(ReferralInvitationMapper::class);
		$mapper->expects($this->once())->method('clearExpiredCiphertexts')
			->with($this->callback(fn (\DateTimeInterface $t) => $t == $now), $this->greaterThan(0))->willReturn(4);
		$mapper->expects($this->once())->method('clearRecipientsOfEndedCampaigns')
			->with($this->callback(fn (\DateTimeInterface $t) => $t == $now->modify('-90 days')), $this->greaterThan(0))->willReturn(2);

		$this->assertSame(['ciphertexts' => 4, 'recipients' => 2], (new ReferralInvitationRetentionService($mapper))->purgeBatch($now));
	}

	public function testTheRetentionPeriodIsNinetyDays(): void {
		$this->assertSame(90, InvitationSendPolicy::RECIPIENT_RETENTION_DAYS);
		$this->assertSame(300, InvitationSendPolicy::SEND_LEASE_SECONDS);
		$this->assertSame(900, InvitationSendPolicy::RESEND_COOLDOWN_SECONDS);
	}

	public function testThePurgeNeverTouchesRewardConversionOrBudgetTables(): void {
		$mapper = (string)file_get_contents(dirname(__DIR__, 5) . '/lib/Db/ReferralInvitationMapper.php');
		$start = strpos($mapper, 'public function clearExpiredCiphertexts');
		$body = (string)preg_replace('#/\*.*?\*/#s', '', substr($mapper, $start, strpos($mapper, 'private function selectBy') - $start));

		$this->assertStringNotContainsString('conversions', $body);
		$this->assertStringNotContainsString('reward', strtolower($body));
		$this->assertStringContainsString("isNotNull('i.recipient_email')", $body);
		$this->assertStringContainsString("isNotNull('token_ciphertext')", $body);
		$this->assertStringContainsString("'retired'", $body, 'a retired campaign counts as ended');
	}
}
