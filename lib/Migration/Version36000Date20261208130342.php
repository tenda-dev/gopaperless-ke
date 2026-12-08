<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;
use Override;

class Version36000Date20261208130342 extends SimpleMigrationStep {

	/**
	 * Extends referral invitations with recipient and resend state,
	 * and creates independent account attribution persistence.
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

		// Extend referral invitations with recipient and resend state.
		$invitations = $schema->getTable('gopaperless_referral_invitations');

		if (!$invitations->hasColumn('recipient_email')) {
			$invitations->addColumn('recipient_email', Types::STRING, [
				'notnull' => false,
				'length' => 255,
			]);
		}

		if (!$invitations->hasColumn('mail_send_claimed_at')) {
			$invitations->addColumn('mail_send_claimed_at', Types::DATETIME, [
				'notnull' => false,
			]);
		}

		if (!$invitations->hasColumn('token_ciphertext')) {
			$invitations->addColumn('token_ciphertext', Types::STRING, [
				'notnull' => false,
				'length' => 512,
			]);
		}

		if (!$invitations->hasIndex('gp_referral_invitation_recipient_unique')) {
			$invitations->addUniqueIndex(
				['recipient_email', 'campaign_id'],
				'gp_referral_invitation_recipient_unique'
			);
		}

		// Store account attribution independently from reward conversions.
		$attributionTableName = 'gopaperless_referral_attributions';

		if (!$schema->hasTable($attributionTableName)) {
			$attributions = $schema->createTable($attributionTableName);

			$attributions->addColumn('id', Types::INTEGER, [
				'autoincrement' => true,
				'notnull' => true,
			]);

			$attributions->addColumn('campaign_id', Types::INTEGER, [
				'notnull' => true,
			]);

			$attributions->addColumn('invitation_id', Types::INTEGER, [
				'notnull' => true,
			]);

			$attributions->addColumn('invited_user_id', Types::STRING, [
				'notnull' => true,
				'length' => 64,
			]);

			$attributions->addColumn('interaction_id', Types::STRING, [
				'notnull' => false,
				'length' => 36,
			]);

			$attributions->addColumn('created_at', Types::DATETIME, [
				'notnull' => true,
			]);

			$attributions->setPrimaryKey(['id']);
		} else {
			$attributions = $schema->getTable($attributionTableName);
		}

		if (!$attributions->hasIndex('gp_referral_attribution_user_unique')) {
			$attributions->addUniqueIndex(
				['campaign_id', 'invited_user_id'],
				'gp_referral_attribution_user_unique'
			);
		}

		return $schema;
	}
}
