<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Exception\Campaign;

/**
 * The address cannot be invited. Raised for a registered account and for an
 * address already invited by someone else (or whose invitation was revoked
 * after a hand-off) alike, so the response reveals neither.
 */
final class RecipientUnavailableException extends \RuntimeException {
	public function __construct() {
		parent::__construct('This address cannot be invited');
	}
}
