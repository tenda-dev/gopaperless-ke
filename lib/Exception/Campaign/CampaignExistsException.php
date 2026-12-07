<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Exception\Campaign;

use OCA\Libresign\Db\Campaign;

/**
 * A canonical Campaign cannot be created because one that is not retired
 * already holds its code. Names that Campaign (when it can still be found) so
 * the administrator can open it instead; retired history never causes this.
 */
final class CampaignExistsException extends InvalidCampaignException {
	public function __construct(
		public readonly ?Campaign $existing,
		?\Throwable $previous = null,
	) {
		parent::__construct('A campaign of this type already exists and is not retired', 0, $previous);
	}
}
