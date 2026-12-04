<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;
use Override;

class Version35000Date20261202005041 extends SimpleMigrationStep {

	#[Override]
	public function changeSchema(
		IOutput $output,
		Closure $schemaClosure,
		array $options,
	): ?ISchemaWrapper {
		$schema = $schemaClosure();

		// ------------------------------------------------------------------
		// Requester identity registry
		// ------------------------------------------------------------------
		// Stores the verified email identities associated with a canonical
		// Nextcloud account. An account can have one primary identity and
		// multiple associated identities supplied by an external identity
		// provider such as Securysign.
		//
		// IMPORTANT:
		// - user_id always references the canonical Nextcloud UID.
		// - Email identities do not create additional Nextcloud accounts.
		// - Invalidated identities are retained for auditability.
		// - Identity ownership is independent of signing request ownership.
		// ------------------------------------------------------------------

		if ($schema->hasTable('gopaperless_requester_identity')) {
			return null;
		}

		$table = $schema->createTable('gopaperless_requester_identity');

		// Internal identity record identifier.
		$table->addColumn('id', Types::INTEGER, [
			'autoincrement' => true,
			'notnull' => true,
		]);

		// Canonical Nextcloud UID associated with this email identity.
		$table->addColumn('user_id', Types::STRING, [
			'notnull' => true,
			'length' => 255,
		]);

		// Email address as supplied by the identity provider.
		$table->addColumn('email', Types::STRING, [
			'notnull' => true,
			'length' => 255,
		]);

		// Normalized email used for case-insensitive identity matching.
		$table->addColumn('normalized_email', Types::STRING, [
			'notnull' => true,
			'length' => 255,
		]);

		// PRIMARY identifies the account's primary email.
		// ASSOCIATED identifies an additional verified email.
		$table->addColumn('identity_type', Types::STRING, [
			'notnull' => true,
			'length' => 16,
			'default' => 'ASSOCIATED',
		]);

		// Identity provider responsible for supplying this identity.
		$table->addColumn('source', Types::STRING, [
			'notnull' => true,
			'length' => 32,
			'default' => 'Securysign',
		]);

		// Last time the identity was confirmed by its source.
		$table->addColumn('last_verified_at', Types::DATETIME, [
			'notnull' => false,
		]);

		// Set when the identity is no longer present in the provider's
		// authoritative identity snapshot. Records are retained, not deleted.
		$table->addColumn('invalidate_at', Types::DATETIME, [
			'notnull' => false,
		]);

		// Identity record creation and modification timestamps.
		$table->addColumn('created_at', Types::DATETIME, [
			'notnull' => true,
		]);

		$table->addColumn('updated_at', Types::DATETIME, [
			'notnull' => true,
		]);

		// ------------------------------------------------------------------
		// Primary key and indexes
		// ------------------------------------------------------------------

		$table->setPrimaryKey(['id']);

		// Prevents the same normalized email from being registered more
		// than once for a canonical Nextcloud account.
		$table->addUniqueIndex(
			['user_id', 'normalized_email'],
			'gp_req_identity_unique'
		);

		// Supports retrieving active and invalidated identities by account.
		$table->addIndex(
			['user_id', 'invalidate_at'],
			'gp_req_identity_user_idx'
		);

		// Supports exact email identity resolution during signer discovery.
		$table->addIndex(
			['normalized_email', 'invalidate_at'],
			'gp_req_identity_email_idx'
		);

		return $schema;
	}
}
