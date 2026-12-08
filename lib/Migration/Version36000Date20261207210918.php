<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;
use Override;
use RuntimeException;

/**
 * Updates Campaign code uniqueness to support reusable canonical Campaigns.
 *
 * Campaign codes identify the type of Campaign independently of individual
 * Campaign records. Custom Campaign codes remain unique permanently, while a
 * retired canonical Campaign must release its code so that a replacement
 * instance can be created with the same canonical identity.
 *
 * The nullable code_unique_key column provides this distinction:
 * - Draft and active Campaigns retain their code as the uniqueness key.
 * - Retired canonical Campaigns release the key by setting it to NULL.
 * - Retired custom Campaigns retain their key and remain unique.
 *
 * The application owns classification and maintenance of this key. This
 * migration only introduces the schema required to enforce that behaviour.
 *
 */
class Version36000Date20261207210918 extends SimpleMigrationStep {

	public function __construct(
		private IDBConnection $db,
	) {
	}

	/**
	 * Ensure the Campaigns table is empty before removing its existing
	 * code uniqueness constraint.
	 *
	 * Without an application-aware backfill, existing records would receive
	 * NULL uniqueness keys and duplicate Campaign codes could be introduced.
	 */
	#[Override]
	public function preSchemaChange(IOutput $output, Closure $schemaClosure, array $options): void {
		$schema = $schemaClosure();
		$tableName = 'gopaperless_campaigns';

		if (!$schema->hasTable($tableName)) {
			return;
		}

		$query = $this->db->getQueryBuilder();
		$query->select($query->createFunction('COUNT(*)'))
			->from($tableName);

		$result = $query->executeQuery();
		try {
			$count = (int)$result->fetchOne();
		} finally {
			$result->closeCursor();
		}

		if ($count > 0) {
			throw new RuntimeException(
				'Cannot migrate Campaign code uniqueness because '
				. 'gopaperless_campaigns contains ' . $count . ' row(s). '
				. 'An application-aware backfill is required before this migration can run.'
			);
		}
	}

	#[Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();
		$tableName = 'gopaperless_campaigns';

		if (!$schema->hasTable($tableName)) {
			return null;
		}

		$table = $schema->getTable($tableName);
		$changed = false;

		// Stores the value used to enforce Campaign code uniqueness.
		if (!$table->hasColumn('code_unique_key')) {
			$table->addColumn('code_unique_key', 'string', [
				'length' => 64,
				'notnull' => false,
			]);
			$changed = true;
		}

		// The original Campaign schema enforces uniqueness directly on code.
		// Replace it with lifecycle-aware uniqueness through code_unique_key.
		if ($table->hasIndex('gp_campaign_code_unique')) {
			$table->dropIndex('gp_campaign_code_unique');
			$changed = true;
		}

		// Preserve efficient lookup by the public Campaign code.
		if (!$table->hasIndex('gp_campaign_code_idx')) {
			$table->addIndex(
				['code'],
				'gp_campaign_code_idx'
			);
			$changed = true;
		}

		// Enforce uniqueness for every non-NULL lifecycle key.
		if (!$table->hasIndex('gp_campaign_code_unique_key')) {
			$table->addUniqueIndex(
				['code_unique_key'],
				'gp_campaign_code_unique_key'
			);
			$changed = true;
		}

		return $changed ? $schema : null;
	}
}
