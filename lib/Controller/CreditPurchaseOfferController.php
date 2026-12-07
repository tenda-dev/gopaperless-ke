<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Controller;

use OCA\Libresign\AppInfo\Application;
use OCA\Libresign\Exception\Quote\QuoteException;
use OCA\Libresign\Service\Pricing\CreditPurchaseOfferSettings;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PasswordConfirmationRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * Administrator choice of the Offer the customer-facing credit purchase
 * journey sells. It translates HTTP to CreditPurchaseOfferSettings, which owns
 * validation; it never touches the pricing-authority switch.
 *
 * Deliberately not #[NoAdminRequired]: the framework's admin gate is the
 * authorisation. The change alters what customers are charged, so it also
 * needs a recent password confirmation enforced on the server.
 */
class CreditPurchaseOfferController extends AEnvironmentAwareController {
	public function __construct(
		IRequest $request,
		private CreditPurchaseOfferSettings $settings,
		private IL10N $l10n,
		private IUserSession $userSession,
		private LoggerInterface $logger,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/**
	 * Select the Offer used for customer credit purchases.
	 *
	 * @param string|null $offerCode One of the canonical signing Offer codes
	 *
	 * 200: Selection saved
	 * 400: Missing or non-canonical code
	 * 409: The Offer cannot currently be sold
	 * 500: The Offer could not be provisioned or saved
	 */
	#[NoCSRFRequired]
	#[PasswordConfirmationRequired]
	#[ApiRoute(verb: 'POST', url: '/api/{apiVersion}/admin/pricing/credit-offer', requirements: ['apiVersion' => '(v1)'])]
	public function select(?string $offerCode = null): DataResponse {
		if ($offerCode === null || $offerCode === '') {
			return new DataResponse([
				'status' => 'error',
				'message' => $this->l10n->t('Specify which pricing model to use.'),
			], Http::STATUS_BAD_REQUEST);
		}

		// Checked here, not inferred from an exception: the Offer domain's own
		// validation errors are InvalidArgumentExceptions too.
		if (!CreditPurchaseOfferSettings::isCanonical($offerCode)) {
			return new DataResponse([
				'status' => 'error',
				'message' => $this->l10n->t('That is not a pricing model that can be selected.'),
			], Http::STATUS_BAD_REQUEST);
		}

		try {
			$this->settings->select($offerCode);
		} catch (QuoteException) {
			return new DataResponse([
				'status' => 'error',
				'message' => $this->l10n->t('That Offer cannot be selected right now. Make sure it exists, is active and has published terms.'),
			], Http::STATUS_CONFLICT);
		} catch (\Throwable $e) {
			$this->logger->error('[Pricing] credit_purchase_offer_code could not be saved', [
				'offerCode' => $offerCode,
				'exception' => $e::class,
				'error' => $e->getMessage(),
			]);
			return new DataResponse([
				'status' => 'error',
				'message' => $this->l10n->t('The pricing model could not be prepared. Check the Offer in Offer Management.'),
			], Http::STATUS_INTERNAL_SERVER_ERROR);
		}

		$this->logger->warning('[Pricing] credit_purchase_offer_code changed', [
			'offerCode' => $offerCode,
			'user' => $this->userSession->getUser()?->getUID(),
		]);

		return new DataResponse([
			'message' => $this->l10n->t('Credit purchase pricing saved'),
			'offerCode' => $offerCode,
		]);
	}
}
