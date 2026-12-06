<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Exception\Quote;

/**
 * No Offer matches the supplied identity.
 */
final class OfferNotFoundException extends QuoteException {
	#[\Override]
	public function errorCode(): string {
		return 'OFFER_NOT_FOUND';
	}

	#[\Override]
	public function httpStatus(): int {
		return 404;
	}
}
