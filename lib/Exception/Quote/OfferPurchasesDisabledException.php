<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Exception\Quote;

/**
 * An Offer identity was supplied while `pricing_engine_authoritative` is off.
 * The purchase is refused outright: an explicit Offer is never silently
 * charged as a legacy Product.
 */
final class OfferPurchasesDisabledException extends QuoteException {
	#[\Override]
	public function errorCode(): string {
		return 'OFFER_PURCHASES_DISABLED';
	}

	#[\Override]
	public function httpStatus(): int {
		return 403;
	}
}
