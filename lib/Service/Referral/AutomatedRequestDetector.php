<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Service\Referral;

use OCP\IRequest;

/**
 * Best-effort recognition of requests made by machines rather than by a person
 * confirming a link: browser prefetch and prerender, link previews, and
 * obvious bots. It narrows the noise; the deliberate-confirmation design
 * (a CSRF-protected POST sent by the landing page's script) is what actually
 * keeps mere link scanning from qualifying anything.
 */
class AutomatedRequestDetector {
	private const PURPOSE_HEADERS = ['Sec-Purpose', 'Purpose', 'X-Purpose', 'X-Moz'];
	private const PURPOSE_PATTERN = '/prefetch|prerender|preview/i';
	private const USER_AGENT_PATTERN = '/bot|crawl|spider|slurp|preview|scan|fetch|monitor|headless|curl|wget|python|java\/|libwww|httpclient|go-http-client/i';

	public function isAutomated(IRequest $request): bool {
		foreach (self::PURPOSE_HEADERS as $header) {
			if (preg_match(self::PURPOSE_PATTERN, $request->getHeader($header)) === 1) {
				return true;
			}
		}
		$userAgent = $request->getHeader('User-Agent');

		return $userAgent === '' || preg_match(self::USER_AGENT_PATTERN, $userAgent) === 1;
	}
}
