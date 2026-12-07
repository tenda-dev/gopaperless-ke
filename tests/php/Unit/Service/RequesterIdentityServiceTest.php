<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Tests\Unit\Service;

use OCA\Libresign\Db\RequesterEmailIdentity;
use OCA\Libresign\Db\RequesterEmailIdentityMapper;
use OCA\Libresign\Service\RequesterIdentityService;
use OCA\Libresign\Service\SecurySignService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IConfig;
use OCP\IDBConnection;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/DoctrineDbalStub.php';

final class RequesterIdentityServiceTest extends TestCase {
	private const UID = 'neo';

	private const NOW = 1_800_000_000;

	private RequesterEmailIdentityMapper&MockObject $mapper;
	private SecurySignService&MockObject $securySign;
	private IDBConnection&MockObject $db;
	private IConfig&MockObject $config;
	private ITimeFactory&MockObject $time;

	protected function setUp(): void {
		$this->mapper = $this->createMock(RequesterEmailIdentityMapper::class);
		$this->securySign = $this->createMock(SecurySignService::class);
		$this->db = $this->createMock(IDBConnection::class);
		$this->config = $this->createMock(IConfig::class);
		$this->time = $this->createMock(ITimeFactory::class);
		$this->time->method('getTime')->willReturn(self::NOW);
	}

	private function service(): RequesterIdentityService {
		return new RequesterIdentityService($this->mapper, $this->securySign, $this->db, $this->config, $this->time);
	}

	/** Wire the user values workAddress() reads: the chosen profile and its verification time. */
	private function profile(?string $email, ?int $verifiedAt): void {
		$this->config->method('getUserValue')->willReturnCallback(
			static fn (string $uid, string $app, string $key, string $default = ''): string => match ($key) {
				RequesterIdentityService::ACTIVE_PROFILE => $email ?? $default,
				RequesterIdentityService::ACTIVE_PROFILE_VERIFIED_AT => $verifiedAt === null ? $default : (string)$verifiedAt,
				default => $default,
			},
		);
	}

	private function existing(string $email, string $type, bool $invalidated = false): RequesterEmailIdentity {
		$identity = new RequesterEmailIdentity();
		$identity->setId(random_int(1, 1000));
		$identity->setUserId(self::UID);
		$identity->setEmail($email);
		$identity->setNormalizedEmail(strtolower($email));
		$identity->setIdentityType($type);
		$identity->setSource('Securysign');
		if ($invalidated) {
			$identity->setInvalidateAt(new \DateTime('2026-01-01 00:00:00', new \DateTimeZone('UTC')));
		}
		return $identity;
	}

	/**
	 * Run synchronizeForUser with the given userinfo claims and stored rows,
	 * returning [inserted, updated] entity lists captured from the mapper.
	 *
	 * @param list<RequesterEmailIdentity> $stored
	 * @return array{0: list<RequesterEmailIdentity>, 1: list<RequesterEmailIdentity>}
	 */
	private function sync(array $userInfo, array $stored): array {
		$this->securySign->method('userInfo')->willReturn($userInfo);
		$this->mapper->method('findByUser')->with(self::UID)->willReturn($stored);
		$inserted = [];
		$updated = [];
		$this->mapper->method('insert')->willReturnCallback(static function (RequesterEmailIdentity $identity) use (&$inserted): RequesterEmailIdentity {
			$inserted[] = $identity;
			return $identity;
		});
		$this->mapper->method('update')->willReturnCallback(static function (RequesterEmailIdentity $identity) use (&$updated): RequesterEmailIdentity {
			$updated[] = $identity;
			return $identity;
		});
		$this->mapper->expects($this->never())->method('delete');
		$this->db->expects($this->once())->method('beginTransaction');
		$this->db->expects($this->once())->method('commit');
		$this->db->expects($this->never())->method('rollBack');

		$this->service()->synchronizeForUser(self::UID);

		return [$inserted, $updated];
	}

