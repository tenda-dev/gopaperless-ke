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
 * Creates the stable Offer identity table.
 *
 * An Offer represents the commercial proposition associated with a Product.
 * It owns the mutable lifecycle and points to its currently published
 * immutable OfferVersion.
 *
 * Commercial terms must never be stored on this table. Publishing changes
 * creates a new OfferVersion and updates current_version_id.
 *
 * No foreign key is created for current_version_id. Relationships between
 * Offers and OfferVersions are enforced by the application, following the
 * existing GoPaperless migration convention.
 */
class Version36000Date20261205173341 extends SimpleMigrationStep {

	#[Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();

		$tableName = 'gopaperless_offers';

		if (!$schema->hasTable($tableName)) {
			$table = $schema->createTable($tableName);

			// Stable internal identity.
			$table->addColumn('id', 'integer', [
				'autoincrement' => true,
				'notnull' => true,
			]);

			// Public, stable identifier. This does not change between versions.
			$table->addColumn('code', 'string', [
				'length' => 64,
				'notnull' => true,
			]);

			// Offer classification, e.g. CREDIT_PACK or PROMOTIONAL.
			// The application owns validation of supported values.
			$table->addColumn('type', 'string', [
				'length' => 32,
				'notnull' => true,
			]);

			// Logical reference to the Product this Offer sells.
			// No database foreign key is created.
			$table->addColumn('product_code', 'string', [
				'length' => 64,
				'notnull' => true,
			]);

			// Lifecycle: draft, active, retired.
			// Draft Offers may exist without a published version.
			$table->addColumn('status', 'string', [
				'length' => 16,
				'notnull' => true,
				'default' => 'draft',
			]);

			// Points to the currently published OfferVersion.
			// Nullable while the Offer is a draft or has no published version.
			// Updated atomically when a new version is published.
			$table->addColumn('current_version_id', 'integer', [
				'notnull' => false,
			]);

			// Optional Offer availability window.
			// These are lifecycle/availability fields, not pricing terms.
			$table->addColumn('starts_at', 'datetime', [
				'notnull' => false,
			]);

			$table->addColumn('ends_at', 'datetime', [
				'notnull' => false,
			]);

			$table->addColumn('created_at', 'datetime', [
				'notnull' => true,
			]);

			$table->addColumn('updated_at', 'datetime', [
				'notnull' => true,
			]);

			$table->setPrimaryKey(['id']);
		}

		$table = $schema->getTable($tableName);

		// Offer codes must identify exactly one stable Offer.
		if (!$table->hasIndex('gp_offer_code_unique')) {
			$table->addUniqueIndex(['code'], 'gp_offer_code_unique');
		}

		// Supports filtering Offers by lifecycle.
		if (!$table->hasIndex('gp_offer_status_idx')) {
			$table->addIndex(['status'], 'gp_offer_status_idx');
		}

		// Supports resolving Offers associated with a Product.
		if (!$table->hasIndex('gp_offer_product_code_idx')) {
			$table->addIndex(['product_code'], 'gp_offer_product_code_idx');
		}

		return $schema;
	}
}
