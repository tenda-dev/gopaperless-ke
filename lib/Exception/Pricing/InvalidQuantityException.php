<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Exception\Pricing;

/**
 * The requested quantity is not one the resolved terms permit.
 */
class InvalidQuantityException extends \InvalidArgumentException {
}
