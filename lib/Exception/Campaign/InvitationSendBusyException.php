<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Exception\Campaign;

/**
 * Another send holds the claim, or the resend cooldown has not passed.
 * Nothing was sent.
 */
final class InvitationSendBusyException extends \RuntimeException {
	public function __construct() {
		parent::__construct('This invitation was sent moments ago');
	}
}
