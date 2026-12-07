<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Enum\Campaign;

/**
 * What a Campaign is for. It is never stored: it is derived from the
 * immutable Campaign code (see CanonicalCampaign), so it cannot drift from
 * the identity it describes.
 *
 * - REFERRAL: invitations, attribution and rewards.
 * - MERCHANDISING: presenting Offers.
 * - CUSTOM: any other administrator-defined Campaign; no purpose rules are
 *   imposed on it.
 */
enum CampaignPurpose: string {
	case REFERRAL = 'REFERRAL';
	case MERCHANDISING = 'MERCHANDISING';
	case CUSTOM = 'CUSTOM';
}
