<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Exception\Campaign;

/**
 * Campaign data, configuration or lifecycle change that must not be
 * persisted. The message names the broken rule and is intended for the
 * administrator.
 */
class InvalidCampaignException extends \InvalidArgumentException {
}
