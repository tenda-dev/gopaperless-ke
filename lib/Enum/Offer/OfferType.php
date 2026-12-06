<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Enum\Offer;

/**
 * Quantity model of a published OfferVersion. A versioned commercial term, not
 * the Offer's classification (see OfferClassification).
 */
enum OfferType: string {
	case FIXED = 'FIXED';
	case FLEXIBLE = 'FLEXIBLE';
}
