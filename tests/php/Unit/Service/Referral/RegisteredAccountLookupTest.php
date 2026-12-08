<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Tests\Unit\Service\Referral;

use OCA\Libresign\Db\RequesterEmailIdentity;
use OCA\Libresign\Db\RequesterEmailIdentityMapper;
use OCA\Libresign\Service\Identify\Search\AssociatedRequesterEmailSearchAdapter;
use OCA\Libresign\Service\Referral\RecipientEmail;
use OCA\Libresign\Service\Referral\RegisteredAccountLookup;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\MockObject\MockObject;

final class RegisteredAccountLookupTest extends \OCA\Libresign\Tests\Unit\TestCase {
	private IUserManager&MockObject $users;
	private AssociatedRequesterEmailSearchAdapter&MockObject $associated;
	private RequesterEmailIdentityMapper&MockObject $identities;
	private RegisteredAccountLookup $lookup;

	public function setUp(): void {
		parent::setUp();
		$this->users = $this->createMock(IUserManager::class);
		$this->associated = $this->createMock(AssociatedRequesterEmailSearchAdapter::class);
		$this->identities = $this->createMock(RequesterEmailIdentityMapper::class);
		$this->lookup = new RegisteredAccountLookup($this->users, $this->associated, $this->identities);
	}

	private function user(string $uid, string $system = '', string $primary = ''): IUser {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		$user->method('getSystemEMailAddress')->willReturn($system === '' ? null : $system);
		$user->method('getPrimaryEMailAddress')->willReturn($primary === '' ? null : $primary);

		return $user;
	}

	public function testNormalizationTrimsAndLowerCasesLikeTheRequesterIdentities(): void {
		$this->assertSame('bob@example.test', RecipientEmail::normalize("  Bob@Example.TEST \n"));
		$this->assertSame('ñandú@example.test', RecipientEmail::normalize('ÑANDÚ@Example.test'));
	}

	public function testAnAccountWithThatEmailExists(): void {
		$this->users->method('getByEmail')->willReturnCallback(fn (string $e) => $e === 'bob@example.test' ? [$this->user('bob')] : []);

		$this->assertTrue($this->lookup->exists('Bob@Example.test'));
	}

	public function testAMimiUidThatIsTheAddressExists(): void {
		$this->users->method('getByEmail')->willReturn([]);
		$this->users->method('userExists')->willReturnCallback(fn (string $uid) => $uid === 'bob@example.test');

		$this->assertTrue($this->lookup->exists('bob@example.test'));
	}

	public function testTheUidIsAlsoTriedAsTyped(): void {
		$this->users->method('getByEmail')->willReturn([]);
		$this->users->method('userExists')->willReturnCallback(fn (string $uid) => $uid === 'Bob@Example.test');

		$this->assertTrue($this->lookup->exists('Bob@Example.test'));
	}

	public function testAnAssociatedRequesterEmailCountsAsAnExistingAccount(): void {
		$this->users->method('getByEmail')->willReturn([]);
		$this->users->method('userExists')->willReturn(false);
		$this->associated->expects($this->once())->method('findAccountsByEmail')->with('bob@example.test')->willReturn([$this->user('bob')]);

		$this->assertTrue($this->lookup->exists('bob@example.test'));
	}

	public function testADisabledAccountStillCountsBecauseNothingFiltersOnEnabled(): void {
		$disabled = $this->createMock(IUser::class);
		$disabled->expects($this->never())->method('isEnabled');
		$this->users->method('getByEmail')->willReturn([$disabled]);

		$this->assertTrue($this->lookup->exists('bob@example.test'));
	}

	public function testAnUnknownAddressDoesNotExist(): void {
		$this->users->method('getByEmail')->willReturn([]);
		$this->users->method('userExists')->willReturn(false);
		$this->associated->method('findAccountsByEmail')->willReturn([]);

		$this->assertFalse($this->lookup->exists('nobody@example.test'));
		$this->assertFalse($this->lookup->exists('   '));
	}

	public function testAccountDiscoveryPolicyIsNotConsulted(): void {
		$source = (string)file_get_contents(dirname(__DIR__, 5) . '/lib/Service/Referral/RegisteredAccountLookup.php');

		$this->assertStringNotContainsString('AccountDiscoveryPolicy', preg_replace('#/\*.*?\*/#s', '', $source));
	}

	public function testCandidateEmailsCoverEverySourceNormalizedAndDeduplicated(): void {
		$active = new RequesterEmailIdentity();
		$active->setNormalizedEmail('work@example.test');
		$inactive = new RequesterEmailIdentity();
		$inactive->setNormalizedEmail('old@example.test');
		$inactive->setInvalidateAt(new \DateTime('-1 day', new \DateTimeZone('UTC')));
		$this->identities->method('findByUser')->with('Bob@Mimi.test')->willReturn([$active, $inactive]);
		$user = $this->user('Bob@Mimi.test', 'System@Example.test', ' SYSTEM@example.test ');

		$candidates = $this->lookup->candidateEmails($user);

		sort($candidates);
		$this->assertSame(['bob@mimi.test', 'system@example.test', 'work@example.test'], $candidates);
	}

	public function testAUidWithoutAnAtSignIsNotACandidate(): void {
		$this->identities->method('findByUser')->willReturn([]);

		$this->assertSame([], $this->lookup->candidateEmails($this->user('bob')));
	}
}
