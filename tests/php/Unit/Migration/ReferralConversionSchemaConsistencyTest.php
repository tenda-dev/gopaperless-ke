<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Tests\Unit\Migration;

use OCA\Libresign\Db\ReferralConversion;

/**
 * The referral conversion entity, its mapper queries and its migration must
 * describe the same table. Reads the sources; it never touches a database or
 * runs the migration.
 */
final class ReferralConversionSchemaConsistencyTest extends \OCA\Libresign\Tests\Unit\TestCase {
	private const MIGRATION = 'lib/Migration/Version36000Date20261206082525.php';
	private const MAPPER = 'lib/Db/ReferralConversionMapper.php';

	private function source(string $relative): string {
		$source = file_get_contents(dirname(__DIR__, 4) . '/' . $relative);
		$this->assertNotFalse($source);

		return $source;
	}

	/** @return list<string> */
	private function migrationColumns(): array {
		$source = $this->source(self::MIGRATION);
		$start = strpos($source, "'gopaperless_referral_conversions'");
		$this->assertNotFalse($start);
		preg_match_all("/addColumn\(\s*'([a-z_]+)'/", substr($source, $start), $matches);

		return $matches[1];
	}

	public function testTheEntityMapsExactlyTheColumnsTheMigrationCreates(): void {
		$entity = new ReferralConversion();
		$columns = array_map(fn (string $property): string => $entity->propertyToColumn($property), array_keys($entity->getFieldTypes()));
		$migration = $this->migrationColumns();
		sort($columns);
		sort($migration);

		$this->assertSame($migration, $columns);
	}

	public function testEveryColumnTheMapperQueriesExists(): void {
		$source = $this->source(self::MAPPER);
		preg_match_all("/'c\.([a-z_]+)'/", $source, $matches);
		$queried = array_unique($matches[1]);
		$columns = array_merge($this->migrationColumns(), ['*']);

		$this->assertNotEmpty($queried);
		$this->assertSame([], array_values(array_diff($queried, $columns)));
	}

	public function testThePendingRecoveryScanIsServedByAStatusThenIdIndex(): void {
		$migration = $this->source(self::MIGRATION);

		$this->assertMatchesRegularExpression(
			"/addIndex\(\s*\['status', 'id'\],\s*'gp_referral_conversion_pending_idx'\s*\)/",
			$migration,
		);
		$mapper = $this->source(self::MAPPER);
		$start = strpos($mapper, 'function findPendingAccountConversionsAfter');
		$this->assertNotFalse($start);
		$query = substr($mapper, $start, 900);
		// Equality on the leading index column, then the id range and id order.
		$this->assertLessThan(strpos($query, "'c.id'"), strpos($query, "'c.status'"));
		$this->assertStringContainsString("gt('c.id'", $query);
		$this->assertStringContainsString("orderBy('c.id', 'ASC')", $query);
	}

	public function testTheMigrationStaysIdempotentForTheNewIndex(): void {
		$this->assertStringContainsString("hasIndex('gp_referral_conversion_pending_idx')", $this->source(self::MIGRATION));
	}
}
