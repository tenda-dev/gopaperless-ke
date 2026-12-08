<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Enum\Offer;

/**
 * How a tiered pricing rule applies. Part of the published pricing_rule JSON,
 * so values must not be renamed once any version has been published.
 */
enum TierStrategy: string {
	/** Each tier's percentage applies only to the units numbered inside it. */
	case GRADUATED = 'GRADUATED';
	/** The tier containing the ordered quantity applies to the whole order. */
	case WHOLE_ORDER = 'WHOLE_ORDER';
}
