<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Tests\Unit\Service\Pricing;

use OCA\Libresign\Db\Offer;
use OCA\Libresign\Db\OfferMapper;
use OCA\Libresign\Db\OfferVersion;
use OCA\Libresign\Db\OfferVersionMapper;
use OCA\Libresign\Db\Product;
use OCA\Libresign\Enum\Offer\OfferStatus;
use OCA\Libresign\Enum\PaymentCapability;
use OCA\Libresign\Enum\PaymentFlowMode;
use OCA\Libresign\Enum\PaymentMethod;
use OCA\Libresign\Enum\PaymentProvider;
use OCA\Libresign\Enum\PaymentPurpose;
use OCA\Libresign\Enum\ResolutionConfidence;
use OCA\Libresign\Exception\Quote\OfferUnavailableException;
use OCA\Libresign\Exception\Quote\QuoteChangedException;
use OCA\Libresign\Exception\Quote\QuoteExpiredException;
use OCA\Libresign\Service\Offer\CanonicalOfferProvisioner;
use OCA\Libresign\Service\Payment\AmountResolver;
use OCA\Libresign\Service\Payment\DTO\FxEngineResultDTO;
use OCA\Libresign\Service\Payment\DTO\MnoRoutingResultDTO;
use OCA\Libresign\Service\Payment\DTO\StartPaymentDTO;
use OCA\Libresign\Service\Payment\FxEngineService;
use OCA\Libresign\Service\Payment\PaymentRoutingService;
use OCA\Libresign\Service\Payment\ProviderAmountNormaliser;
use OCA\Libresign\Service\Pricing\ImplicitOfferResolver;
use OCA\Libresign\Service\Pricing\OfferResolver;
use OCA\Libresign\Service\Pricing\PricingEngine;
use OCA\Libresign\Service\Pricing\PurchaseIntent;
use OCA\Libresign\Service\Pricing\PricingParityService;
use OCA\Libresign\Service\Pricing\QuoteEnforcementService;
use OCA\Libresign\Service\Pricing\QuoteService;
use OCA\Libresign\Service\Pricing\QuoteTokenService;
use OCA\Libresign\Service\Product\ProductService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;
use OCP\IConfig;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\LoggerInterface;

/**
 * The customer journey across both halves of the commercial contract: what
 * /payment/quote shows and signs, and what /payment/start then enforces. The
 * real quote, token, pricing and enforcement services run together; only the
 * persistence, routing and FX edges are faked.
 */
final class CommercialLifecycleTest extends \OCA\Libresign\Tests\Unit\TestCase {
	use OfferFixtures;

	private PaymentRoutingService&MockObject $routing;
	private FxEngineService&MockObject $fx;
	private ProductService&MockObject $products;
	private QuoteService $quotes;
	private QuoteEnforcementService $enforcement;
	private Offer $offer;
	/** @var array<int, OfferVersion> */
	private array $stored = [];

	public function setUp(): void {
		parent::setUp();
		$this->offer = $this->activeOffer();
		$this->publish($this->fixedVersion());

		$offers = $this->createMock(OfferMapper::class);
		$offers->method('findById')->willReturnCallback(fn () => $this->offer);
		$offers->method('findByCode')->willReturnCallback(fn () => $this->offer);
		$versions = $this->createMock(OfferVersionMapper::class);
		$versions->method('findById')->willReturnCallback(fn (int $id) => $this->stored[$id] ?? null);

		$time = $this->createMock(ITimeFactory::class);
		$time->method('getTime')->willReturn(1796000000);
		$time->method('getDateTime')->willReturn(new \DateTime('2026-12-06 10:00:00', new \DateTimeZone('UTC')));
		$config = $this->createMock(IConfig::class);
		$config->method('getSystemValueString')->willReturn('instance-secret');
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueInt')->willReturn(120);

		$this->routing = $this->createMock(PaymentRoutingService::class);
		$this->fx = $this->createMock(FxEngineService::class);
		$this->products = $this->createMock(ProductService::class);
		$tokens = new QuoteTokenService($config, $appConfig, $time);
		$engine = new PricingEngine(new AmountResolver(), $time);
		$resolver = new OfferResolver($offers, $versions, $time);
		$logger = $this->createMock(LoggerInterface::class);

		$this->quotes = new QuoteService(
			$resolver,
			$this->createMock(CanonicalOfferProvisioner::class),
			new ImplicitOfferResolver($this->products),
			$engine,
			$tokens,
			$this->routing,
			$this->fx,
			new ProviderAmountNormaliser(new AmountResolver()),
			new AmountResolver(),
			$logger,
		);
		// The lifecycle is exercised with Offer charging authorised; the OFF state
		// is covered by QuoteEnforcementServiceTest and PaymentInitiationServiceTest.
		$parity = $this->createMock(PricingParityService::class);
		$parity->method('isEngineAuthoritative')->willReturn(true);
		$this->enforcement = new QuoteEnforcementService($resolver, $engine, $tokens, $parity, $logger);

		$this->routing->method('resolveCard')->willReturn(new MnoRoutingResultDTO(
			capability: PaymentCapability::CARD,
			preferredProvider: PaymentProvider::DPO,
			mnoKey: null,
			mode: PaymentFlowMode::INSTRUCTIONS,
			currency: null,
			altCurrency: null,
			minAmount: null,
			maxAmount: null,
			supportsDecimals: null,
			confidence: ResolutionConfidence::HIGH,
			notes: null,
			country: null,
			region: null,
		));
		$this->fx->method('identityResult')->willReturnCallback(fn (int $amount) => $this->fxResult($amount, 'KES'));
	}

