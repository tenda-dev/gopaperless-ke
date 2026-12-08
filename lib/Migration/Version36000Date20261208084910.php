<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;
use Override;

class Version36000Date20261208084910 extends SimpleMigrationStep {

	/**
	 * Creates the daily referral usage table and the index required by
	 * referral handoff recovery.
	 *
	 * One row per inviter per UTC day holds three independent counters.
	 * They are incremented using conditional UPDATE statements
	 * (`column < limit`), allowing the database to decide who takes
	 * the last available slot under concurrent requests.
	 *
	 * @param IOutput $output
	 * @param Closure(): ISchemaWrapper $schemaClosure
	 * @param array $options
	 * @return null|ISchemaWrapper
	 */
	#[Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();

		$usage = 'gopaperless_referral_daily_usage';

		if (!$schema->hasTable($usage)) {
			$table = $schema->createTable($usage);

			$table->addColumn('id', 'integer', [
				'autoincrement' => true,
				'notnull' => true,
			]);
			$table->addColumn('inviter_user_id', 'string', [
				'length' => 64,
				'notnull' => true,
			]);
			$table->addColumn('usage_day', 'string', [
				'length' => 10,
				'notnull' => true,
			]);
			$table->addColumn('attempts', 'integer', [
				'notnull' => true,
				'default' => 0,
			]);
			$table->addColumn('handoffs', 'integer', [
				'notnull' => true,
				'default' => 0,
			]);
			$table->addColumn('rewardables', 'integer', [
				'notnull' => true,
				'default' => 0,
			]);

			$table->setPrimaryKey(['id']);
			$table->addUniqueIndex(
				['inviter_user_id', 'usage_day'],
				'gp_referral_usage_inviter_day_unique'
			);
		}

		$invitations = $schema->getTable('gopaperless_referral_invitations');

		if (!$invitations->hasIndex('gp_referral_invitation_handoff_idx')) {
			$invitations->addIndex(
				['mail_handoff_at'],
				'gp_referral_invitation_handoff_idx'
			);
		}

		return $schema;
	}
}
