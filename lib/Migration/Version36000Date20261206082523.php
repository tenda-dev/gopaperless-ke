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
 * Creates the Referral Interactions table.
 *
 * An interaction records a deliberate action taken through a referral link.
 * It provides a stable reference for tracking a visitor even when that
 * visitor has not registered or signed in to GoPaperless.
 *
 * For click-based campaigns, the interaction itself can become the basis
 * for a qualifying conversion.
 *
 * Repeated requests from the same invitation and visitor are deduplicated
 * so browser retries or repeated clicks do not create unlimited rewards.
 *
 * The attribution expiry is recorded when the interaction is created.
 * This allows an established interaction to remain eligible for its
 * configured attribution window even after the original referral token
 * expires.
 *
 * IMPORTANT:
 * - A link visit alone does not qualify; confirmation is required.
 * - Anonymous interactions do not require an invited user ID.
 * - Visitor fingerprints are stored as hashes, never as raw IP or
 *   user-agent information.
 */
class Version36000Date20261206082523 extends SimpleMigrationStep {

	#[Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();

		$tableName = 'gopaperless_referral_interactions';

		if (!$schema->hasTable($tableName)) {
			$table = $schema->createTable($tableName);

			// Surrogate primary key.
			$table->addColumn('id', 'integer', [
				'autoincrement' => true,
				'notnull' => true,
			]);

			// Logical reference to the invitation that was confirmed.
			$table->addColumn('invitation_id', 'integer', [
				'notnull' => true,
			]);

			// Denormalized Campaign identity for cap checks and campaign-scoped queries.
			$table->addColumn('campaign_id', 'integer', [
				'notnull' => true,
			]);

			// Server-generated stable interaction identity; does not represent an authenticated user.
			$table->addColumn('interaction_id', 'string', [
				'length' => 36,
				'notnull' => true,
			]);

			// Interaction kind, for example link_click.
			$table->addColumn('kind', 'string', [
				'length' => 24,
				'notnull' => true,
			]);

			// Optional keyed/salted digest of request fingerprint data; raw IP and UA are not stored.
			$table->addColumn('fingerprint_hash', 'string', [
				'length' => 64,
				'notnull' => false,
			]);

			// Digest derived from token hash, fingerprint, and day bucket for repeat-interaction suppression.
			$table->addColumn('dedup_key', 'string', [
				'length' => 64,
				'notnull' => true,
			]);

			// Snapshot of the interaction attribution deadline, independent of token expiry.
			$table->addColumn('attribution_expires_at', 'datetime', [
				'notnull' => true,
			]);

			// Time of the deliberate confirmed interaction.
			$table->addColumn('occurred_at', 'datetime', [
				'notnull' => true,
			]);

			// Persistence timestamp.
			$table->addColumn('created_at', 'datetime', [
				'notnull' => true,
			]);

			$table->setPrimaryKey(['id']);
		}

		$table = $schema->getTable($tableName);

		// Stable interaction IDs must be globally unique.
		if (!$table->hasIndex('gp_referral_interaction_id_unique')) {
			$table->addUniqueIndex(
				['interaction_id'],
				'gp_referral_interaction_id_unique'
			);
		}
		// Suppresses duplicate confirmations for the same invitation and deduplication window.
		if (!$table->hasIndex('gp_referral_interaction_invitation_dedup_unique')) {
			$table->addUniqueIndex(
				['invitation_id', 'dedup_key'],
				'gp_referral_interaction_invitation_dedup_unique'
			);
		}
		if (!$table->hasIndex('gp_referral_interaction_campaign_idx')) {
			$table->addIndex(
				['campaign_id'],
				'gp_referral_interaction_campaign_idx'
			);
		}
		if (!$table->hasIndex('gp_referral_interaction_attribution_expiry_idx')) {
			$table->addIndex(
				['attribution_expires_at'],
				'gp_referral_interaction_attribution_expiry_idx'
			);
		}

		return $schema;
	}
}
