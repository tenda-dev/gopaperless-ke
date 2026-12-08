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
 * Creates the relationship between Campaigns and Offers.
 *
 * A Campaign can promote multiple Offers, and the same Offer can be included
 * in multiple Campaigns.
 *
 * This table allows us to manage that relationship without adding campaign
 * information directly to the Offer.
 *
 * IMPORTANT:
 * - An association means an Offer is promoted by a Campaign.
 * - It does not mean the Offer is granted as a reward.
 * - The same Campaign/Offer pair must only exist once.
 *
 * Referral rewards are configured separately through the Campaign's referral
 * configuration.
 */
class Version36000Date20261206082309 extends SimpleMigrationStep {

	#[Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();

		$tableName = 'gopaperless_campaign_offers';

		if (!$schema->hasTable($tableName)) {
			$table = $schema->createTable($tableName);

			// Surrogate primary key.
			$table->addColumn('id', 'integer', [
				'autoincrement' => true,
				'notnull' => true,
			]);

			// Logical reference to gopaperless_campaigns.id.
			$table->addColumn('campaign_id', 'integer', [
				'notnull' => true,
			]);

			// Logical reference to the stable Offer identity in Phase 1.
			$table->addColumn('offer_id', 'integer', [
				'notnull' => true,
			]);

			// Denormalized Offer code snapshot for administration and audit readability.
			$table->addColumn('offer_code', 'string', [
				'length' => 64,
				'notnull' => true,
			]);

			// Whether this Offer is currently promoted by this Campaign.
			$table->addColumn('active', 'boolean', [
				'notnull' => true,
				'default' => true,
			]);

			// Presentation order within the Campaign.
			$table->addColumn('sort', 'integer', [
				'notnull' => true,
				'default' => 0,
			]);

			// When the association was created.
			$table->addColumn('created_at', 'datetime', [
				'notnull' => true,
			]);

			$table->setPrimaryKey(['id']);
		}

		$table = $schema->getTable($tableName);

		// An Offer may be associated with a Campaign only once.
		if (!$table->hasIndex('gp_campaign_offer_unique')) {
			$table->addUniqueIndex(
				['campaign_id', 'offer_id'],
				'gp_campaign_offer_unique'
			);
		}
		if (!$table->hasIndex('gp_campaign_offer_campaign_idx')) {
			$table->addIndex(
				['campaign_id'],
				'gp_campaign_offer_campaign_idx'
			);
		}
		if (!$table->hasIndex('gp_campaign_offer_offer_idx')) {
			$table->addIndex(
				['offer_id'],
				'gp_campaign_offer_offer_idx'
			);
		}

		return $schema;
	}
}
