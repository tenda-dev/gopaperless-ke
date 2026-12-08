<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Tests\Unit\Service\Referral\Policy;

use OCA\Libresign\Service\Referral\Policy\ReferralPolicy;
use OCA\Libresign\Service\Referral\Policy\ReferralPolicyService;
use OCP\Exceptions\AppConfigTypeConflictException;
use OCP\IAppConfig;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\LoggerInterface;

/**
 * Backed by an in-memory IAppConfig stand-in; this proves the service logic,
 * not the real Nextcloud app-config storage.
 */
final class ReferralPolicyServiceTest extends \OCA\Libresign\Tests\Unit\TestCase {
	/** @var array<string, int|string> */
	private array $store = [];
	private IAppConfig&MockObject $config;
	private LoggerInterface&MockObject $logger;
	private ReferralPolicyService $service;

	public function setUp(): void {
		parent::setUp();
		$this->store = [];
		$this->config = $this->createMock(IAppConfig::class);
		$this->config->method('hasKey')->willReturnCallback(fn (string $app, string $key): bool => array_key_exists($key, $this->store));
		$this->config->method('getValueInt')->willReturnCallback(function (string $app, string $key, int $default): int {
			if (!array_key_exists($key, $this->store)) {
				return $default;
			}
			if (!is_int($this->store[$key])) {
				throw new AppConfigTypeConflictException('typed as string');
			}

			return $this->store[$key];
		});
		$this->config->method('setValueInt')->willReturnCallback(function (string $app, string $key, int $value): bool {
			$this->store[$key] = $value;

			return true;
		});
		$this->config->method('deleteKey')->willReturnCallback(function (string $app, string $key): void {
			unset($this->store[$key]);
		});
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->service = new ReferralPolicyService($this->config, $this->logger);
	}

	private function all(?int $a = null, ?int $h = null, ?int $r = null, ?int $b = null): array {
		return ['dailyInvitationAttempts' => $a, 'dailyHandoffs' => $h, 'dailyRewardableInvitations' => $r, 'campaignRewardBudget' => $b];
	}

	public function testNothingStoredMeansEverythingIsUnlimited(): void {
		$this->assertSame($this->all(), $this->service->get()->toArray());
	}

	public function testSavedValuesAreReadBackAndZeroIsARealLimit(): void {
		$saved = $this->service->update($this->all(20, 10, 0, 500), 'admin');

		$this->assertSame($this->all(20, 10, 0, 500), $saved->toArray());
		$this->assertSame($this->all(20, 10, 0, 500), $this->service->get()->toArray());
	}

	public function testNullRemovesTheLimitAgain(): void {
		$this->service->update($this->all(20, 10, 5, 500), 'admin');
		$this->service->update($this->all(null, 10, 5, null), 'admin');

		$this->assertSame($this->all(null, 10, 5, null), $this->service->get()->toArray());
		$this->assertArrayNotHasKey(ReferralPolicyService::KEY_ATTEMPTS, $this->store);
	}

	/**
	 * @dataProvider invalidValues
	 */
	public function testInvalidValuesAreRejectedAndNothingIsWritten(mixed $bad): void {
		$this->service->update($this->all(1, 1, 1, 1), 'admin');
		$before = $this->store;

		try {
			$this->service->update(['dailyInvitationAttempts' => 5, 'dailyHandoffs' => $bad, 'dailyRewardableInvitations' => 5, 'campaignRewardBudget' => 5], 'admin');
			$this->fail('Expected rejection');
		} catch (\InvalidArgumentException) {
			$this->assertSame($before, $this->store, 'validation happens before any write');
		}
	}

	public static function invalidValues(): array {
		return [
			'negative' => [-1],
			'too large' => [ReferralPolicyService::MAX_VALUE + 1],
			'float' => [1.5],
			'numeric string' => ['5'],
			'bool' => [true],
			'array' => [[1]],
		];
	}

	public function testAMissingSettingIsRejectedSoAPartialRequestIsNeverADecision(): void {
		$this->expectException(\InvalidArgumentException::class);
		$this->service->update(['dailyInvitationAttempts' => 5], 'admin');
	}

	public function testAnUnknownSettingIsRejected(): void {
		$this->expectException(\InvalidArgumentException::class);
		$this->service->update($this->all() + ['bogus' => 1], 'admin');
	}

	public function testAChangeIsAuditedWithActorSettingPreviousAndNewAndNothingElse(): void {
		$this->service->update($this->all(20, null, null, null), 'admin');
		$calls = [];
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->logger->method('warning')->willReturnCallback(function (string $message, array $context = []) use (&$calls): void {
			$calls[] = [$message, $context];
		});
		$service = new ReferralPolicyService($this->config, $this->logger);

		$service->update($this->all(30, null, 7, null), 'root');

		$this->assertCount(2, $calls, 'only the two settings that changed are logged');
		$this->assertSame(['actor' => 'root', 'setting' => 'dailyInvitationAttempts', 'previous' => 20, 'new' => 30], $calls[0][1]);
		$this->assertSame(['actor' => 'root', 'setting' => 'dailyRewardableInvitations', 'previous' => null, 'new' => 7], $calls[1][1]);
	}

	public function testSavingTheSamePolicyAuditsNothing(): void {
		$this->service->update($this->all(20, null, null, null), 'admin');
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('warning');
		(new ReferralPolicyService($this->config, $logger))->update($this->all(20, null, null, null), 'admin');
	}

	public function testACorruptedStoredValueFailsClosedAsZero(): void {
		$this->store[ReferralPolicyService::KEY_HANDOFFS] = 'lots';

		$this->assertSame(0, $this->service->get()->dailyHandoffs);
	}

	public function testSavingOverACorruptedValueRepairsIt(): void {
		$this->store[ReferralPolicyService::KEY_HANDOFFS] = 'lots';
		$this->service->update($this->all(null, 9, null, null), 'admin');

		$this->assertSame(9, $this->service->get()->dailyHandoffs);
	}

	public function testACampaignOverrideWinsAndAnUnsetOneInheritsTheGlobalValue(): void {
		$this->service->update($this->all(20, 10, 5, 500), 'admin');

		$effective = $this->service->effective(new ReferralPolicy(dailyHandoffs: 3, campaignRewardBudget: 50));

		$this->assertSame(20, $effective->dailyInvitationAttempts);
		$this->assertSame(3, $effective->dailyHandoffs);
		$this->assertSame(5, $effective->dailyRewardableInvitations);
		$this->assertSame(50, $effective->campaignRewardBudget);
		$this->assertSame($this->service->get()->toArray(), $this->service->effective(null)->toArray());
	}
}
