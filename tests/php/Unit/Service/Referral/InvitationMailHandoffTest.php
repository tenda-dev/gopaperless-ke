<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Tests\Unit\Service\Referral;

use OCA\Libresign\Db\ReferralInvitation;
use OCA\Libresign\Db\ReferralInvitationMapper;
use OCA\Libresign\Enum\Referral\InvitationStatus;
use OCA\Libresign\Service\Referral\InvitationMailHandoffService;
use OCA\Libresign\Service\Referral\ReferralConversionKey;
use OCP\DB\Exception;
use PHPUnit\Framework\MockObject\MockObject;

/**
 * The handoff persistence rule and the mailer seam.
 *
 * The compare-and-set is a single conditional UPDATE decided by the database.
 * Here the mapper is replaced by an in-memory stand-in that applies the same
 * predicate (handoff NULL and status active). That proves the service honours
 * the mapper's contract; it does not prove the SQL is atomic on a real engine.
 */
final class InvitationMailHandoffTest extends \OCA\Libresign\Tests\Unit\TestCase {
	/** @var array<int, ReferralInvitation> */
	private array $rows = [];
	private ReferralInvitationMapper&MockObject $mapper;
	private InvitationMailHandoffService $service;

	public function setUp(): void {
		parent::setUp();
		$this->rows = [3 => $this->invitation(3), 4 => $this->invitation(4, InvitationStatus::REVOKED), 5 => $this->invitation(5, InvitationStatus::EXPIRED)];
		$this->mapper = $this->createMock(ReferralInvitationMapper::class);
		$this->mapper->method('recordMailHandoff')->willReturnCallback(function (int $id, \DateTimeInterface $at): bool {
			$row = $this->rows[$id] ?? null;
			if ($row === null || $row->getMailHandoffAt() !== null || $row->getStatusEnum() !== InvitationStatus::ACTIVE) {
				return false;
			}
			$row->setMailHandoffAt(\DateTime::createFromInterface($at));

			return true;
		});
		$this->service = new InvitationMailHandoffService($this->mapper);
	}

	private function invitation(int $id, InvitationStatus $status = InvitationStatus::ACTIVE): ReferralInvitation {
		$invitation = new ReferralInvitation();
		$invitation->setId($id);
		$invitation->setCampaignId(5);
		$invitation->setInviterUserId('alice');
		$invitation->setStatusEnum($status);

		return $invitation;
	}

	public function testTheFirstHandoffIsRecorded(): void {
		$this->assertNull($this->rows[3]->getMailHandoffAt());

		$this->assertTrue($this->service->recordHandoff(3));

		$this->assertNotNull($this->rows[3]->getMailHandoffAt());
	}

	public function testADuplicateHandoffIsAHarmlessNoOpThatKeepsTheFirstTimestamp(): void {
		$this->service->recordHandoff(3);
		$first = $this->rows[3]->getMailHandoffAt()?->format('U.u');

		$this->assertFalse($this->service->recordHandoff(3));
		$this->assertFalse($this->service->recordHandoff(3));

		$this->assertSame($first, $this->rows[3]->getMailHandoffAt()?->format('U.u'));
	}

	/**
	 * @dataProvider ineligible
	 */
	public function testOnlyActiveInvitationsCanRecordAHandoff(int $id): void {
		$this->assertFalse($this->service->recordHandoff($id));
		if (isset($this->rows[$id])) {
			$this->assertNull($this->rows[$id]->getMailHandoffAt());
		}
	}

	public static function ineligible(): array {
		return ['revoked' => [4], 'expired' => [5], 'missing' => [999]];
	}

	public function testItStampsAUtcTimeAndSendsNothingElse(): void {
		$mapper = $this->createMock(ReferralInvitationMapper::class);
		$mapper->expects($this->once())->method('recordMailHandoff')->willReturnCallback(function (int $id, \DateTimeInterface $at): bool {
			$this->assertSame(3, $id);
			$this->assertSame('+00:00', $at->format('P'));

			return true;
		});

		$this->assertTrue((new InvitationMailHandoffService($mapper))->recordHandoff(3));
	}

	public function testADatabaseFailureReachesTheCallerSoItCanRetry(): void {
		$mapper = $this->createMock(ReferralInvitationMapper::class);
		$mapper->method('recordMailHandoff')->willThrowException(new Exception('down'));

		$this->expectException(Exception::class);
		(new InvitationMailHandoffService($mapper))->recordHandoff(3);
	}

	public function testOnlyTheSendSequenceRecordsAHandoff(): void {
		$root = dirname(__DIR__, 5);
		$callers = [];
		$files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/lib', \FilesystemIterator::SKIP_DOTS));
		foreach ($files as $file) {
			if (!str_ends_with($file->getPathname(), '.php')) {
				continue;
			}
			if (str_ends_with($file->getPathname(), 'Referral/InvitationMailHandoffService.php')) {
				continue; // the service itself delegates to the mapper
			}
			$source = (string)file_get_contents($file->getPathname());
			if (preg_match('/->(recordHandoff|recordMailHandoff)\(/', $source) === 1) {
				$callers[] = substr($file->getPathname(), strlen($root) + 1);
			}
		}
		$this->assertSame(['lib/Service/Referral/InvitationEmailService.php'], $callers, 'only the send-then-record sequence may record a handoff');
	}

	public function testHandoffConversionKeysAreDeterministicAndPerInvitation(): void {
		$this->assertSame(ReferralConversionKey::forHandoff(3), ReferralConversionKey::forHandoff(3));
		$this->assertNotSame(ReferralConversionKey::forHandoff(3), ReferralConversionKey::forHandoff(4));
		$this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', ReferralConversionKey::forHandoff(3));
		// The mode is part of the hash, so it cannot collide with another mode at the same id.
		$this->assertNotSame(ReferralConversionKey::forHandoff(3), ReferralConversionKey::forUser(3, '3'));
		$this->assertNotSame(ReferralConversionKey::forHandoff(3), ReferralConversionKey::forClick(3, '3'));
	}

	public function testDuplicateHandoffProcessingYieldsOneConversionIdentity(): void {
		// Two processings of the same invitation derive the same key, and the
		// conversions table has a unique index on conversion_key, so a second
		// insert is refused. The reward ledger is keyed on the conversion.
		$first = ReferralConversionKey::forHandoff(3);
		$second = ReferralConversionKey::forHandoff(3);
		$this->assertSame($first, $second);

		$migration = (string)file_get_contents(dirname(__DIR__, 5) . '/lib/Migration/Version36000Date20261206082525.php');
		$this->assertMatchesRegularExpression("/addUniqueIndex\(\s*\['conversion_key'\]/", $migration);
	}
}
