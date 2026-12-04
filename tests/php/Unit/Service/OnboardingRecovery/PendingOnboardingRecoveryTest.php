<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Tests\Unit\Service\OnboardingRecovery;

use OCA\Libresign\Helper\OnboardingRecoveryCookie;
use OCA\Libresign\Service\Encryption\OnboardingContextEncryptionService;
use OCA\Libresign\Service\OnboardingRecovery\PendingOnboardingRecovery;
use OCP\IAppConfig;
use OCP\IConfig;
use OCP\IRequest;
use OCP\IUser;
use PHPUnit\Framework\TestCase;

/**
 * Identity binding of the onboarding recovery flow: a signed-in user may only
 * resume a signing request whose sealed cookie carries THEIR email, compared
 * with hash_equals after normalization; every other state must clear the
 * cookie rather than resume.
 */
final class PendingOnboardingRecoveryTest extends TestCase {
	private const SECRET = 'instance-secret-A';
	private const UUID = '0b5c2b2e-8a4f-4c9e-9d55-2f1a7c3e9b10';
	private const EMAIL = 'signer@example.com';

	private function cookie(): OnboardingRecoveryCookie {
		$config = $this->createMock(IConfig::class);
		$config->method('getSystemValueString')->willReturn(self::SECRET);
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('');

		return new OnboardingRecoveryCookie(new OnboardingContextEncryptionService($config, $appConfig));
	}

	private function user(string $email): IUser {
		$user = $this->createMock(IUser::class);
		$user->method('getEMailAddress')->willReturn($email);

		return $user;
	}

	private function service(?string $cookieValue): PendingOnboardingRecovery {
		$request = $this->createMock(IRequest::class);
		$request->method('getCookie')->with(OnboardingRecoveryCookie::NAME)->willReturn($cookieValue);

		return new PendingOnboardingRecovery($request, $this->cookie());
	}

	private function sealedCookie(string $email = self::EMAIL, string $uuid = self::UUID): string {
		$value = $this->cookie()->issue($uuid, $email);
		self::assertNotNull($value);
		return $value;
	}

	public function testNoCookieMeansNoRecovery(): void {
		self::assertSame(
			['pending' => false, 'uuid' => null, 'clear' => false],
			$this->service(null)->evaluate($this->user(self::EMAIL)),
		);
		self::assertSame(
			['pending' => false, 'uuid' => null, 'clear' => false],
			$this->service('')->evaluate($this->user(self::EMAIL)),
		);
	}

	public function testMatchingEmailResumesTheSigningRequest(): void {
		$cookie = $this->sealedCookie();
		$result = $this->service($cookie)->evaluate($this->user(self::EMAIL));

		self::assertSame(['pending' => true, 'uuid' => self::UUID, 'clear' => false], $result);
	}

	public function testEmailComparisonIsCaseAndWhitespaceInsensitive(): void {
		$cookie = $this->sealedCookie('  Signer@Example.COM ');
		$result = $this->service($cookie)->evaluate($this->user(' signer@example.com'));

		self::assertSame(['pending' => true, 'uuid' => self::UUID, 'clear' => false], $result);
	}

	public function testPlusAddressingDoesNotMatch(): void {
		$cookie = $this->sealedCookie('signer@example.com');
		$result = $this->service($cookie)->evaluate($this->user('signer+tag@example.com'));

		self::assertSame(['pending' => false, 'uuid' => null, 'clear' => true], $result);
	}

	public function testDifferentIdentityClearsInsteadOfResuming(): void {
		$cookie = $this->sealedCookie('intended@example.com');
		$result = $this->service($cookie)->evaluate($this->user('attacker@example.com'));

		self::assertSame(['pending' => false, 'uuid' => null, 'clear' => true], $result);
	}

	public function testAnonymousSessionClears(): void {
		$cookie = $this->sealedCookie();
		self::assertSame(
			['pending' => false, 'uuid' => null, 'clear' => true],
			$this->service($cookie)->evaluate(null),
		);
	}

	public function testForgedCookieClears(): void {
		$result = $this->service('v1:forged-not-real')->evaluate($this->user(self::EMAIL));
		self::assertSame(['pending' => false, 'uuid' => null, 'clear' => true], $result);
	}

	public function testUserWithNoEmailNeverResumes(): void {
		$cookie = $this->sealedCookie();
		$result = $this->service($cookie)->evaluate($this->user(''));
		self::assertSame(['pending' => false, 'uuid' => null, 'clear' => true], $result);
	}
}
