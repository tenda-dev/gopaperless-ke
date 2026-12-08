<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;
use Override;

/**
 * Creates the GoPaperless Campaigns table.
 *
 * A Campaign groups together a set of commercial activities that can be
 * managed and activated as one unit.
 *
 * A Campaign can promote multiple Offers and can optionally define referral
 * behaviour. Keeping the Campaign separate from Offers allows the same Offer
 * to participate in multiple campaigns without duplicating its commercial
 * configuration.
 *
 * Campaigns have a simple lifecycle:
 * - DRAFT: being configured and prepared.
 * - ACTIVE: available for its configured activities.
 * - RETIRED: no longer accepting new activity.
 *
 * The Campaign is the central record that connects these activities.
 */
class Version36000Date20261206082305 extends SimpleMigrationStep {

	#[Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();

		$tableName = 'gopaperless_campaigns';

		if (!$schema->hasTable($tableName)) {
			$table = $schema->createTable($tableName);

			// Surrogate primary key.
			$table->addColumn('id', 'integer', [
				'autoincrement' => true,
				'notnull' => true,
			]);

			// Stable public handle. The application generates this value.
			$table->addColumn('uuid', 'string', [
				'length' => 36,
				'notnull' => true,
			]);

			// Stable administrator-facing Campaign identity.
			$table->addColumn('code', 'string', [
				'length' => 64,
				'notnull' => true,
			]);

			// Human-readable Campaign name.
			$table->addColumn('name', 'string', [
				'length' => 255,
				'notnull' => true,
			]);

			// draft, active, paused, or retired. Supported values are validated by the application.
			$table->addColumn('status', 'string', [
				'length' => 16,
				'notnull' => true,
				'default' => 'draft',
			]);

			// Optional beginning of the Campaign active window.
			$table->addColumn('starts_at', 'datetime', [
				'notnull' => false,
			]);

			// Optional end of the Campaign active window.
			$table->addColumn('ends_at', 'datetime', [
				'notnull' => false,
			]);

			// Canonical Nextcloud user ID of the creating administrator.
			$table->addColumn('created_by', 'string', [
				'length' => 64,
				'notnull' => true,
			]);

			// Creation timestamp.
			$table->addColumn('created_at', 'datetime', [
				'notnull' => true,
			]);

			// Last update timestamp.
			$table->addColumn('updated_at', 'datetime', [
				'notnull' => true,
			]);

			$table->setPrimaryKey(['id']);
		}

		$table = $schema->getTable($tableName);

		// A UUID must identify exactly one Campaign.
		if (!$table->hasIndex('gp_campaign_uuid_unique')) {
			$table->addUniqueIndex(
				['uuid'],
				'gp_campaign_uuid_unique'
			);
		}
		// Campaign codes are stable and unique within GoPaperless.
		if (!$table->hasIndex('gp_campaign_code_unique')) {
			$table->addUniqueIndex(
				['code'],
				'gp_campaign_code_unique'
			);
		}
		// Supports filtering Campaigns by lifecycle status.
		if (!$table->hasIndex('gp_campaign_status_idx')) {
			$table->addIndex(
				['status'],
				'gp_campaign_status_idx'
			);
		}

		return $schema;
	}
}
