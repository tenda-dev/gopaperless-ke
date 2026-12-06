<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Tests\Unit\Service\Referral;

use OCA\Libresign\Service\Referral\AutomatedRequestDetector;
use OCA\Libresign\Service\Referral\ReferralConversionKey;
use OCA\Libresign\Service\Referral\ReferralTokenService;
use OCP\IRequest;

final class ReferralPrimitivesTest extends \OCA\Libresign\Tests\Unit\TestCase {
	public function testTokensAreHighEntropyHexAndUnique(): void {
		$tokens = new ReferralTokenService();
		$a = $tokens->generate();
		$b = $tokens->generate();

		$this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $a);
		$this->assertNotSame($a, $b);
		$this->assertTrue($tokens->isWellFormed($a));
	}

	public function testHashIsSha256OfTheRawTokenAndNotTheTokenItself(): void {
		$tokens = new ReferralTokenService();
		$raw = $tokens->generate();

		$this->assertSame(hash('sha256', $raw), $tokens->hash($raw));
		$this->assertNotSame($raw, $tokens->hash($raw));
		$this->assertSame(64, strlen($tokens->hash($raw)), 'fits the token_hash column');
	}

	/**
	 * @dataProvider malformedTokens
	 */
	public function testMalformedTokensAreRejectedBeforeAnyLookup(string $token): void {
		$this->assertFalse((new ReferralTokenService())->isWellFormed($token));
	}

	public static function malformedTokens(): array {
		return ['empty' => [''], 'short' => ['abc'], 'upper case' => [str_repeat('A', 64)], 'non hex' => [str_repeat('z', 64)], 'long' => [str_repeat('a', 65)]];
	}

	public function testClickAndUserKeysCannotCollideAcrossModes(): void {
		// Same numbers in both positions: only the mode prefix tells them apart.
		$this->assertNotSame(ReferralConversionKey::forClick(5, '7'), ReferralConversionKey::forUser(5, '7'));
		$this->assertSame(64, strlen(ReferralConversionKey::forClick(5, '7')));
	}

	public function testKeysAreDeterministicAndDistinguishTheirInputs(): void {
		$this->assertSame(ReferralConversionKey::forUser(5, 'alice'), ReferralConversionKey::forUser(5, 'alice'));
		$this->assertNotSame(ReferralConversionKey::forUser(5, 'alice'), ReferralConversionKey::forUser(6, 'alice'));
		$this->assertNotSame(ReferralConversionKey::forUser(5, 'alice'), ReferralConversionKey::forUser(5, 'bob'));
		$this->assertNotSame(ReferralConversionKey::forClick(1, 'i-1'), ReferralConversionKey::forClick(1, 'i-2'));
		$this->assertNotSame(ReferralConversionKey::forClick(1, 'i-1'), ReferralConversionKey::forClick(2, 'i-1'));
	}

	/**
	 * @dataProvider automatedRequests
	 */
	public function testAutomatedRequestsAreRecognised(array $headers): void {
		$this->assertTrue((new AutomatedRequestDetector())->isAutomated($this->request($headers)));
	}

	public static function automatedRequests(): array {
		return [
			'prefetch' => [['User-Agent' => 'Mozilla/5.0 Chrome/120', 'Sec-Purpose' => 'prefetch']],
			'legacy purpose' => [['User-Agent' => 'Mozilla/5.0 Safari', 'Purpose' => 'prefetch']],
			'firefox prefetch' => [['User-Agent' => 'Mozilla/5.0 Firefox', 'X-Moz' => 'prefetch']],
			'slack preview' => [['User-Agent' => 'Slackbot-LinkExpanding 1.0']],
			'safe links scanner' => [['User-Agent' => 'Mozilla/5.0 (compatible; Link Scanner)']],
			'curl' => [['User-Agent' => 'curl/8.0']],
			'no user agent' => [[]],
		];
	}

	public function testOrdinaryBrowsersAreNotFlagged(): void {
		$request = $this->request(['User-Agent' => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Safari/605.1.15']);
		$this->assertFalse((new AutomatedRequestDetector())->isAutomated($request));
	}

	/**
	 * @param array<string, string> $headers
	 */
	private function request(array $headers): IRequest {
		$request = $this->createMock(IRequest::class);
		$request->method('getHeader')->willReturnCallback(static fn (string $name): string => $headers[$name] ?? '');

		return $request;
	}
}
