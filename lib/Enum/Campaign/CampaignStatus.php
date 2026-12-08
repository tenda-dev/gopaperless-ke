<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Enum\Campaign;

/**
 * Lifecycle of a Campaign. RETIRED is final: a retired Campaign accepts no
 * new activity and is never reactivated.
 */
enum CampaignStatus: string {
	case DRAFT = 'draft';
	case ACTIVE = 'active';
	case RETIRED = 'retired';
}
