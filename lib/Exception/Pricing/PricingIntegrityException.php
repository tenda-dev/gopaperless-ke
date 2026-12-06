<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Exception\Pricing;

/**
 * Stored commercial terms are inconsistent or unusable. Publication should
 * make this unreachable; it signals corrupted or hand-edited data, so the
 * purchase must stop rather than charge a guessed amount.
 */
class PricingIntegrityException extends \RuntimeException {
}
