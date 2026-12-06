<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Tests\Unit\Service\Referral;

use OCA\Libresign\Db\ReferralInteraction;
use OCA\Libresign\Db\ReferralInteractionMapper;
use OCA\Libresign\Service\Referral\ReferralAttributionService;
use OCA\Libresign\Service\Referral\VisitorFingerprinter;
use OCP\IConfig;

final class ReferralAttributionServiceTest extends \OCA\Libresign\Tests\Unit\TestCase {
	private const ID = '11111111-2222-4333-8444-555555555555';

	private function interaction(string $expires): ReferralInteraction {
		$interaction = new ReferralInteraction();
		$interaction->setAttributionExpiresAt(new \DateTime($expires, new \DateTimeZone('UTC')));

		return $interaction;
	}

	public function testAValidCookieInsideItsWindowResolves(): void {
		$mapper = $this->createMock(ReferralInteractionMapper::class);
		$interaction = $this->interaction('+1 day');
		$mapper->method('findByInteractionId')->with(self::ID)->willReturn($interaction);

		$this->assertSame($interaction, (new ReferralAttributionService($mapper))->resolve(self::ID, new \DateTimeImmutable()));
	}

	public function testAnExpiredAttributionDoesNotResolve(): void {
		$mapper = $this->createMock(ReferralInteractionMapper::class);
		$mapper->method('findByInteractionId')->willReturn($this->interaction('-1 second'));

		$this->assertNull((new ReferralAttributionService($mapper))->resolve(self::ID, new \DateTimeImmutable()));
	}

	/**
	 * @dataProvider hostileCookies
	 */
	public function testMalformedCookiesNeverReachTheDatabase(?string $cookie): void {
		$mapper = $this->createMock(ReferralInteractionMapper::class);
		$mapper->expects($this->never())->method('findByInteractionId');

		$this->assertNull((new ReferralAttributionService($mapper))->resolve($cookie, new \DateTimeImmutable()));
	}

	public static function hostileCookies(): array {
		return [[null], [''], ["' OR 1=1 --"], ['11111111-2222-4333-8444-55555555555'], [strtoupper(self::ID) . 'x']];
	}

	public function testFingerprintIsKeyedByTheServerSecretAndSeparatesVisitors(): void {
		$config = $this->createMock(IConfig::class);
		$config->method('getSystemValueString')->with('secret')->willReturn('s3cret');
		$fingerprinter = new VisitorFingerprinter($config);

		$a = $fingerprinter->fingerprint('10.0.0.1', 'UA');
		$this->assertSame($a, $fingerprinter->fingerprint('10.0.0.1', 'UA'));
		$this->assertNotSame($a, $fingerprinter->fingerprint('10.0.0.2', 'UA'));
		$this->assertNotSame($a, $fingerprinter->fingerprint('10.0.0.1', 'UA2'));
		$this->assertSame(hash_hmac('sha256', '10.0.0.1|UA', 's3cret'), $a);
		$this->assertStringNotContainsString('10.0.0.1', $a);
	}
}
