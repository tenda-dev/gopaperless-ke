<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Tests\Unit\Controller;

use OCA\Libresign\Controller\QuoteController;
use OCA\Libresign\Enum\PaymentMethod;
use OCA\Libresign\Exception\Pricing\InvalidQuantityException;
use OCA\Libresign\Exception\Quote\OfferNotFoundException;
use OCA\Libresign\Service\Pricing\PurchaseIntent;
use OCA\Libresign\Service\Pricing\QuoteService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\LoggerInterface;

final class QuoteControllerTest extends \OCA\Libresign\Tests\Unit\TestCase {
	private QuoteService&MockObject $quotes;
	private IUserSession&MockObject $userSession;
	private QuoteController $controller;

	public function setUp(): void {
		parent::setUp();
		$this->quotes = $this->createMock(QuoteService::class);
		$this->userSession = $this->createMock(IUserSession::class);
		$this->controller = new QuoteController(
			$this->createMock(IRequest::class),
			$this->quotes,
			$this->userSession,
			$this->createMock(LoggerInterface::class),
		);
	}

	private function signedIn(): void {
		$this->userSession->method('getUser')->willReturn($this->createMock(IUser::class));
	}

	public function testAnonymousCallersAreRejectedBeforeAnyPricing(): void {
		$this->userSession->method('getUser')->willReturn(null);
		$this->quotes->expects($this->never())->method('quote');

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $this->controller->quote(offerId: 7)->getStatus());
	}

	public function testItIsSessionOnlyRateLimitedAndRoutedAtTheApprovedPath(): void {
		$method = new \ReflectionMethod(QuoteController::class, 'quote');
		$names = array_map(static fn (\ReflectionAttribute $a): string => $a->getName(), $method->getAttributes());

		$this->assertNotContains(PublicPage::class, $names);
		$this->assertContains(UserRateLimit::class, $names);
		$route = $method->getAttributes(ApiRoute::class)[0]->newInstance();
		$this->assertSame('POST', $route->getVerb());
		$this->assertSame('/api/{apiVersion}/payment/quote', $route->getUrl());
	}

	public function testPassesTheIntentAndMethodToTheService(): void {
		$this->signedIn();
		$this->quotes->expects($this->once())->method('quote')->with(
			$this->callback(static fn (PurchaseIntent $i) => $i->offerCode === 'PACK_50' && $i->quantity === 10 && $i->productCode === null),
			PaymentMethod::CARD,
			null,
			null,
		)->willThrowException(new OfferNotFoundException('Offer not found'));

		$this->controller->quote(offerCode: 'PACK_50', quantity: 10, paymentMethod: 'card');
	}

	public function testErrorsCarryTheirStableCodeAndStatus(): void {
		$this->signedIn();
		$this->quotes->method('quote')->willThrowException(new OfferNotFoundException('Offer not found'));

		$response = $this->controller->quote(offerId: 999);

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
		$this->assertSame(['success' => false, 'code' => 'OFFER_NOT_FOUND', 'error' => 'Offer not found'], $response->getData());
	}

	public function testBothOrNeitherIdentityIsMalformed(): void {
		$this->signedIn();
		$this->quotes->expects($this->never())->method('quote');

		foreach ([$this->controller->quote(offerId: 7, productCode: 'SIGN_CREDIT'), $this->controller->quote()] as $response) {
			$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
			$this->assertSame('INVALID_PURCHASE_INTENT', $response->getData()['code']);
		}
	}

	public function testAnInvalidQuantityIsABadRequest(): void {
		$this->signedIn();
		$this->quotes->method('quote')->willThrowException(new InvalidQuantityException('Quantity must be between 5 and 100'));

		$response = $this->controller->quote(offerId: 7, quantity: 3);

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame('INVALID_QUANTITY', $response->getData()['code']);
	}

	public function testAnUnknownPaymentMethodIsRejected(): void {
		$this->signedIn();
		$this->quotes->expects($this->never())->method('quote');

		$this->assertSame(Http::STATUS_BAD_REQUEST, $this->controller->quote(offerId: 7, paymentMethod: 'cheque')->getStatus());
	}

	public function testUnexpectedFailuresDoNotLeakDetails(): void {
		$this->signedIn();
		$this->quotes->method('quote')->willThrowException(new \RuntimeException('SQLSTATE secret detail'));

		$response = $this->controller->quote(offerId: 7);

		$this->assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $response->getStatus());
		$this->assertSame('Quote failed', $response->getData()['error']);
	}
}
