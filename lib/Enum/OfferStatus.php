<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Enum;

/**
 * Availability lifecycle of an Offer. OfferVersions carry no status of their
 * own. Values must match the gopaperless_offers.status column default.
 */
enum OfferStatus: string {
	case DRAFT = 'draft';
	case ACTIVE = 'active';
	case RETIRED = 'retired';
}
