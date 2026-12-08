<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Tests\Unit\Db;

use OCA\Libresign\Db\OfferVersion;
use OCA\Libresign\Db\OfferVersionMapper;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\DataProvider;

final class OfferVersionMapperImmutabilityTest extends \OCA\Libresign\Tests\Unit\TestCase {

	#[DataProvider('closedWritePaths')]
	public function testWritePathIsClosedBeforeTouchingTheDatabase(string $method): void {
		$db = $this->createMock(IDBConnection::class);
		$db->expects($this->never())->method('getQueryBuilder');
		$mapper = new OfferVersionMapper($db);

		$this->expectException(\LogicException::class);
		$mapper->$method(new OfferVersion());
	}

	public static function closedWritePaths(): array {
		return [['update'], ['insertOrUpdate'], ['delete']];
	}
}
