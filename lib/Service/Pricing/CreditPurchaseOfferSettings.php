<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Service\Pricing;

use InvalidArgumentException;
use OCA\Libresign\AppInfo\Application;
use OCA\Libresign\Enum\ProductCode;
use OCA\Libresign\Exception\Quote\InvalidPurchaseIntentException;
use OCA\Libresign\Exception\Quote\OfferNotFoundException;
use OCA\Libresign\Exception\Quote\OfferUnavailableException;
use OCA\Libresign\Service\Offer\CanonicalOfferProvisioner;
use OCP\Exceptions\AppConfigTypeConflictException;
use OCP\IAppConfig;

/**
 * Which canonical Offer the customer-facing credit purchase journey sells.
 *
 * This is the single source of truth for that choice. It is not a pricing
 * authority: it only matters while `pricing_engine_authoritative` is on, and
 * changing it never touches that flag.
 *
 * Absent setting: the read falls back to the Standard Offer without writing
 * anything, so an unset instance behaves like the standard experience and an
 * administrator's later choice is never overwritten by a startup write.
 *
 * A stored value that is not a canonical code is not repaired or replaced; it
 * is reported as invalid so the purchase flow fails safely.
 */
class CreditPurchaseOfferSettings {
	public const CONFIG_KEY = 'credit_purchase_offer_code';

	public const STANDARD_OFFER_CODE = 'SIGN_DOCUMENT_STANDARD';
	public const DISCOUNTED_OFFER_CODE = 'SIGN_DOCUMENT_DISCOUNTED';
	public const CANONICAL_OFFER_CODES = [
		self::STANDARD_OFFER_CODE,
		self::DISCOUNTED_OFFER_CODE,
	];

	public function __construct(
		private IAppConfig $appConfig,
		private OfferResolver $offerResolver,
		private CanonicalOfferProvisioner $canonicalOffers,
	) {
	}

	public static function isCanonical(string $code): bool {
		return in_array($code, self::CANONICAL_OFFER_CODES, true);
	}

	/**
	 * The stored code, or the Standard Offer when nothing has been stored.
	 * The result may be a non-canonical string if the stored value is corrupt;
	 * callers must check isCanonical().
	 */
	public function getConfiguredCode(): string {
		try {
			$stored = trim($this->appConfig->getValueString(Application::APP_ID, self::CONFIG_KEY, ''));
		} catch (AppConfigTypeConflictException) {
			// Stored as another type: not a usable choice, and not silently replaced.
			return '';
		}

		return $stored === '' ? self::STANDARD_OFFER_CODE : $stored;
	}

	/**
	 * Validate and store the selection.
	 *
	 * Selecting a canonical Offer is an explicit request for it, so that one
	 * Offer (never the other) is provisioned first if it does not exist yet.
	 * Availability is then decided by the same resolver that quotes use, so a
	 * code that cannot be sold now cannot be selected.
	 *
	 * @throws InvalidArgumentException not a canonical Offer code
	 * @throws OfferNotFoundException the Offer does not exist
	 * @throws OfferUnavailableException not active, outside its window, or unpublished
	 * @throws InvalidPurchaseIntentException the Offer belongs to another Product
	 */
	public function select(string $code): void {
		if (!self::isCanonical($code)) {
			throw new InvalidArgumentException('Not a canonical credit purchase Offer');
		}

		$this->canonicalOffers->ensure($code);

		$this->offerResolver->resolve(PurchaseIntent::forInitiation(
			null,
			$code,
			null,
			ProductCode::SIGN_DOCUMENT->value,
			null,
		));

		try {
			$this->appConfig->setValueString(Application::APP_ID, self::CONFIG_KEY, $code);
		} catch (AppConfigTypeConflictException) {
			$this->appConfig->deleteKey(Application::APP_ID, self::CONFIG_KEY);
			$this->appConfig->setValueString(Application::APP_ID, self::CONFIG_KEY, $code);
		}
	}
}