	private function publish(OfferVersion $version): void {
		$this->stored[$version->getId()] = $version;
		$this->offer->setCurrentVersionId($version->getId());
	}

	private function fxResult(int $amount, string $currency): FxEngineResultDTO {
		return new FxEngineResultDTO($amount, $currency, 1.0, 'test', new \DateTimeImmutable('2026-12-06T10:00:00+00:00'));
	}

	private function start(?string $token, int $quantity = 50): StartPaymentDTO {
		return new StartPaymentDTO(
			userEmail: 'u@example.com',
			signUuid: null,
			signRequestId: null,
			purpose: PaymentPurpose::CREDIT_PURCHASE,
			redirectUrl: null,
			userId: 'user-1',
			provider: null,
			productCode: '',
			paymentMethod: PaymentMethod::CARD,
			quantity: $quantity,
			offerId: 7,
			quoteToken: $token,
		);
	}

	private function quoteForCard(): array {
		$result = $this->quotes->quote(PurchaseIntent::forQuote(7, null, null, 50), PaymentMethod::CARD, null, null);

		return [$result, $result->token?->token];
	}

	public function testWhatWasQuotedIsWhatStartAuthorises(): void {
		[$result, $token] = $this->quoteForCard();

		$purchase = $this->enforcement->authorise($this->start($token));
		$this->enforcement->assertRouteUnchanged($purchase, $this->fxResult(360000, 'KES'));

		$this->assertSame(360000, $result->pricing->finalAmount);
		$this->assertSame($result->pricing->finalAmount, $purchase->pricing->finalAmount);
		$this->assertSame($result->pricing->resolvedBenefitUses, $purchase->pricing->resolvedBenefitUses);
		$this->assertSame(101, $purchase->pricing->offerVersionId);
	}

	public function testRepublishingAfterTheQuoteForcesReconfirmationAndNeverChargesTheOldTerms(): void {
		[, $token] = $this->quoteForCard();
		$republished = $this->fixedVersion(id: 103, version: 2, rule: '{"type":"percent","percentBps":2000}');
		$republished->setDiscountAmount(80000);
		$this->publish($republished);

		$this->expectException(QuoteChangedException::class);
		$this->enforcement->authorise($this->start($token));
	}

	public function testAMovedExchangeRateBetweenQuoteAndLockForcesReconfirmation(): void {
		$result = $this->quotes->quote(PurchaseIntent::forQuote(7, null, null, 50), PaymentMethod::CARD, null, null);
		// Same terms, but the amount locked at start no longer matches what was shown.
		$purchase = $this->enforcement->authorise($this->start($result->token?->token));

		$this->expectException(QuoteChangedException::class);
		$this->enforcement->assertRouteUnchanged($purchase, $this->fxResult(361000, 'KES'));
	}

	public function testRetiringTheOfferAfterTheQuoteBlocksThePurchase(): void {
		[, $token] = $this->quoteForCard();
		$this->offer->setStatusEnum(OfferStatus::RETIRED);

		$this->expectException(OfferUnavailableException::class);
		$this->enforcement->authorise($this->start($token));
	}

	public function testAQuoteForOneQuantityCannotBeReplayedForAnother(): void {
		[, $token] = $this->quoteForCard();

		$this->expectException(QuoteExpiredException::class);
		$this->enforcement->authorise($this->start($token, 60));
	}

	public function testDroppingToTheLegacyProductNeverUndercutsTheOffer(): void {
		$product = new Product();
		$product->setCode('SIGN_CREDIT');
		$product->setAmount(8000);
		$product->setCurrency('KES');
		$product->setUses(3);
		$this->products->method('getDefaultByCode')->willReturn($product);
		[$offerQuote] = $this->quoteForCard();

		$legacy = $this->quotes->quote(PurchaseIntent::forQuote(null, null, 'SIGN_CREDIT', 50), null, null, null);

		$this->assertNull($legacy->token);
		$this->assertGreaterThanOrEqual($offerQuote->pricing->finalAmount, $legacy->pricing->finalAmount);
		$this->assertSame($legacy->pricing->baseAmount, $legacy->pricing->finalAmount);
	}
}
