<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Exception\Quote;

/**
 * The purchase intent is malformed or ambiguous, for example both an Offer and a product, or an unsupported purpose.
 */
final class InvalidPurchaseIntentException extends QuoteException {
	#[\Override]
	public function errorCode(): string {
		return 'INVALID_PURCHASE_INTENT';
	}

	#[\Override]
	public function httpStatus(): int {
		return 400;
	}
}