	public function testNewIdentitiesFromTheClaimsAreInserted(): void {
		[$inserted, $updated] = $this->sync(
			['email' => 'Neo@Example.com', 'signa_emails' => ['work@example.com']],
			[],
		);

		$this->assertSame([], $updated);
		$this->assertCount(2, $inserted);
		[$primary, $associated] = $inserted;

		$this->assertSame('Neo@Example.com', $primary->getEmail());
		$this->assertSame('neo@example.com', $primary->getNormalizedEmail());
		$this->assertSame('PRIMARY', $primary->getIdentityType());
		$this->assertSame('Securysign', $primary->getSource());
		$this->assertSame(self::UID, $primary->getUserId());
		$this->assertNotNull($primary->getLastVerifiedAt());
		$this->assertNull($primary->getInvalidateAt());

		$this->assertSame('work@example.com', $associated->getEmail());
		$this->assertSame('ASSOCIATED', $associated->getIdentityType());
	}

	public function testThePrimaryAddressFallsBackToPreferredUsername(): void {
		[$inserted] = $this->sync(['preferred_username' => 'neo@example.com'], []);

		$this->assertCount(1, $inserted);
		$this->assertSame('neo@example.com', $inserted[0]->getNormalizedEmail());
		$this->assertSame('PRIMARY', $inserted[0]->getIdentityType());
	}

	public function testIdentitiesMissingFromAnAuthoritativeSnapshotAreInvalidatedNotDeleted(): void {
		$stale = $this->existing('old@example.com', 'ASSOCIATED');

		[$inserted, $updated] = $this->sync(
			['email' => 'neo@example.com', 'signa_emails' => []],
			[$this->existing('neo@example.com', 'PRIMARY'), $stale],
		);

		$this->assertSame([], $inserted);
		$this->assertContains($stale, $updated, 'the stale identity is updated, not deleted');
		$this->assertNotNull($stale->getInvalidateAt());
		$this->assertFalse($stale->isActive());
	}

	public function testIdentitiesStillInTheSnapshotAreRefreshedNotInvalidated(): void {
		$primary = $this->existing('neo@example.com', 'PRIMARY');
		$work = $this->existing('work@example.com', 'ASSOCIATED');

		[$inserted, $updated] = $this->sync(
			['email' => 'neo@example.com', 'signa_emails' => ['work@example.com']],
			[$primary, $work],
		);

		$this->assertSame([], $inserted);
		$this->assertContains($primary, $updated);
		$this->assertContains($work, $updated);
		$this->assertNull($primary->getInvalidateAt());
		$this->assertNull($work->getInvalidateAt());
		$this->assertNotNull($work->getLastVerifiedAt());
	}

	public function testWithoutTheAssociatedClaimExistingAssociatedIdentitiesAreLeftUntouched(): void {
		$primary = $this->existing('neo@example.com', 'PRIMARY');
		$work = $this->existing('work@example.com', 'ASSOCIATED');

		// No signa_emails claim: not an authoritative empty snapshot.
		[, $updated] = $this->sync(['email' => 'neo@example.com'], [$primary, $work]);

		$this->assertContains($primary, $updated);
		$this->assertNotContains($work, $updated);
		$this->assertNull($work->getInvalidateAt());
	}

	public function testAlreadyInvalidatedIdentitiesAreNotTouchedAgain(): void {
		$stale = $this->existing('old@example.com', 'ASSOCIATED', true);
		$invalidatedAt = $stale->getInvalidateAt();

		[, $updated] = $this->sync(
			['email' => 'neo@example.com', 'signa_emails' => []],
			[$this->existing('neo@example.com', 'PRIMARY'), $stale],
		);

		$this->assertNotContains($stale, $updated);
		$this->assertSame($invalidatedAt, $stale->getInvalidateAt());
	}

	public function testInvalidEmailClaimsAreSkipped(): void {
		[$inserted] = $this->sync(
			['email' => 'neo@example.com', 'signa_emails' => [42, null, '', '   ', 'neo@example.com', 'work@example.com']],
			[],
		);

		$this->assertCount(2, $inserted);
		$this->assertSame(['neo@example.com', 'work@example.com'], array_map(
			static fn (RequesterEmailIdentity $identity): string => $identity->getNormalizedEmail(),
			$inserted,
		));
	}

	public function testNoPrimaryEmailClaimAtAllRollsBackAndThrows(): void {
		$this->securySign->method('userInfo')->willReturn(['signa_emails' => ['work@example.com']]);
		$this->mapper->expects($this->never())->method('insert');
		$this->mapper->expects($this->never())->method('update');
		$this->db->expects($this->never())->method('beginTransaction');

		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage('primary email');

		$this->service()->synchronizeForUser(self::UID);
	}

	public function testAnEmptyUserIdDoesNothing(): void {
		$this->securySign->expects($this->never())->method('userInfo');
		$this->mapper->expects($this->never())->method('findByUser');

		$this->service()->synchronizeForUser('');
	}

