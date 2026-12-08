<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Tests\Unit\Service\Referral;

use OCA\Libresign\Service\Referral\ReferralTokenService;
use OCA\Libresign\Service\Referral\ReferralTokenVault;
use OCP\Security\ICrypto;
use PHPUnit\Framework\MockObject\MockObject;

final class ReferralTokenVaultTest extends \OCA\Libresign\Tests\Unit\TestCase {
	private ICrypto&MockObject $crypto;
	private ReferralTokenService $tokens;
	private ReferralTokenVault $vault;

	public function setUp(): void {
		parent::setUp();
		$this->crypto = $this->createMock(ICrypto::class);
		$this->tokens = new ReferralTokenService();
		$this->vault = new ReferralTokenVault($this->crypto, $this->tokens);
	}

	public function testSealingUsesTheNextcloudCrypto(): void {
		$this->crypto->expects($this->once())->method('encrypt')->with('RAW')->willReturn('ciphertext');

		$this->assertSame('ciphertext', $this->vault->seal('RAW'));
	}

	public function testATokenIsOpenedOnlyWhenItHashesToTheStoredHash(): void {
		$raw = $this->tokens->generate();
		$this->crypto->method('decrypt')->with('ciphertext')->willReturn($raw);

		$this->assertSame($raw, $this->vault->open('ciphertext', $this->tokens->hash($raw)));
	}

	public function testATokenThatDoesNotMatchTheHashIsNeverReturned(): void {
		$this->crypto->method('decrypt')->willReturn($this->tokens->generate());

		$this->assertNull($this->vault->open('ciphertext', $this->tokens->hash($this->tokens->generate())));
	}

	public function testAMalformedDecryptedValueIsNeverReturned(): void {
		$this->crypto->method('decrypt')->willReturn('not-a-token');

		$this->assertNull($this->vault->open('ciphertext', hash('sha256', 'not-a-token')));
	}

	public function testADecryptionFailureSuchAsAChangedSecretFailsClosed(): void {
		$this->crypto->method('decrypt')->willThrowException(new \Exception('Authenticating HMAC failed'));

		$this->assertNull($this->vault->open('ciphertext', str_repeat('a', 64)));
	}

	public function testNothingToOpenIsNotDecrypted(): void {
		$this->crypto->expects($this->never())->method('decrypt');

		$this->assertNull($this->vault->open(null, str_repeat('a', 64)));
		$this->assertNull($this->vault->open('', str_repeat('a', 64)));
	}

	public function testNeitherTheTokenNorTheCiphertextIsEverLogged(): void {
		$source = (string)file_get_contents(dirname(__DIR__, 5) . '/lib/Service/Referral/ReferralTokenVault.php');

		$this->assertStringNotContainsString('logger', strtolower($source));
		$this->assertStringNotContainsString('error_log', $source);
	}
}
