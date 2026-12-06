<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Service\Pricing;

use OCA\Libresign\AppInfo\Application;
use OCA\Libresign\Exception\Quote\QuoteExpiredException;
use OCA\Libresign\Service\Payment\DTO\PricingDTO;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;
use OCP\IConfig;

/**
 * Stateless, HMAC-signed quote tokens. Nothing is stored.
 *
 * The token proves the customer was shown particular terms and lets initiation
 * notice when they have since changed. It is never a source for what gets
 * charged.
 */
class QuoteTokenService {
	public const VERSION = 1;
	public const CONFIG_TTL = 'quote_token_ttl';
	public const DEFAULT_TTL = 120;
	/**
	 * Upper bound on the lifetime, matching how long FxEngineService trusts a
	 * cached rate (4h). A token must never outlive the rate its display amount
	 * was computed from.
	 */
	public const MAX_TTL = 4 * 60 * 60;

	private const KEY_CONTEXT = 'gopaperless.quote-token.v1';

	public function __construct(
		private IConfig $config,
		private IAppConfig $appConfig,
		private ITimeFactory $time,
	) {
	}

	public function ttl(): int {
		$configured = $this->appConfig->getValueInt(Application::APP_ID, self::CONFIG_TTL, self::DEFAULT_TTL);

		return max(1, min($configured, self::MAX_TTL));
	}

	/**
	 * @throws \LogicException for a legacy PricingDTO, which has no Offer version to vouch for
	 */
	public function issue(PricingDTO $pricing, ?string $displayCurrency, ?int $displayAmount): IssuedQuoteToken {
		if ($pricing->offerVersionId === null) {
			throw new \LogicException('Only Offer pricing carries a quote token');
		}

		$expiresAt = $this->time->getTime() + $this->ttl();
		$payload = (new QuoteTokenPayload(
			$pricing->offerVersionId,
			$pricing->quantity,
			$pricing->baseAmount,
			$pricing->discountAmount,
			$pricing->finalAmount,
			$pricing->currency,
			$displayCurrency,
			$displayAmount,
			$pricing->resolvedBenefitUses,
			$pricing->resolvedAt->format(DATE_ATOM),
			$expiresAt,
		))->toArray();

		$body = self::encode(json_encode($payload, JSON_THROW_ON_ERROR));

		return new IssuedQuoteToken($body . '.' . self::encode($this->sign($body)), $expiresAt);
	}

	/**
	 * @throws QuoteExpiredException missing, malformed, tampered or expired
	 */
	public function verify(?string $token): QuoteTokenPayload {
		if ($token === null || $token === '') {
			throw new QuoteExpiredException('A fresh quote is required');
		}

		$parts = explode('.', $token);
		if (count($parts) !== 2) {
			throw new QuoteExpiredException('Quote is not valid');
		}
		[$body, $signature] = $parts;

		$given = self::decode($signature);
		if ($given === null || !hash_equals($this->sign($body), $given)) {
			throw new QuoteExpiredException('Quote is not valid');
		}

		$json = self::decode($body);
		$data = $json === null ? null : json_decode($json, true);
		$payload = is_array($data) && ($data['v'] ?? null) === self::VERSION ? QuoteTokenPayload::fromArray($data) : null;
		if ($payload === null) {
			throw new QuoteExpiredException('Quote is not valid');
		}

		if ($payload->expiresAt <= $this->time->getTime()) {
			throw new QuoteExpiredException('Quote has expired');
		}

		return $payload;
	}

	private function sign(string $body): string {
		// A key derived for this purpose, so the instance secret is never used
		// directly as an HMAC key for anything else.
		$key = hash_hmac('sha256', self::KEY_CONTEXT, $this->config->getSystemValueString('secret'), true);

		return hash_hmac('sha256', $body, $key, true);
	}

	private static function encode(string $raw): string {
		return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
	}

	private static function decode(string $encoded): ?string {
		$decoded = base64_decode(strtr($encoded, '-_', '+/'), true);

		return $decoded === false ? null : $decoded;
	}
}
