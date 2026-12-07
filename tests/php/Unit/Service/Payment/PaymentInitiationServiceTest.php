<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Tests\Unit\Service\Payment;

use OCA\Libresign\Db\Payment;
use OCA\Libresign\Db\Product;
use OCA\Libresign\Enum\Offer\OfferType;
use OCA\Libresign\Enum\PaymentCapability;
use OCA\Libresign\Enum\PaymentFlowMode;
use OCA\Libresign\Enum\PaymentMethod;
use OCA\Libresign\Enum\PaymentProvider;
use OCA\Libresign\Enum\PaymentPurpose;
use OCA\Libresign\Enum\PaymentStatus;
use OCA\Libresign\Enum\ResolutionConfidence;
use OCA\Libresign\Exception\Quote\QuoteChangedException;
use OCA\Libresign\Service\Payment\CardService;
use OCA\Libresign\Service\Payment\DTO\AutoChargeDTO;
use OCA\Libresign\Service\Payment\DTO\ExistingPaymentResultDTO;
use OCA\Libresign\Service\Payment\DTO\FxEngineResultDTO;
use OCA\Libresign\Service\Payment\DTO\MnoRoutingResultDTO;
use OCA\Libresign\Service\Payment\DTO\PaymentMetadataDTO;
use OCA\Libresign\Service\Payment\DTO\PricingDTO;
use OCA\Libresign\Service\Payment\DTO\ProviderPayloadDTO;
use OCA\Libresign\Service\Payment\DTO\SelectedMnoDTO;
use OCA\Libresign\Service\Payment\DTO\SelectionDTO;
use OCA\Libresign\Service\Payment\DTO\StartPaymentDTO;
use OCA\Libresign\Service\Payment\DTO\SuggestedMnoDTO;
use OCA\Libresign\Service\Payment\FxEngineService;
use OCA\Libresign\Service\Payment\MobileMoneyService;
use OCA\Libresign\Service\Payment\PaymentDateTimeHelper;
use OCA\Libresign\Service\Payment\PaymentFactory;
use OCA\Libresign\Service\Payment\PaymentInitiationService;
use OCA\Libresign\Service\Payment\PaymentLifecycleService;
use OCA\Libresign\Service\Payment\PaymentRepository;
use OCA\Libresign\Service\Payment\PaymentResponseFactory;
use OCA\Libresign\Service\Payment\PaymentRoutingService;
use OCA\Libresign\Service\Payment\ProviderAmountNormaliser;
use OCA\Libresign\Exception\Quote\OfferPurchasesDisabledException;
use OCA\Libresign\Service\Pricing\OfferPurchase;
use OCA\Libresign\Service\Pricing\PricingParityService;
use OCA\Libresign\Service\Pricing\QuoteEnforcementService;
use OCA\Libresign\Service\Pricing\QuoteTokenPayload;
use OCA\Libresign\Service\Product\ProductService;
use OCA\Libresign\Tests\Unit\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\LoggerInterface;

/**
 * Integration-style coverage of the stale sponsorship-pointer scenario in the
 * real startPayment() reuse path: an abandoned pending CARD credit purchase
 * holds context.sponsorshipWorkflow.fileUuid = A, and a later generic CARD
 * credit purchase (no pointer) reuses it. The reuse must strip the stale
 * pointer from the persisted metadata, reuse (not expire/recreate) the payment,
 * and leave every provider/financial identifier untouched.
 */
final class PaymentInitiationServiceTest extends TestCase {
	private PaymentRepository&MockObject $paymentRepository;
	private PaymentResponseFactory&MockObject $responseFactory;
	private PaymentLifecycleService&MockObject $lifecycleService;
	private PaymentRoutingService&MockObject $routingService;
	private LoggerInterface&MockObject $logger;
	private PaymentFactory&MockObject $paymentFactory;
	private ProductService&MockObject $productService;
	private FxEngineService&MockObject $fxEngineService;
	private PricingParityService&MockObject $pricingParity;
	private QuoteEnforcementService&MockObject $quoteEnforcement;
	private PaymentInitiationService $service;

