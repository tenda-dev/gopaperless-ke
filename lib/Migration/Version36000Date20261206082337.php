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
 * Creates the Referral Invitations table.
 *
 * An invitation represents a referral link created by a GoPaperless user
 * for a particular Campaign.
 *
 * Each invitation belongs to an authenticated inviter and contains a token
 * that can be shared with potential visitors.
 *
 * The raw token is only used when generating and sharing the referral link.
 * We store its SHA-256 hash instead, allowing the server to validate incoming
 * links without keeping the original token in the database.
 *
 * Token expiry determines whether an invitation can establish new referral
 * interactions. It does not determine how long an interaction that was
 * already established can remain eligible for attribution.
 */
class Version36000Date20261206082337 extends SimpleMigrationStep {

	#[Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();

		$tableName = 'gopaperless_referral_invitations';

		if (!$schema->hasTable($tableName)) {
			$table = $schema->createTable($tableName);

			// Surrogate primary key.
			$table->addColumn('id', 'integer', [
				'autoincrement' => true,
				'notnull' => true,
			]);

			// Logical reference to the Campaign.
			$table->addColumn('campaign_id', 'integer', [
				'notnull' => true,
			]);

			// Canonical Nextcloud user ID of the authenticated inviter.
			$table->addColumn('inviter_user_id', 'string', [
				'length' => 64,
				'notnull' => true,
			]);

			// Unique SHA-256 digest of the raw high-entropy referral token.
			$table->addColumn('token_hash', 'string', [
				'length' => 64,
				'notnull' => true,
			]);

			// Snapshot of token validity; gates creation of new interactions.
			$table->addColumn('token_expires_at', 'datetime', [
				'notnull' => true,
			]);

			// active, expired, or revoked; lifecycle validation belongs to the application.
			$table->addColumn('status', 'string', [
				'length' => 16,
				'notnull' => true,
				'default' => 'active',
			]);

			// When the mail transport accepted the invitation message, not delivery confirmation.
			$table->addColumn('mail_handoff_at', 'datetime', [
				'notnull' => false,
			]);

			// Invitation creation timestamp.
			$table->addColumn('created_at', 'datetime', [
				'notnull' => true,
			]);

			$table->setPrimaryKey(['id']);
		}

		$table = $schema->getTable($tableName);

		// A token digest resolves to exactly one invitation.
		if (!$table->hasIndex('gp_referral_invitation_token_unique')) {
			$table->addUniqueIndex(
				['token_hash'],
				'gp_referral_invitation_token_unique'
			);
		}
		// Supports finding an inviter’s invitations within a Campaign.
		if (!$table->hasIndex('gp_referral_invitation_campaign_inviter_idx')) {
			$table->addIndex(
				['campaign_id', 'inviter_user_id'],
				'gp_referral_invitation_campaign_inviter_idx'
			);
		}

		return $schema;
	}
}
