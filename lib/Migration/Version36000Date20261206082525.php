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
 * Creates the Referral Conversions table.
 *
 * A conversion records that a referral has satisfied the qualifying action
 * configured for its Campaign.
 *
 * Depending on the selected action, a conversion can be associated with an
 * anonymous referral interaction or with an invited GoPaperless user.
 *
 * This distinction allows Campaigns to reward actions such as a confirmed
 * link click without requiring the visitor to create an account.
 *
 * Each conversion has a stable identity so the same qualifying action cannot
 * create duplicate conversions. The reward system uses this identity to
 * ensure that a beneficiary is rewarded only once for that conversion.
 *
 * IMPORTANT:
 * - Anonymous conversions do not require an invited user ID.
 * - Authenticated conversions can be associated with the invited user's
 *   canonical GoPaperless account.
 * - Only qualified conversions are eligible for reward issuance.
 * - Already-qualified conversions can still be reconciled after a Campaign
 *   is retired.
 */
class Version36000Date20261206082525 extends SimpleMigrationStep {

	#[Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();

		$tableName = 'gopaperless_referral_conversions';

		if (!$schema->hasTable($tableName)) {
			$table = $schema->createTable($tableName);

			// Surrogate primary key and logical identity used by the reward ledger.
			$table->addColumn('id', 'integer', [
				'autoincrement' => true,
				'notnull' => true,
			]);

			// Logical reference to the Campaign.
			$table->addColumn('campaign_id', 'integer', [
				'notnull' => true,
			]);

			// Logical reference to the invitation that originated the conversion.
			$table->addColumn('invitation_id', 'integer', [
				'notnull' => true,
			]);

			// Stable anonymous interaction identity for click-based conversions; NULL for purely authenticated qualification.
			$table->addColumn('interaction_id', 'string', [
				'length' => 36,
				'notnull' => false,
			]);

			// Canonical Nextcloud user ID once the invited visitor is identified; NULL for anonymous click qualification.
			$table->addColumn('invited_user_id', 'string', [
				'length' => 64,
				'notnull' => false,
			]);

			// The Campaign-selected action that qualified this conversion.
			$table->addColumn('qualifying_action', 'string', [
				'length' => 32,
				'notnull' => true,
			]);

			// Application-generated SHA-256 identity digest for portable cross-mode conversion deduplication.
			$table->addColumn('conversion_key', 'string', [
				'length' => 64,
				'notnull' => true,
			]);

			// pending, qualified, rewarded, failed, or expired; lifecycle transitions are application-owned.
			$table->addColumn('status', 'string', [
				'length' => 16,
				'notnull' => true,
				'default' => 'pending',
			]);

			// When qualification was accepted; NULL until the conversion qualifies.
			$table->addColumn('qualified_at', 'datetime', [
				'notnull' => false,
			]);

			// Conversion record creation timestamp.
			$table->addColumn('created_at', 'datetime', [
				'notnull' => true,
			]);

			$table->setPrimaryKey(['id']);
		}

		$table = $schema->getTable($tableName);

		// One conversion per deterministic identity, for both anonymous and authenticated qualification.
		if (!$table->hasIndex('gp_referral_conversion_key_unique')) {
			$table->addUniqueIndex(
				['conversion_key'],
				'gp_referral_conversion_key_unique'
			);
		}
		// Supports bounded campaign-scoped qualification and reward reconciliation scans.
		if (!$table->hasIndex('gp_referral_conversion_reconcile_idx')) {
			$table->addIndex(
				['campaign_id', 'status', 'qualified_at'],
				'gp_referral_conversion_reconcile_idx'
			);
		}
		// Supports the bounded, id-ordered keyset scan that recovers long-pending
		// account conversions: status equality first, then the id range.
		if (!$table->hasIndex('gp_referral_conversion_pending_idx')) {
			$table->addIndex(
				['status', 'id'],
				'gp_referral_conversion_pending_idx'
			);
		}
		// Supports per-invitation conversion counting and invitation-to-conversions lookups.
		if (!$table->hasIndex('gp_referral_conversion_invitation_idx')) {
			$table->addIndex(
				['invitation_id'],
				'gp_referral_conversion_invitation_idx'
			);
		}

		return $schema;
	}
}
