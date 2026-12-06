<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Tests\Unit\Service\Pricing;

use OCA\Libresign\Enum\Offer\OfferType;
use OCA\Libresign\Exception\Quote\QuoteExpiredException;
use OCA\Libresign\Service\Payment\DTO\PricingDTO;
use OCA\Libresign\Service\Pricing\QuoteTokenService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;
use OCP\IConfig;
use PHPUnit\Framework\Attributes\DataProvider;

final class QuoteTokenServiceTest extends \OCA\Libresign\Tests\Unit\TestCase {
	private int $now = 1796000000;
	private int $ttlSetting = 120;
	private string $secret = 'instance-secret';

	private function service(): QuoteTokenService {
		$config = $this->createMock(IConfig::class);
		$config->method('getSystemValueString')->with('secret')->willReturnCallback(fn () => $this->secret);
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueInt')->with('libresign', 'quote_token_ttl', 120)->willReturnCallback(fn () => $this->ttlSetting);
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getTime')->willReturnCallback(fn () => $this->now);

		return new QuoteTokenService($config, $appConfig, $time);
	}

	private function pricing(?int $versionId = 101): PricingDTO {
		return new PricingDTO(
			7, $versionId, 'PACK_50', 1, OfferType::FIXED, 'SIGN_CREDIT', 50,
			8000, 400000, 40000, 360000, 'KES',
			'', '', '', '', 40000, '', 150, new \DateTimeImmutable('2026-12-06T10:00:00+00:00'),
		);
	}

	public function testRoundTripCarriesTheFullBoundPayload(): void {
		$issued = $this->service()->issue($this->pricing(), 'KES', 360000);

		$payload = $this->service()->verify($issued->token);

		$this->assertSame($this->now + 120, $issued->expiresAt);
		$this->assertSame(
			[101, 50, 400000, 40000, 360000, 'KES', 'KES', 360000, 150, '2026-12-06T10:00:00+00:00', $this->now + 120],
			[
				$payload->offerVersionId, $payload->quantity, $payload->baseAmount, $payload->discountAmount, $payload->finalAmount,
				$payload->currency, $payload->displayCurrency, $payload->displayAmount, $payload->resolvedBenefitUses,
				$payload->resolvedAt, $payload->expiresAt,
			],
		);
	}

	public function testDisplayFieldsAreOptional(): void {
		$payload = $this->service()->verify($this->service()->issue($this->pricing(), null, null)->token);

		$this->assertNull($payload->displayCurrency);
		$this->assertNull($payload->displayAmount);
	}

	public function testExpiresAtItsDeadline(): void {
		$token = $this->service()->issue($this->pricing(), null, null)->token;

		$this->now += 119;
		$this->service()->verify($token);

		$this->now += 1;
		$this->expectException(QuoteExpiredException::class);
		$this->service()->verify($token);
	}

	public function testLifetimeIsConfigurableAndBoundedByTheFxRateAge(): void {
		$this->ttlSetting = 30;
		$this->assertSame(30, $this->service()->ttl());

		$this->ttlSetting = 999999;
		$this->assertSame(4 * 60 * 60, $this->service()->ttl());

		$this->ttlSetting = 0;
		$this->assertSame(1, $this->service()->ttl());
	}

	#[DataProvider('unreadable')]
	public function testRejectsAnythingButAnIntactToken(?string $token): void {
		$this->expectException(QuoteExpiredException::class);

		$this->service()->verify($token);
	}

	public static function unreadable(): array {
		return [
			'missing' => [null],
			'empty' => [''],
			'no signature' => ['abc'],
			'too many parts' => ['a.b.c'],
			'not base64' => ['!!!.???'],
			'unsigned json' => [rtrim(strtr(base64_encode('{"v":1}'), '+/', '-_'), '=') . '.' . rtrim(strtr(base64_encode('x'), '+/', '-_'), '=')],
		];
	}

	public function testTamperedPayloadIsRejected(): void {
		$token = $this->service()->issue($this->pricing(), null, null)->token;
		[$body, $signature] = explode('.', $token);
		$data = json_decode(base64_decode(strtr($body, '-_', '+/')), true);
		$data['finalAmount'] = 1;
		$forged = rtrim(strtr(base64_encode(json_encode($data)), '+/', '-_'), '=') . '.' . $signature;

		$this->expectException(QuoteExpiredException::class);
		$this->service()->verify($forged);
	}

	public function testATokenFromAnotherInstanceIsRejected(): void {
		$token = $this->service()->issue($this->pricing(), null, null)->token;

		$this->secret = 'a-different-secret';
		$this->expectException(QuoteExpiredException::class);
		$this->service()->verify($token);
	}

	public function testLegacyPricingCannotBeSigned(): void {
		$this->expectException(\LogicException::class);

		$this->service()->issue($this->pricing(null), null, null);
	}
}
