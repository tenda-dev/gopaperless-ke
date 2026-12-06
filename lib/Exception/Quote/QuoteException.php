<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Exception\Quote;

/**
 * A purchase intent that cannot proceed as quoted. Carries the stable API
 * error code and HTTP status so controllers map it without a lookup table.
 */
abstract class QuoteException extends \RuntimeException {
	abstract public function errorCode(): string;

	abstract public function httpStatus(): int;
}
