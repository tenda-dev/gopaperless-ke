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
 * Creates the referral configuration for a Campaign.
 *
 * Not every Campaign needs referral functionality, so referral settings are
 * kept separate from the main Campaign record.
 *
 * This configuration defines what a visitor must do for a referral to
 * qualify, who receives the reward, and what reward is granted.
 *
 * A Campaign selects one qualifying action at a time. Supported actions
 * include link clicks, registration, first login, first signature and first
 * paid purchase.
 *
 * It also defines how long referral links remain valid, how long an
 * established referral can be attributed, and the limits placed on rewards.
 *
 * IMPORTANT:
 * - Token expiry and attribution expiry serve different purposes.
 * - Reward configuration is independent of the Offers promoted by a Campaign.
 * - Configuration is intended to be finalised before the Campaign is
 *   activated.
 */
class Version36000Date20261206082314 extends SimpleMigrationStep {

	#[Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();

		$tableName = 'gopaperless_campaign_referral_config';

		if (!$schema->hasTable($tableName)) {
			$table = $schema->createTable($tableName);

			// Surrogate primary key.
			$table->addColumn('id', 'integer', [
				'autoincrement' => true,
				'notnull' => true,
			]);

			// Logical reference to the Campaign; unique to enforce one referral config per Campaign.
			$table->addColumn('campaign_id', 'integer', [
				'notnull' => true,
			]);

			// One selected ReferralQualifyingAction for the MVP Campaign.
			$table->addColumn('qualifying_action', 'string', [
				'length' => 32,
				'notnull' => true,
			]);

			// Reserved for future multi-action evaluation; ANY is the only MVP mode.
			$table->addColumn('match_mode', 'string', [
				'length' => 8,
				'notnull' => true,
				'default' => 'ANY',
			]);

			// Optional JSON bag validated by the selected action evaluator.
			$table->addColumn('action_params', 'text', [
				'notnull' => false,
			]);

			// MVP beneficiary is INVITER; supported values are enforced by the application.
			$table->addColumn('beneficiary', 'string', [
				'length' => 16,
				'notnull' => true,
				'default' => 'INVITER',
			]);

			// Product code for the promotional entitlement issued on qualification.
			$table->addColumn('reward_product_code', 'string', [
				'length' => 64,
				'notnull' => true,
			]);

			// Number of promotional uses granted per qualified conversion.
			$table->addColumn('reward_uses', 'bigint', [
				'notnull' => true,
			]);

			// Token validity in seconds; defaults to 30 days. Application bounds: 1–90 days.
			$table->addColumn('referral_token_ttl', 'integer', [
				'notnull' => true,
				'default' => 2592000,
			]);

			// Attribution eligibility in seconds; defaults to 30 days. Application maximum: 90 days.
			$table->addColumn('attribution_window', 'integer', [
				'notnull' => true,
				'default' => 2592000,
			]);

			// Optional per-invitation conversion cap; required for click-qualified Campaigns.
			$table->addColumn('max_conversions_per_invitation', 'integer', [
				'notnull' => false,
			]);

			// Optional total reward cap for the Campaign; required for click-qualified Campaigns.
			$table->addColumn('max_rewards_per_campaign', 'integer', [
				'notnull' => false,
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

		// Enforces the one-to-one Campaign referral configuration.
		if (!$table->hasIndex('gp_campaign_referral_config_unique')) {
			$table->addUniqueIndex(
				['campaign_id'],
				'gp_campaign_referral_config_unique'
			);
		}

		return $schema;
	}
}
