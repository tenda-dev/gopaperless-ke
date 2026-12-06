<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Exception\Quote;

/**
 * The Offer exists but cannot be sold now: not active, outside its window, or without a published version.
 */
final class OfferUnavailableException extends QuoteException {
	#[\Override]
	public function errorCode(): string {
		return 'OFFER_UNAVAILABLE';
	}

	#[\Override]
	public function httpStatus(): int {
		return 409;
	}
}
