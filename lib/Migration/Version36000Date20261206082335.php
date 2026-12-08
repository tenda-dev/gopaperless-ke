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
 * Creates the Campaign Rewards table.
 *
 * This table records promotional rewards earned through a Campaign.
 * Each record represents one reward claim for a qualified conversion
 * and its beneficiary.
 *
 * The unique conversion_id + beneficiary combination ensures that
 * the same conversion cannot grant the same beneficiary more than
 * one reward. This is the idempotency anchor for reward issuance.
 *
 * The product_code and uses fields snapshot the Campaign reward
 * configuration when the reward is claimed. The entitlement_id is
 * populated after the promotional entitlement has been created
 * successfully.
 *
 * The application performs the reward claim, entitlement creation
 * and issued stamp within one transaction using the existing
 * EntitlementService transaction boundary. This allows failed
 * issuance to be retried safely without creating duplicate rewards.
 *
 * IMPORTANT:
 * - This is a reward ledger, not a payment ledger.
 * - Referral rewards create promotional entitlements, never Payment
 *   records.
 * - Conversion and beneficiary references are enforced by the
 *   application; no foreign keys are created.
 * - Reward status and timestamps support retry reconciliation.
 */
class Version36000Date20261206082335 extends SimpleMigrationStep {

	#[Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();

		$tableName = 'gopaperless_campaign_rewards';

		if (!$schema->hasTable($tableName)) {
			$table = $schema->createTable($tableName);

			// Surrogate primary key.
			$table->addColumn('id', 'integer', [
				'autoincrement' => true,
				'notnull' => true,
			]);

			// Logical reference to the Campaign; supports campaign-level reconciliation and caps.
			$table->addColumn('campaign_id', 'integer', [
				'notnull' => true,
			]);

			// Logical reference to the qualifying conversion.
			$table->addColumn('conversion_id', 'integer', [
				'notnull' => true,
			]);

			// Beneficiary role, INVITER for the MVP.
			$table->addColumn('beneficiary', 'string', [
				'length' => 16,
				'notnull' => true,
			]);

			// Canonical Nextcloud user ID receiving the promotional entitlement.
			$table->addColumn('beneficiary_user_id', 'string', [
				'length' => 64,
				'notnull' => true,
			]);

			// Snapshot of the Product granted by this reward.
			$table->addColumn('product_code', 'string', [
				'length' => 64,
				'notnull' => true,
			]);

			// Snapshot of the number of promotional uses granted.
			$table->addColumn('uses', 'bigint', [
				'notnull' => true,
			]);

			// Logical reference to the created entitlement; NULL until issuance succeeds.
			$table->addColumn('entitlement_id', 'integer', [
				'notnull' => false,
			]);

			// claimed, issued, or failed; transitions and retry policy are application-owned.
			$table->addColumn('status', 'string', [
				'length' => 16,
				'notnull' => true,
				'default' => 'claimed',
			]);

			// Set when the entitlement issuance is successfully committed.
			$table->addColumn('granted_at', 'datetime', [
				'notnull' => false,
			]);

			// Optional audit reason for the reward.
			$table->addColumn('reason', 'string', [
				'length' => 255,
				'notnull' => false,
			]);

			// Optional originating reference for audit and reconciliation.
			$table->addColumn('reference', 'string', [
				'length' => 255,
				'notnull' => false,
			]);

			// When the reward claim was created.
			$table->addColumn('created_at', 'datetime', [
				'notnull' => true,
			]);

			$table->setPrimaryKey(['id']);
		}

		$table = $schema->getTable($tableName);

		// Single-winner reward claim for each conversion and beneficiary.
		if (!$table->hasIndex('gp_campaign_reward_conversion_beneficiary_unique')) {
			$table->addUniqueIndex(
				['conversion_id', 'beneficiary'],
				'gp_campaign_reward_conversion_beneficiary_unique'
			);
		}
		if (!$table->hasIndex('gp_campaign_reward_campaign_idx')) {
			$table->addIndex(
				['campaign_id'],
				'gp_campaign_reward_campaign_idx'
			);
		}
		// Supports bounded scans for claimed or failed rewards awaiting reconciliation.
		if (!$table->hasIndex('gp_campaign_reward_reconcile_idx')) {
			$table->addIndex(
				['status', 'granted_at'],
				'gp_campaign_reward_reconcile_idx'
			);
		}

		return $schema;
	}
}
