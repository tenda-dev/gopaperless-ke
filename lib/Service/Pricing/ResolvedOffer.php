<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Service\Pricing;

use OCA\Libresign\Db\Offer;
use OCA\Libresign\Db\OfferVersion;

/**
 * An Offer that may be sold right now, with the version that applies.
 */
final class ResolvedOffer {
	public function __construct(
		public readonly Offer $offer,
		public readonly OfferVersion $version,
	) {
	}
}
