<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Tests\Unit\Service\Pricing;

use OCA\Libresign\Db\OfferMapper;
use OCA\Libresign\Db\OfferVersionMapper;
use OCA\Libresign\Db\Product;
use OCA\Libresign\Enum\PaymentCapability;
use OCA\Libresign\Enum\PaymentFlowMode;
use OCA\Libresign\Enum\PaymentMethod;
use OCA\Libresign\Enum\PaymentProvider;
use OCA\Libresign\Enum\ResolutionConfidence;
use OCA\Libresign\Service\Offer\CanonicalOfferProvisioner;
use OCA\Libresign\Service\Payment\AmountResolver;
use OCA\Libresign\Service\Payment\DTO\AutoChargeDTO;
use OCA\Libresign\Service\Payment\DTO\FxEngineResultDTO;
use OCA\Libresign\Service\Payment\DTO\MnoRoutingResultDTO;
use OCA\Libresign\Service\Payment\DTO\PaymentCountryContextDTO;
use OCA\Libresign\Service\Payment\DTO\PaymentRoutingResultDTO;
use OCA\Libresign\Service\Payment\DTO\PhoneMnoIdentityDTO;
use OCA\Libresign\Service\Payment\FxEngineService;
use OCA\Libresign\Service\Payment\PaymentRoutingService;
use OCA\Libresign\Service\Payment\ProviderAmountNormaliser;
use OCA\Libresign\Service\Pricing\ImplicitOfferResolver;
use OCA\Libresign\Service\Pricing\OfferResolver;
use OCA\Libresign\Service\Pricing\PricingEngine;
use OCA\Libresign\Service\Pricing\PurchaseIntent;
use OCA\Libresign\Service\Pricing\QuoteService;
use OCA\Libresign\Service\Pricing\QuoteTokenService;
use OCA\Libresign\Service\Product\ProductService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;
use OCP\IConfig;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\LoggerInterface;

final class QuoteServiceTest extends \OCA\Libresign\Tests\Unit\TestCase {
	use OfferFixtures;

	private PaymentRoutingService&MockObject $routing;
	private FxEngineService&MockObject $fx;
	private ProductService&MockObject $products;
	private QuoteTokenService $tokens;
	private QuoteService $service;
	private CanonicalOfferProvisioner&\PHPUnit\Framework\MockObject\MockObject $canonical;

	public function setUp(): void {
		parent::setUp();
		$offers = $this->createMock(OfferMapper::class);
		$offers->method('findById')->willReturn($this->activeOffer(102));
		$versions = $this->createMock(OfferVersionMapper::class);
		$versions->method('findById')->willReturn($this->flexibleVersion(102));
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
		$this->tokens = new QuoteTokenService($config, $appConfig, $time);

		$this->service = new QuoteService(
			new OfferResolver($offers, $versions, $time),
			$this->canonical = $this->createMock(CanonicalOfferProvisioner::class),
			new ImplicitOfferResolver($this->products),
			new PricingEngine(new AmountResolver(), $time),
			$this->tokens,
			$this->routing,
			$this->fx,
			new ProviderAmountNormaliser(new AmountResolver()),
			new AmountResolver(),
			$this->createMock(LoggerInterface::class),
		);
	}

	public function testOfferQuoteWithoutARouteReturnsPricingAndAToken(): void {
		$result = $this->service->quote(PurchaseIntent::forQuote(7, null, null, 10), null, null, null);

		$this->assertSame(80000, $result->pricing->finalAmount);
		$this->assertNull($result->quote);
		$payload = $this->tokens->verify($result->token?->token);
		$this->assertSame([102, 10, 80000, null, null], [$payload->offerVersionId, $payload->quantity, $payload->finalAmount, $payload->displayCurrency, $payload->displayAmount]);
		$array = $result->toArray();
		$this->assertSame(['id' => 7, 'code' => 'PACK_50', 'quantityModel' => 'FLEXIBLE', 'minQuantity' => 5, 'maxQuantity' => 100, 'quantityStep' => 5], $array['offer']);
		$this->assertNull($array['quote']);
	}

