<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Exception\Quote;

/**
 * The independently re-resolved terms differ from what the customer was shown. The customer must review a fresh quote before paying.
 */
final class QuoteChangedException extends QuoteException {
	#[\Override]
	public function errorCode(): string {
		return 'QUOTE_CHANGED';
	}

	#[\Override]
	public function httpStatus(): int {
		return 409;
	}
}
