<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Enum\Offer;

/**
 * What kind of commercial proposition an Offer is. Stable across its versions,
 * and unrelated to how quantity is chosen (see OfferType).
 */
enum OfferClassification: string {
	case CREDIT_PACK = 'CREDIT_PACK';
	case PROMOTIONAL = 'PROMOTIONAL';
}
