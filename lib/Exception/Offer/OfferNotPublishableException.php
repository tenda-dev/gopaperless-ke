<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Exception\Offer;

/**
 * The Offer does not exist or its lifecycle state forbids the operation.
 */
class OfferNotPublishableException extends \RuntimeException {
}
