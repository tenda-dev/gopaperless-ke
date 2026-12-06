<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Controller;

use OCA\Libresign\AppInfo\Application;
use OCA\Libresign\Enum\PaymentMethod;
use OCA\Libresign\Enum\PaymentProvider;
use OCA\Libresign\Exception\Pricing\InvalidQuantityException;
use OCA\Libresign\Exception\Quote\QuoteException;
use OCA\Libresign\Service\Pricing\PurchaseIntent;
use OCA\Libresign\Service\Pricing\QuoteService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\CORS;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use OCP\AppFramework\Http\DataResponse;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * Prices a purchase before the customer commits. Side-effect free: no Payment
 * is created and nothing is reserved.
 */
class QuoteController extends AEnvironmentAwareController {
	public function __construct(
		IRequest $request,
		private QuoteService $quotes,
		private IUserSession $userSession,
		private LoggerInterface $logger,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/**
	 * Quote an Offer (offerId or offerCode) or a legacy product (productCode).
	 * Supplying paymentMethod, and a phoneNumber for mobile money, also
	 * previews the payment amount.
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[CORS]
	#[UserRateLimit(limit: 30, period: 60)]
	#[ApiRoute(
		verb: 'POST',
		url: '/api/{apiVersion}/payment/quote',
		requirements: ['apiVersion' => '(v1)']
	)]
	public function quote(
		?int $offerId = null,
		?string $offerCode = null,
		?string $productCode = null,
		?int $quantity = null,
		?string $paymentMethod = null,
		?string $phoneNumber = null,
		?string $provider = null,
	): DataResponse {
		if ($this->userSession->getUser() === null) {
			return new DataResponse(['success' => false, 'error' => 'Unauthorized'], Http::STATUS_UNAUTHORIZED);
		}

		try {
			$method = $paymentMethod === null ? null : PaymentMethod::tryFrom($paymentMethod);
			if ($paymentMethod !== null && $method === null) {
				return new DataResponse([
					'success' => false,
					'code' => 'INVALID_PURCHASE_INTENT',
					'error' => 'Please select valid payment method',
				], Http::STATUS_BAD_REQUEST);
			}

			$result = $this->quotes->quote(
				PurchaseIntent::forQuote($offerId, $offerCode, $productCode, $quantity),
				$method,
				$phoneNumber,
				$provider === null ? null : PaymentProvider::tryFrom($provider),
			);

			return new DataResponse(['success' => true] + $result->toArray(), Http::STATUS_OK);
		} catch (QuoteException $e) {
			return new DataResponse([
				'success' => false,
				'code' => $e->errorCode(),
				'error' => $e->getMessage(),
			], $e->httpStatus());
		} catch (InvalidQuantityException $e) {
			return new DataResponse([
				'success' => false,
				'code' => 'INVALID_QUANTITY',
				'error' => $e->getMessage(),
			], Http::STATUS_BAD_REQUEST);
		} catch (\Throwable $e) {
			$this->logger->error('Quote failed', ['exception' => $e]);

			return new DataResponse([
				'success' => false,
				'error' => 'Quote failed',
			], Http::STATUS_INTERNAL_SERVER_ERROR);
		}
	}
}