	public function testAnExplicitCanonicalOfferCodeProvisionsThatOneOfferBeforeResolving(): void {
		$this->canonical->expects($this->once())->method('ensure')->with('SIGN_DOCUMENT_DISCOUNTED');

		try {
			$this->service->quote(PurchaseIntent::forQuote(null, 'SIGN_DOCUMENT_DISCOUNTED', null, 10), null, null, null);
		} catch (\OCA\Libresign\Exception\Quote\QuoteException) {
			// Resolution outcome is the resolver's concern; only the provisioning call is asserted.
		}
	}

	public function testANonCanonicalOfferIdentityNeverProvisions(): void {
		$this->canonical->expects($this->never())->method('ensure');

		$this->service->quote(PurchaseIntent::forQuote(7, null, null, 10), null, null, null);
		try {
			$this->service->quote(PurchaseIntent::forQuote(null, 'PACK_50', null, 10), null, null, null);
		} catch (\OCA\Libresign\Exception\Quote\QuoteException) {
		}
	}

	public function testAProductOnlyQuoteNeverProvisions(): void {
		$this->canonical->expects($this->never())->method('ensure');
		$product = new Product();
		$product->setCode('SIGN_DOCUMENT');
		$product->setAmount(10000);
		$product->setCurrency('KES');
		$product->setUses(1);
		$this->products->method('getDefaultByCode')->willReturn($product);

		$result = $this->service->quote(PurchaseIntent::forQuote(null, null, 'SIGN_DOCUMENT', 3), null, null, null);

		$this->assertNull($result->token);
	}

	public function testQuantityDefaultsToTheOffersMinimum(): void {
		$result = $this->service->quote(PurchaseIntent::forQuote(7, null, null, null), null, null, null);

		$this->assertSame(5, $result->pricing->quantity);
	}

	public function testLegacyQuoteHasNoTokenAndNoOffer(): void {
		$product = new Product();
		$product->setCode('SIGN_CREDIT');
		$product->setAmount(8000);
		$product->setCurrency('KES');
		$product->setUses(2);
		$this->products->method('getDefaultByCode')->willReturn($product);

		$result = $this->service->quote(PurchaseIntent::forQuote(null, null, 'SIGN_CREDIT', 3), null, null, null);

		$this->assertSame([24000, 6], [$result->pricing->finalAmount, $result->pricing->resolvedBenefitUses]);
		$this->assertNull($result->token);
		$this->assertNull($result->offer);
		$this->assertNull($result->toArray()['quoteToken']);
	}

	public function testCardPreviewUsesTheSourceCurrencyAndIsBoundIntoTheToken(): void {
		$this->routing->method('resolveCard')->willReturn($this->route(PaymentProvider::DPO, PaymentCapability::CARD));
		$this->fx->expects($this->never())->method('convert');
		$this->fx->method('identityResult')->with(80000)->willReturn($this->fxResult(80000, 'KES'));

		$result = $this->service->quote(PurchaseIntent::forQuote(7, null, null, 10), PaymentMethod::CARD, null, null);

		$this->assertSame(['dpo', 'card', 'KES', 80000, 'KES 800.00'], [
			$result->quote->provider->value, $result->quote->capability->value, $result->quote->displayCurrency,
			$result->quote->displayAmount, $result->quote->displayAmountFormatted,
		]);
		$payload = $this->tokens->verify($result->token?->token);
		$this->assertSame(['KES', 80000], [$payload->displayCurrency, $payload->displayAmount]);
	}

