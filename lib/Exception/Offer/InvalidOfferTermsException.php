<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Exception\Offer;

/**
 * Offer data or proposed commercial terms that must not be persisted. The
 * message names the broken rule and is intended for the administrator.
 */
class InvalidOfferTermsException extends \InvalidArgumentException {
}
