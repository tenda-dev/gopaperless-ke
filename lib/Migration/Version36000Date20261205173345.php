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
 * Creates immutable OfferVersion commercial snapshots.
 *
 * An OfferVersion represents the exact commercial terms published for an
 * Offer. Once published, its terms must never be modified. Any commercial
 * change requires a new version.
 *
 * Quantity semantics:
 *
 * FIXED:
 * - min_quantity and max_quantity must be equal.
 * - quantity_step is ignored by the application.
 * - base_amount and discount_amount contain the publish-time snapshots.
 *
 * FLEXIBLE:
 * - min_quantity and max_quantity define the permitted range.
 * - quantity_step defines the permitted increment.
 * - base_amount and discount_amount remain NULL because they depend on
 *   the quantity selected at quote time.
 *
 * pricing_rule stores the immutable discount definition as JSON.
 * Percentages are represented in integer basis points, never floating point.
 *
 * Product benefits are snapshotted using product_uses_per_unit so later
 * Product changes cannot alter the benefit of an already published version.
 *
 * No foreign key is created for offer_id. The relationship is enforced
 * by the application, following GoPaperless migration conventions.
 */
class Version36000Date20261205173345 extends SimpleMigrationStep {

	#[Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();

		$tableName = 'gopaperless_offer_versions';

		if (!$schema->hasTable($tableName)) {
			$table = $schema->createTable($tableName);

			$table->addColumn('id', 'integer', [
				'autoincrement' => true,
				'notnull' => true,
			]);

			// Logical reference to the stable Offer identity.
			// A version belongs to exactly one Offer.
			$table->addColumn('offer_id', 'integer', [
				'notnull' => true,
			]);

			// Monotonically increasing version number within an Offer.
			$table->addColumn('version', 'integer', [
				'notnull' => true,
			]);

			// FIXED or FLEXIBLE.
			// Validation of supported values belongs to the application.
			$table->addColumn('offer_type', 'string', [
				'length' => 16,
				'notnull' => true,
			]);

			// FIXED: min_quantity === max_quantity.
			// FLEXIBLE: permitted lower and upper quantity bounds.
			$table->addColumn('min_quantity', 'integer', [
				'notnull' => true,
			]);

			$table->addColumn('max_quantity', 'integer', [
				'notnull' => true,
			]);

			// FLEXIBLE quantity increment.
			// Defaults to one; ignored for FIXED versions.
			$table->addColumn('quantity_step', 'integer', [
				'notnull' => true,
				'default' => 1,
			]);

			// List price for one Product unit, in integer minor units.
			// For example, KES 80.00 is stored as 8000.
			$table->addColumn('unit_amount', 'bigint', [
				'notnull' => true,
			]);

			// ISO 4217 source currency for the commercial terms.
			$table->addColumn('currency', 'string', [
				'length' => 3,
				'notnull' => true,
			]);

			// Immutable discount rule definition.
			//
			// Expected JSON shapes:
			// {"type":"none"}
			// {"type":"flat","flatAmount":500}
			// {"type":"percent","percentBps":500}
			// {"type":"tiered","tiers":[...]}
			//
			// Percentages use basis points. JSON structure, ranges,
			// tier ordering, and discount caps are validated by the
			// application before publication.
			$table->addColumn('pricing_rule', 'text', [
				'notnull' => true,
			]);

			// Immutable Product benefit snapshot.
			// Resolved benefit = product_uses_per_unit × purchase quantity.
			$table->addColumn('product_uses_per_unit', 'integer', [
				'notnull' => true,
			]);

			// FIXED only:
			// base_amount = unit_amount × min_quantity.
			// FLEXIBLE versions must leave this NULL.
			$table->addColumn('base_amount', 'bigint', [
				'notnull' => false,
			]);

			// FIXED only:
			// The publish-time discount snapshot.
			// FLEXIBLE versions resolve this from pricing_rule at quote time.
			$table->addColumn('discount_amount', 'bigint', [
				'notnull' => false,
			]);

			// Timestamp at which this immutable version was published.
			// Version rows are created as part of publication, not as drafts.
			$table->addColumn('published_at', 'datetime', [
				'notnull' => true,
			]);

			$table->setPrimaryKey(['id']);
		}

		$table = $schema->getTable($tableName);

		// Prevent duplicate version numbers for the same Offer.
		// This also provides the lookup path for an Offer's version history.
		if (!$table->hasIndex('gp_offer_version_unique')) {
			$table->addUniqueIndex(
				['offer_id', 'version'],
				'gp_offer_version_unique'
			);
		}

		return $schema;
	}
}