	public function testDarajaChargesKesWhateverTheCountryCurrency(): void {
		$this->routing->method('resolveMobileMoney')->willReturn($this->routed(PaymentProvider::DARAJA, 'KES'));
		$this->fx->expects($this->once())->method('convert')->with(80000, 'KES')->willReturn($this->fxResult(80000, 'KES'));

		$result = $this->service->quote(PurchaseIntent::forQuote(7, null, null, 10), PaymentMethod::MOBILE, '+254711000000', null);

		$this->assertSame(800, $result->quote->providerNormalisedAmount);
	}

	public function testOtherMobileMoneyChargesTheCountryCurrency(): void {
		$this->routing->method('resolveMobileMoney')->willReturn($this->routed(PaymentProvider::DPO, 'UGX'));
		$this->fx->expects($this->once())->method('convert')->with(80000, 'UGX')->willReturn($this->fxResult(2304000, 'UGX'));

		$result = $this->service->quote(PurchaseIntent::forQuote(7, null, null, 10), PaymentMethod::MOBILE, '+256700000000', null);

		$this->assertSame(['UGX', 2304000, 'UGX 2,304,000'], [$result->quote->displayCurrency, $result->quote->displayAmount, $result->quote->displayAmountFormatted]);
		// UGX has no minor unit, so the provider amount is the same number.
		$this->assertEquals(2304000, $result->quote->providerNormalisedAmount);
	}

	public function testMobileWithoutAPhoneNumberYetHasNoQuoteButStillPrices(): void {
		$this->routing->expects($this->never())->method('resolveMobileMoney');

		$result = $this->service->quote(PurchaseIntent::forQuote(7, null, null, 10), PaymentMethod::MOBILE, null, null);

		$this->assertNull($result->quote);
		$this->assertSame(80000, $result->pricing->finalAmount);
		$this->assertNotNull($result->token);
	}

	public function testAnUnresolvableRouteYieldsNoQuoteAndInventsNoRate(): void {
		$this->routing->method('resolveMobileMoney')->willThrowException(new \RuntimeException('Unable to resolve phone number'));
		$this->fx->expects($this->never())->method('convert');

		$result = $this->service->quote(PurchaseIntent::forQuote(7, null, null, 10), PaymentMethod::MOBILE, '123', null);

		$this->assertNull($result->quote);
		$this->assertSame(80000, $result->pricing->finalAmount);
	}

	public function testAFailedRateLookupYieldsNoQuote(): void {
		$this->routing->method('resolveMobileMoney')->willReturn($this->routed(PaymentProvider::DPO, 'XXX'));
		$this->fx->method('convert')->willThrowException(new \RuntimeException('Unsupported currency: XXX'));

		$this->assertNull($this->service->quote(PurchaseIntent::forQuote(7, null, null, 10), PaymentMethod::MOBILE, '+1', null)->quote);
	}

	private function fxResult(int $amount, string $currency): FxEngineResultDTO {
		return new FxEngineResultDTO($amount, $currency, 1.0, 'test', new \DateTimeImmutable('2026-12-06T10:00:00+00:00'));
	}

	private function route(PaymentProvider $provider, PaymentCapability $capability): MnoRoutingResultDTO {
		return new MnoRoutingResultDTO(
			capability: $capability,
			preferredProvider: $provider,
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
		);
	}

	private function routed(PaymentProvider $provider, string $countryCurrency): PaymentRoutingResultDTO {
		return new PaymentRoutingResultDTO(
			identity: new PhoneMnoIdentityDTO(
				valid: true,
				e164: '+254711000000',
				national: '0711000000',
				region: 'KE',
				country: 'KE',
				mno: 'safaricom',
				carrierHint: 'Safaricom',
				confidence: ResolutionConfidence::HIGH,
				source: \OCA\Libresign\Enum\PhoneMnoResolutionSource::DETECTION,
				verified: true,
			),
			route: $this->route($provider, PaymentCapability::MOBILE_MONEY),
			countryContext: new PaymentCountryContextDTO('KE', 'kenya', $countryCurrency, null, false),
			providerOverride: null,
			providerMnoKey: null,
			autoCharge: new AutoChargeDTO(enabled: false),
		);
	}
}