	public function setUp(): void {
		parent::setUp();
		$this->paymentRepository = $this->createMock(PaymentRepository::class);
		$this->responseFactory = $this->createMock(PaymentResponseFactory::class);
		$this->lifecycleService = $this->createMock(PaymentLifecycleService::class);
		$this->routingService = $this->createMock(PaymentRoutingService::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->paymentFactory = $this->createMock(PaymentFactory::class);
		$this->productService = $this->createMock(ProductService::class);
		$this->fxEngineService = $this->createMock(FxEngineService::class);
		$this->pricingParity = $this->createMock(PricingParityService::class);
		$this->quoteEnforcement = $this->createMock(QuoteEnforcementService::class);

		$this->service = new PaymentInitiationService(
			$this->paymentRepository,
			$this->paymentFactory,
			$this->responseFactory,
			$this->lifecycleService,
			$this->createMock(MobileMoneyService::class),
			$this->createMock(CardService::class),
			$this->routingService,
			$this->fxEngineService,
			$this->createMock(ProviderAmountNormaliser::class),
			$this->productService,
			$this->pricingParity,
			$this->quoteEnforcement,
			$this->createMock(PaymentDateTimeHelper::class),
			$this->logger,
		);
	}

	private function cardRoute(): MnoRoutingResultDTO {
		return new MnoRoutingResultDTO(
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
		);
	}

	private function pendingCardCreditPurchaseWithPointer(string $fileUuid): Payment {
		$meta = (new PaymentMetadataDTO(
			updatedAt: null,
			preferredProvider: 'dpo',
			executedProvider: 'dpo',
			flow: 'redirect',
			method: 'card',
			redirectUrl: 'https://app.example.com/f/payment/return',
			selected: SelectedMnoDTO::fromArray([]),
			suggested: SuggestedMnoDTO::fromArray([]),
			selection: SelectionDTO::fromArray([]),
			autoCharge: AutoChargeDTO::fromArray([]),
			confidence: null,
			alreadyCharged: false,
			instructions: null,
			providerExecutionState: null,
			providerPayload: ProviderPayloadDTO::fromArray([]),
			context: [],
			providerError: null,
			returnUrl: 'https://app.example.com/f/request',
		))->withSponsorshipWorkflowFileUuid($fileUuid);

		$payment = new Payment();
		$payment->setUserId('user-1');
		$payment->setProvider('dpo');
		$payment->setProviderReference('dpo-ref-123');
		$payment->setPaymentAttemptId('attempt-1');
		$payment->setAmount(1000);
		$payment->setProductCode('SIGN_CREDIT');
		$payment->setPaymentStatus(PaymentStatus::PENDING);
		$payment->setPaymentPurpose(PaymentPurpose::CREDIT_PURCHASE);
		$payment->setProviderMetadataObject($meta);
		return $payment;
	}

	private function genericCardCreditPurchaseDto(): StartPaymentDTO {
		return new StartPaymentDTO(
			userEmail: 'user@example.com',
			signUuid: null,
			signRequestId: null,
			purpose: PaymentPurpose::CREDIT_PURCHASE,
			redirectUrl: 'https://app.example.com/f/payment/return',
			userId: 'user-1',
			provider: null,
			productCode: 'SIGN_CREDIT',
			paymentMethod: PaymentMethod::CARD,
			quantity: 1,
			callbackUrl: null,
			paymentAttemptId: null,
			phoneNumber: null,
			returnUrl: 'https://app.example.com/f/request',
			sponsorshipWorkflowFileUuid: null,
		);
	}

	public function testReuseClearsStalePointerWithoutExpiringOrChangingIdentifiers(): void {
		$pending = $this->pendingCardCreditPurchaseWithPointer('file-A');

		$this->routingService->method('resolveCard')->willReturn($this->cardRoute());
		$this->paymentRepository->method('findLatestPendingCreditPurchaseByUserId')
			->with('user-1', 'SIGN_CREDIT')
			->willReturn($pending);
		$this->lifecycleService->method('hasPaymentExpired')->willReturn(false);
		$this->lifecycleService->method('isPendingStaleForRetry')->willReturn(false);

		// The payment must be reused, never expired/recreated.
		$this->lifecycleService->expects($this->never())->method('expirePayment');

		// Metadata is persisted with the stale pointer removed; identifiers intact.
		$this->paymentRepository->expects($this->once())
			->method('update')
			->with($this->callback(function (Payment $p): bool {
				return $p->getProviderMetadataObject()->getSponsorshipWorkflowFileUuid() === null
					&& $p->getProviderReference() === 'dpo-ref-123'
					&& $p->getPaymentAttemptId() === 'attempt-1'
					&& $p->getAmount() === 1000
					&& $p->getPaymentStatus() === PaymentStatus::PENDING;
			}));

		$expected = $this->createMock(ExistingPaymentResultDTO::class);
		$this->responseFactory->expects($this->once())
			->method('buildExistingPaymentResponse')
			->with($pending)
			->willReturn($expected);

		$result = $this->service->startPayment($this->genericCardCreditPurchaseDto());

		self::assertSame($expected, $result);
		self::assertNull($pending->getProviderMetadataObject()->getSponsorshipWorkflowFileUuid());
	}

	/**
	 * Drive startPayment() to the point where the Payment is created and return
	 * what the factory was asked to persist. The factory throws a sentinel so
	 * nothing after the charge terms is exercised.
	 *
	 * @return array{amountMinor: int, unitAmount: int, uses: int, currency: string, pricing: ?PricingDTO, fxAmount: int}
	 */
	private function chargeTermsFor(?PricingDTO $pricing, bool $authoritative): array {
		$this->routingService->method('resolveCard')->willReturn($this->cardRoute());
		$this->paymentRepository->method('findLatestPendingCreditPurchaseByUserId')->willReturn(null);
		$this->paymentRepository->method('findByAttemptId')->willReturn(null);
		$this->productService->method('getDefaultByCode')->willReturn($this->product(8000, 2));
		$this->pricingParity->method('resolveLegacyPurchase')->willReturn($pricing);
		$this->pricingParity->method('isEngineAuthoritative')->willReturn($authoritative);

		$fxAmount = null;
		$this->fxEngineService->method('identityResult')->willReturnCallback(
			function (int $amount) use (&$fxAmount): FxEngineResultDTO {
				$fxAmount = $amount;
				return new FxEngineResultDTO($amount, 'KES', 1.0, 'identity', new \DateTimeImmutable('2026-12-06T10:00:00+00:00'));
			},
		);

		$captured = null;
		$this->paymentFactory->method('createPayment')->willReturnCallback(
			function (...$args) use (&$captured): never {
				$captured = $args;
				throw new \RuntimeException('stop after createPayment');
			},
		);

		$dto = $this->genericCardCreditPurchaseDto();
		$dto->quantity = 3;
		$dto->paymentAttemptId = 'attempt-test';

		try {
			$this->service->startPayment($dto);
			self::fail('createPayment should have been reached');
		} catch (\RuntimeException $e) {
			self::assertSame('stop after createPayment', $e->getMessage());
		}

		return [
			'amountMinor' => $captured[3],
			'unitAmount' => $captured[4],
			'uses' => $captured[5],
			'currency' => $captured[6],
			'pricing' => $captured[9] ?? null,
			'fxAmount' => $fxAmount,
		];
	}

	public function testLegacyNumbersStayTheChargeWhileTheEngineIsNotAuthoritative(): void {
		// A deliberately different engine result proves it is not what is charged.
		$engine = $this->pricing(finalAmount: 99999, uses: 99);

		$terms = $this->chargeTermsFor($engine, false);

		self::assertSame(24000, $terms['amountMinor']);
		self::assertSame(8000, $terms['unitAmount']);
		self::assertSame(6, $terms['uses']);
		self::assertSame('KES', $terms['currency']);
		self::assertSame(24000, $terms['fxAmount'], 'FX must be fed the legacy amount');
		self::assertSame($engine, $terms['pricing'], 'the snapshot source is still handed to the factory');
	}

	public function testDivergedParityLeavesLegacyChargeAndNoSnapshotSource(): void {
		$terms = $this->chargeTermsFor(null, false);

		self::assertSame([24000, 8000, 6], [$terms['amountMinor'], $terms['unitAmount'], $terms['uses']]);
		self::assertNull($terms['pricing']);
	}

	public function testAuthoritativeEngineSuppliesTheChargeTerms(): void {
		$engine = $this->pricing(finalAmount: 21600, uses: 6, discount: 2400);

		$terms = $this->chargeTermsFor($engine, true);

		self::assertSame(21600, $terms['amountMinor']);
		self::assertSame(21600, $terms['fxAmount']);
		self::assertSame(6, $terms['uses']);
		self::assertSame($engine, $terms['pricing']);
	}

	private function offerPricing(): PricingDTO {
		return new PricingDTO(
			7, 101, 'PACK_50', 1, OfferType::FIXED, 'SIGN_CREDIT', 50,
			8000, 400000, 40000, 360000, 'KES',
			'', '', '', '', 40000, '', 150, new \DateTimeImmutable('2026-12-06T10:00:00+00:00'),
		);
	}

	private function offerPurchase(): OfferPurchase {
		return new OfferPurchase(
			$this->offerPricing(),
			new QuoteTokenPayload(101, 50, 400000, 40000, 360000, 'KES', null, null, 150, '2026-12-06T10:00:00+00:00', 1796000120),
		);
	}

	private function offerDto(): StartPaymentDTO {
		$dto = $this->genericCardCreditPurchaseDto();
		$dto->productCode = '';
		$dto->quantity = 50;
		$dto->offerId = 7;
		$dto->quoteToken = 'token';
		$dto->paymentAttemptId = 'attempt-offer';
		return $dto;
	}

	public function testAnOfferPurchaseChargesTheReResolvedOfferTerms(): void {
		$this->quoteEnforcement->expects($this->once())->method('authorise')->willReturn($this->offerPurchase());
		$this->routingService->method('resolveCard')->willReturn($this->cardRoute());
		$this->paymentRepository->method('findLatestPendingCreditPurchaseByUserId')->with('user-1', 'SIGN_CREDIT')->willReturn(null);
		$this->paymentRepository->method('findByAttemptId')->willReturn(null);
		$this->fxEngineService->method('identityResult')->with(360000)
			->willReturn(new FxEngineResultDTO(360000, 'KES', 1.0, 'identity', new \DateTimeImmutable('2026-12-06T10:00:00+00:00')));

		// No legacy calculation or parity check exists for an Offer purchase.
		$this->productService->expects($this->never())->method('getDefaultByCode');
		$this->pricingParity->expects($this->never())->method('resolveLegacyPurchase');
		$this->quoteEnforcement->expects($this->once())->method('assertRouteUnchanged');

		$captured = null;
		$this->paymentFactory->method('createPayment')->willReturnCallback(
			function (...$args) use (&$captured): never {
				$captured = $args;
				throw new \RuntimeException('stop after createPayment');
			},
		);

		$dto = $this->offerDto();
		try {
			$this->service->startPayment($dto);
			self::fail('createPayment should have been reached');
		} catch (\RuntimeException $e) {
			self::assertSame('stop after createPayment', $e->getMessage());
		}

		self::assertSame('SIGN_CREDIT', $dto->productCode, 'the product comes from the Offer, not the client');
		self::assertSame([360000, 8000, 150, 'KES'], [$captured[3], $captured[4], $captured[5], $captured[6]]);
		self::assertEquals($this->offerPricing(), $captured[9]);
	}

	public function testAStaleOrChangedQuoteStopsBeforeRoutingOrAnyPayment(): void {
		$this->quoteEnforcement->method('authorise')->willThrowException(new QuoteChangedException('The offer terms have changed'));
		$this->routingService->expects($this->never())->method('resolveCard');
		$this->paymentFactory->expects($this->never())->method('createPayment');
		$this->paymentRepository->expects($this->never())->method('findLatestPendingCreditPurchaseByUserId');

		$this->expectException(QuoteChangedException::class);
		$this->service->startPayment($this->offerDto());
	}

	public function testARefusedOfferNeverFallsBackToLegacyProductPricing(): void {
		// pricing_engine_authoritative OFF: enforcement refuses the explicit Offer.
		// Nothing downstream may run, in particular not the legacy Product path.
		$this->quoteEnforcement->method('authorise')->willThrowException(new OfferPurchasesDisabledException('Offer purchases are not enabled'));
		$this->productService->expects($this->never())->method('getDefaultByCode');
		$this->pricingParity->expects($this->never())->method('resolveLegacyPurchase');
		$this->routingService->expects($this->never())->method('resolveCard');
		$this->paymentFactory->expects($this->never())->method('createPayment');

		$this->expectException(OfferPurchasesDisabledException::class);
		$this->service->startPayment($this->offerDto());
	}

	public function testALegacyPurchaseNeverTouchesQuoteEnforcement(): void {
		$this->quoteEnforcement->expects($this->never())->method('authorise');
		$this->quoteEnforcement->expects($this->never())->method('assertRouteUnchanged');

		$this->chargeTermsFor(null, false);
	}

	#[DataProvider('pendingPaymentsThatMustNotBeReused')]
	public function testPendingPaymentsWithOtherCommercialTermsAreExpiredNotReused(bool $offerRequest, ?int $pendingVersion, int $pendingQuantity): void {
		$pending = $this->pendingCardCreditPurchaseWithPointer('file-A');
		$pending->setOfferVersionId($pendingVersion);
		$pending->setQuantity($pendingQuantity);

		$this->quoteEnforcement->method('authorise')->willReturn($this->offerPurchase());
		$this->routingService->method('resolveCard')->willReturn($this->cardRoute());
		$this->paymentRepository->method('findLatestPendingCreditPurchaseByUserId')->willReturn($pending);
		$this->paymentRepository->method('findByAttemptId')->willReturn(null);
		$this->lifecycleService->method('hasPaymentExpired')->willReturn(false);
		$this->productService->method('getDefaultByCode')->willReturn($this->product(8000, 2));
		$this->pricingParity->method('resolveLegacyPurchase')->willReturn(null);
		$this->fxEngineService->method('identityResult')->willReturn(new FxEngineResultDTO(1, 'KES', 1.0, 'identity', new \DateTimeImmutable()));
		$this->paymentFactory->method('createPayment')->willThrowException(new \RuntimeException('stop after createPayment'));

		$this->lifecycleService->expects($this->atLeastOnce())->method('expirePayment')->with($pending);
		$this->responseFactory->expects($this->never())->method('buildExistingPaymentResponse');

		$dto = $offerRequest ? $this->offerDto() : $this->genericCardCreditPurchaseDto();
		$dto->paymentAttemptId = 'attempt-x';
		$this->expectExceptionMessage('stop after createPayment');
		$this->service->startPayment($dto);
	}

	public static function pendingPaymentsThatMustNotBeReused(): array {
		return [
			'legacy pending, offer requested' => [true, null, 50],
			'offer pending, legacy requested' => [false, 101, 50],
			'other offer version pending' => [true, 100, 50],
			'same offer version, other quantity' => [true, 101, 49],
		];
	}

	public function testAPendingPaymentForTheSameOfferTermsIsStillReused(): void {
		$pending = $this->pendingCardCreditPurchaseWithPointer('file-A');
		$pending->setOfferVersionId(101);
		$pending->setQuantity(50);

		$this->quoteEnforcement->method('authorise')->willReturn($this->offerPurchase());
		$this->routingService->method('resolveCard')->willReturn($this->cardRoute());
		$this->paymentRepository->method('findLatestPendingCreditPurchaseByUserId')->willReturn($pending);
		$this->lifecycleService->method('hasPaymentExpired')->willReturn(false);
		$this->lifecycleService->method('isPendingStaleForRetry')->willReturn(false);
		$this->lifecycleService->expects($this->never())->method('expirePayment');

		$expected = $this->createMock(ExistingPaymentResultDTO::class);
		$this->responseFactory->expects($this->once())->method('buildExistingPaymentResponse')->willReturn($expected);

		self::assertSame($expected, $this->service->startPayment($this->offerDto()));
	}

	private function product(int $amount, int $uses): Product {
		$product = new Product();
		$product->setCode('SIGN_CREDIT');
		$product->setAmount($amount);
		$product->setCurrency('KES');
		$product->setUses($uses);
		return $product;
	}

	private function pricing(int $finalAmount, int $uses, int $discount = 0): PricingDTO {
		return new PricingDTO(
			null, null, null, null, null, 'SIGN_CREDIT', 3,
			8000, $finalAmount + $discount, $discount, $finalAmount, 'KES',
			'', '', '', '', $discount, '', $uses, new \DateTimeImmutable('2026-12-06T10:00:00+00:00'),
		);
	}
}
