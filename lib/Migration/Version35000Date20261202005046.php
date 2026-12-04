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

class Version35000Date20261202005046 extends SimpleMigrationStep {

	#[Override]
	public function changeSchema(
		IOutput $output,
		Closure $schemaClosure,
		array $options,
	): ?ISchemaWrapper {
		$schema = $schemaClosure();

		// ------------------------------------------------------------------
		// Requester identity on file records
		// ------------------------------------------------------------------
		// Records the email identity selected by the requester when creating
		// a signing request.
		//
		// IMPORTANT:
		// - userId remains the canonical Nextcloud account owner.
		// - requested_as is identity context, not an authorization mechanism.
		// - The selected identity must be validated against the active
		//   requester identity registry before a request is created.
		// - Existing file records retain NULL for backward compatibility.
		// ------------------------------------------------------------------

		$table = $schema->getTable('libresign_file');

		if ($table->hasColumn('requested_as')) {
			return null;
		}

		$table->addColumn('requested_as', Types::STRING, [
			'notnull' => false,
			'length' => 255,
		]);

		return $schema;
	}
}
