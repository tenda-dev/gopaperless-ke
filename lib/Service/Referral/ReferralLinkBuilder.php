<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Service\Referral;

use OCP\IURLGenerator;

/**
 * Builds the shareable link for a raw referral token. The token is a path
 * segment of the public landing page, never a query string, so it stays out of
 * referrer-bearing request logs of third-party resources the page loads.
 */
class ReferralLinkBuilder {
	public function __construct(
		private IURLGenerator $urlGenerator,
	) {
	}

	public function build(string $rawToken): string {
		return $this->urlGenerator->linkToRouteAbsolute('libresign.referral_click.landing', ['token' => $rawToken]);
	}
}
