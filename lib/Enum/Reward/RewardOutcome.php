<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Enum\Reward;

/**
 * What RewardService::issue() did for one conversion.
 */
enum RewardOutcome: string {
	/** A promotional entitlement was created now. */
	case ISSUED = 'issued';
	/** The reward had already been issued; nothing was created. */
	case ALREADY_ISSUED = 'already_issued';
	/** The Campaign's reward cap was reached; no reward exists for this conversion. */
	case CAP_REACHED = 'cap_reached';
	/** The Campaign has no reward configuration. */
	case NOT_CONFIGURED = 'not_configured';
	/** The beneficiary account no longer exists. */
	case BENEFICIARY_MISSING = 'beneficiary_missing';
	/** Issuance failed and is recorded for reconciliation. */
	case FAILED = 'failed';
}
