<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Exception\Quote;

/**
 * The quote token is missing, unreadable, expired, or was issued for a different purchase. The customer needs a fresh quote.
 */
final class QuoteExpiredException extends QuoteException {
	#[\Override]
	public function errorCode(): string {
		return 'QUOTE_EXPIRED';
	}

	#[\Override]
	public function httpStatus(): int {
		return 410;
	}
}