	public function testOwnsActiveIdentityIsTrueForAnActiveIdentityWhateverTheCase(): void {
		$this->mapper->method('findByUser')->with(self::UID)
			->willReturn([$this->existing('Work@Example.com', 'ASSOCIATED')]);

		$this->assertTrue($this->service()->ownsActiveIdentity(self::UID, 'work@example.com'));
		$this->assertTrue($this->service()->ownsActiveIdentity(self::UID, 'WORK@EXAMPLE.COM'));
		$this->assertTrue($this->service()->ownsActiveIdentity(self::UID, '  work@Example.com '));
	}

	public function testOwnsActiveIdentityIsFalseForUnknownInvalidatedOrEmptyEmails(): void {
		$this->mapper->method('findByUser')->with(self::UID)
			->willReturn([$this->existing('old@example.com', 'ASSOCIATED', true)]);

		$service = $this->service();
		$this->assertFalse($service->ownsActiveIdentity(self::UID, 'old@example.com'), 'invalidated identities are not owned');
		$this->assertFalse($service->ownsActiveIdentity(self::UID, 'stranger@example.com'));
		$this->assertFalse($service->ownsActiveIdentity(self::UID, ''));
		$this->assertFalse($service->ownsActiveIdentity(self::UID, '   '));
	}

	/** The documents filter files a personal address's old documents (no requested_as) under it. */
	public function testOnlyAnActiveWorkAddressIsAWorkAddress(): void {
		$this->mapper->method('findByUser')->with(self::UID)->willReturn([
			$this->existing('me@example.com', 'PRIMARY'),
			$this->existing('work@example.com', 'ASSOCIATED'),
			$this->existing('old@example.com', 'ASSOCIATED', true),
		]);

		$this->assertTrue($this->service()->isWorkAddress(self::UID, 'Work@Example.com'));
		$this->assertFalse($this->service()->isWorkAddress(self::UID, 'me@example.com'));
		$this->assertFalse($this->service()->isWorkAddress(self::UID, 'old@example.com'));
		$this->assertFalse($this->service()->isWorkAddress(self::UID, 'stranger@example.com'));
	}

	public function testGetForUserOmitsInvalidatedIdentitiesUnlessAsked(): void {
		$active = $this->existing('neo@example.com', 'PRIMARY');
		$stale = $this->existing('old@example.com', 'ASSOCIATED', true);
		$this->mapper->method('findByUser')->with(self::UID)->willReturn([$active, $stale]);

		$this->assertSame([$active], $this->service()->getForUser(self::UID));
		$this->assertSame([$active, $stale], $this->service()->getForUser(self::UID, true));
	}

	public function testWorkAddressIsReturnedWhileTheVerificationIsFresh(): void {
		$this->profile('work@example.com', self::NOW - 3600);
		$this->mapper->method('findByUser')->willReturn([$this->existing('work@example.com', 'ASSOCIATED')]);

		self::assertSame('work@example.com', $this->service()->workAddress(self::UID));
	}

	public function testWorkModeLapsesWhenTheVerificationIsOlderThanTheWindow(): void {
		$stale = self::NOW - RequesterIdentityService::PROFILE_REVERIFY_SECONDS - 1;
		$this->profile('work@example.com', $stale);
		// The identity itself is still active; only the verification aged out.
		$this->mapper->method('findByUser')->willReturn([$this->existing('work@example.com', 'ASSOCIATED')]);

		self::assertNull($this->service()->workAddress(self::UID));
	}

	public function testWorkModeIsOffWithoutAVerificationTimestamp(): void {
		$this->profile('work@example.com', null);
		$this->mapper->method('findByUser')->willReturn([$this->existing('work@example.com', 'ASSOCIATED')]);

		self::assertNull($this->service()->workAddress(self::UID));
	}

	public function testWorkModeIsOffWithoutAChosenProfile(): void {
		$this->profile(null, self::NOW - 60);

		self::assertNull($this->service()->workAddress(self::UID));
	}

	public function testWorkAddressIsOffWhenTheProfileIsNoLongerAnActiveWorkIdentity(): void {
		$this->profile('work@example.com', self::NOW - 60);
		$this->mapper->method('findByUser')->willReturn([]);

		self::assertNull($this->service()->workAddress(self::UID));
	}
}
