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
 * Extends Payment with an immutable commercial purchase snapshot.
 *
 * Existing Payment fields and semantics are deliberately preserved.
 *
 * In particular:
 * - amount remains the final payable amount.
 * - currency remains the source currency.
 * - unitAmount and quantity retain their existing meanings.
 * - productUses remains the purchased entitlement benefit snapshot.
 * - Existing FX and provider snapshot fields are untouched.
 *
 * New fields:
 * - offer_version_id: authoritative reference to the immutable OfferVersion.
 * - offer_code / offer_version: denormalised historical identification.
 * - base_amount: pre-discount order amount.
 * - discount_amount: total order-level discount.
 *
 * Legacy compatibility:
 * - Existing historical rows retain NULL Offer fields.
 * - Existing historical base_amount remains NULL; NULL means the legacy
 *   base amount is represented by the existing Payment.amount.
 * - Existing historical discount_amount reads as zero through its default.
 * - New legacy purchases should explicitly persist base_amount = amount
 *   and discount_amount = 0.
 *
 * No historical backfill is performed.
 * No foreign key is created for offer_version_id.
 */
class Version36000Date20261205173348 extends SimpleMigrationStep {

	#[Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();

		$tableName = 'gopaperless_payments';

		if (!$schema->hasTable($tableName)) {
			return null;
		}

		$table = $schema->getTable($tableName);

		// Authoritative reference to the immutable OfferVersion purchased.
		// Nullable for historical and legacy Product-based payments.
		if (!$table->hasColumn('offer_version_id')) {
			$table->addColumn('offer_version_id', 'integer', [
				'notnull' => false,
			]);
		}

		// Denormalised Offer identity for self-contained payment history.
		// These fields avoid requiring an Offer join to explain a transaction.
		if (!$table->hasColumn('offer_code')) {
			$table->addColumn('offer_code', 'string', [
				'length' => 64,
				'notnull' => false,
			]);
		}

		if (!$table->hasColumn('offer_version')) {
			$table->addColumn('offer_version', 'integer', [
				'notnull' => false,
			]);
		}

		// Pre-discount order amount, in integer minor units.
		//
		// Nullable to preserve historical rows without a backfill.
		// For new payments, the application should always populate this:
		// - Offer purchase: resolved commercial base amount.
		// - Legacy Product purchase: same value as Payment.amount.
		if (!$table->hasColumn('base_amount')) {
			$table->addColumn('base_amount', 'bigint', [
				'notnull' => false,
			]);
		}

		// Total order-level discount, in integer minor units.
		//
		// Existing rows default to zero.
		// Payment.amount continues to represent the final payable amount:
		// final amount = base_amount - discount_amount.
		if (!$table->hasColumn('discount_amount')) {
			$table->addColumn('discount_amount', 'bigint', [
				'notnull' => true,
				'default' => 0,
			]);
		}

		return $schema;
	}
}
