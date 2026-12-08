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
use OCA\Libresign\Enum\Offer\OfferStatus;
use OCA\Libresign\Enum\PaymentMethod;
use OCA\Libresign\Enum\PaymentPurpose;
use OCA\Libresign\Exception\Pricing\PricingIntegrityException;
use OCA\Libresign\Exception\Quote\InvalidPurchaseIntentException;
use OCA\Libresign\Exception\Quote\OfferPurchasesDisabledException;
use OCA\Libresign\Exception\Quote\OfferUnavailableException;
use OCA\Libresign\Exception\Quote\QuoteChangedException;
use OCA\Libresign\Exception\Quote\QuoteExpiredException;
use OCA\Libresign\Service\Payment\AmountResolver;
use OCA\Libresign\Service\Payment\DTO\FxEngineResultDTO;
use OCA\Libresign\Service\Payment\DTO\StartPaymentDTO;
use OCA\Libresign\Service\Pricing\OfferResolver;
use OCA\Libresign\Service\Pricing\PricingEngine;
use OCA\Libresign\Service\Pricing\PricingParityService;
use OCA\Libresign\Service\Pricing\QuoteEnforcementService;
use OCA\Libresign\Service\Pricing\QuoteTokenService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;
use OCP\IConfig;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\LoggerInterface;

final class QuoteEnforcementServiceTest extends \OCA\Libresign\Tests\Unit\TestCase {
	use OfferFixtures;

	private OfferMapper&MockObject $offers;
	private OfferVersionMapper&MockObject $versions;
	private QuoteEnforcementService $enforcement;
	private PricingParityService&MockObject $parity;
	private bool $authoritative = true;
	private QuoteTokenService $tokens;
	private PricingEngine $engine;
	private Offer $offer;
	/** @var array<int, OfferVersion> every version ever published, like the table */
	private array $stored = [];

	public function setUp(): void {
		parent::setUp();
		$this->offers = $this->createMock(OfferMapper::class);
		$this->versions = $this->createMock(OfferVersionMapper::class);
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getTime')->willReturn(1796000000);
		$time->method('getDateTime')->willReturn(new \DateTime('2026-12-06 10:00:00', new \DateTimeZone('UTC')));
		$config = $this->createMock(IConfig::class);
		$config->method('getSystemValueString')->willReturn('instance-secret');
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueInt')->willReturn(120);

		$this->tokens = new QuoteTokenService($config, $appConfig, $time);
		$this->engine = new PricingEngine(new AmountResolver(), $time);
		// The charging authority switch is ON unless a test says otherwise, so
		// every pre-existing expectation still describes the authoritative path.
		$this->parity = $this->createMock(PricingParityService::class);
		$this->parity->method('isEngineAuthoritative')->willReturnCallback(fn () => $this->authoritative);
		$this->enforcement = new QuoteEnforcementService(
			new OfferResolver($this->offers, $this->versions, $time),
			$this->engine,
			$this->tokens,
			$this->parity,
			$this->createMock(LoggerInterface::class),
		);

		$this->offer = $this->activeOffer();
		$this->offers->method('findById')->willReturnCallback(fn () => $this->offer);
		$this->offers->method('findByCode')->willReturnCallback(fn () => $this->offer);
		$this->versions->method('findById')->willReturnCallback(fn (int $id) => $this->stored[$id] ?? null);
		$this->publish($this->fixedVersion());
	}

	/**
	 * Make this the Offer's current version; earlier ones stay stored.
	 */
	private function publish(OfferVersion $version): void {
		$this->stored[$version->getId()] = $version;
		$this->offer->setCurrentVersionId($version->getId());
	}

	private function quotedToken(OfferVersion $version, int $quantity = 50, ?string $displayCurrency = null, ?int $displayAmount = null): string {
		$pricing = $this->engine->resolveOffer($this->offer, $version, $quantity);
		return $this->tokens->issue($pricing, $displayCurrency, $displayAmount)->token;
	}

	private function dto(?string $token, int $quantity = 50, ?int $versionId = 101, PaymentPurpose $purpose = PaymentPurpose::CREDIT_PURCHASE): StartPaymentDTO {
		return new StartPaymentDTO(
			userEmail: 'u@example.com',
			signUuid: null,
			signRequestId: null,
			purpose: $purpose,
			redirectUrl: null,
			userId: 'user-1',
			provider: null,
			productCode: '',
			paymentMethod: PaymentMethod::CARD,
			quantity: $quantity,
			offerId: 7,
			offerVersionId: $versionId,
			quoteToken: $token,
		);
	}

	public function testAnExplicitOfferIsRefusedWhileThePricingEngineIsNotAuthoritative(): void {
		// A perfectly valid, unchanged, correctly signed quote: the refusal is
		// about the charging authority, not about the quote.
		$token = $this->quotedToken($this->fixedVersion());
		$this->authoritative = false;

		$this->expectException(OfferPurchasesDisabledException::class);
		$this->enforcement->authorise($this->dto($token));
	}

	public function testTheRefusalIsAnExplicitErrorNotAFallbackToLegacyPricing(): void {
		$this->authoritative = false;

		try {
			$this->enforcement->authorise($this->dto($this->quotedToken($this->fixedVersion())));
			$this->fail('An Offer identity must never authorise a charge while the engine is not authoritative');
		} catch (OfferPurchasesDisabledException $e) {
			$this->assertSame('OFFER_PURCHASES_DISABLED', $e->errorCode());
			$this->assertSame(403, $e->httpStatus());
		}
	}

	public function testTheSwitchIsCheckedBeforeAnythingAboutTheQuote(): void {
		// No token and a wrong purpose would otherwise raise other errors; the
		// disabled switch must win so the response never hints at the Offer.
		$this->authoritative = false;

		$this->expectException(OfferPurchasesDisabledException::class);
		$this->enforcement->authorise($this->dto(null, purpose: PaymentPurpose::SIGN_REQUEST));
	}

	public function testAValidUnchangedQuotePassesOnceTheEngineIsAuthoritative(): void {
		$this->authoritative = true;

		$purchase = $this->enforcement->authorise($this->dto($this->quotedToken($this->fixedVersion())));

		$this->assertSame(101, $purchase->pricing->offerVersionId);
	}

	public function testAValidUnchangedQuotePasses(): void {
		$purchase = $this->enforcement->authorise($this->dto($this->quotedToken($this->fixedVersion())));

		$this->assertSame(360000, $purchase->pricing->finalAmount);
		$this->assertSame('SIGN_CREDIT', $purchase->pricing->productCode);
		$this->assertSame(101, $purchase->pricing->offerVersionId);
	}

	public function testTheChargedTermsComeFromTheOfferNotTheToken(): void {
		// A token claiming a lower price than the Offer's terms: signed by us
		// for some earlier terms, so valid, but the comparison must catch it.
		$cheaper = $this->fixedVersion(101, 1, '{"type":"percent","percentBps":5000}');
		$cheaper->setDiscountAmount(200000);
		$token = $this->quotedToken($cheaper);

		$this->expectException(QuoteChangedException::class);
		$this->enforcement->authorise($this->dto($token));
	}

	public function testNoTokenMeansANewQuoteIsNeeded(): void {
		$this->expectException(QuoteExpiredException::class);

		$this->enforcement->authorise($this->dto(null));
	}

	public function testOffersAreOnlyForCreditPurchases(): void {
		$this->expectException(InvalidPurchaseIntentException::class);

		$this->enforcement->authorise($this->dto($this->quotedToken($this->fixedVersion()), purpose: PaymentPurpose::SIGN_REQUEST));
	}

	public function testASwappedQuantityIsNotMistakenForAChange(): void {
		$flexible = $this->flexibleVersion(102);
		$this->publish($flexible);
		$token = $this->quotedToken($flexible);

		try {
			$this->enforcement->authorise($this->dto($token, quantity: 100, versionId: 102));
			$this->fail('expected a rejection');
		} catch (QuoteExpiredException) {
			$this->addToAssertionCount(1);
		}
	}

	public function testASwappedVersionIdIsRejected(): void {
		$token = $this->quotedToken($this->fixedVersion());
		$this->stored[555] = $this->fixedVersion(555, 0);

		$this->expectException(QuoteExpiredException::class);
		$this->enforcement->authorise($this->dto($token, versionId: 555));
	}

	public function testARepublishedOfferIsAChangeEvenWithIdenticalTerms(): void {
		$token = $this->quotedToken($this->fixedVersion(101, 1));
		$this->publish($this->fixedVersion(102, 2));

		$this->expectException(QuoteChangedException::class);
		$this->enforcement->authorise($this->dto($token, versionId: 101));
	}

	#[DataProvider('changedTerms')]
	public function testAnyDifferenceInWhatWasShownIsAChange(callable $change): void {
		$token = $this->quotedToken($this->fixedVersion(101, 1));
		$next = $this->fixedVersion(102, 2);
		$change($next);
		$this->publish($next);

		$this->expectException(QuoteChangedException::class);
		$this->enforcement->authorise($this->dto($token, versionId: 101));
	}

	public static function changedTerms(): array {
		return [
			'discount' => [static function (OfferVersion $v): void {
				$v->setPricingRule('{"type":"percent","percentBps":1500}');
				$v->setDiscountAmount(60000);
			}],
			'list price' => [static function (OfferVersion $v): void {
				$v->setUnitAmount(9000);
				$v->setBaseAmount(450000);
				$v->setDiscountAmount(45000);
			}],
			'benefit only' => [static fn (OfferVersion $v) => $v->setProductUsesPerUnit(4)],
		];
	}

	public function testNoLongerSoldAtThatQuantityIsAChange(): void {
		$flexible = $this->flexibleVersion(102);
		$this->publish($flexible);
		$token = $this->quotedToken($flexible, 50);

		$narrower = $this->flexibleVersion(103);
		$narrower->setMaxQuantity(40);
		$this->publish($narrower);

		$this->expectException(QuoteChangedException::class);
		$this->enforcement->authorise($this->dto($token, quantity: 50, versionId: 102));
	}

	public function testRetiredOffersCannotBePurchased(): void {
		$token = $this->quotedToken($this->fixedVersion());
		$this->offer->setStatusEnum(OfferStatus::RETIRED);

		$this->expectException(OfferUnavailableException::class);
		$this->enforcement->authorise($this->dto($token));
	}

	public function testCorruptStoredTermsAreNotReportedAsAChange(): void {
		$token = $this->quotedToken($this->fixedVersion());
		$corrupt = $this->fixedVersion();
		$corrupt->setDiscountAmount(1);
		$this->publish($corrupt);

		$this->expectException(PricingIntegrityException::class);
		$this->enforcement->authorise($this->dto($token));
	}

	public function testDisplayAmountMustStillMatchWhenOneWasShown(): void {
		$purchase = $this->enforcement->authorise($this->dto($this->quotedToken($this->fixedVersion(), 50, 'UGX', 9000000)));
		$fx = static fn (int $amount, string $currency) => new FxEngineResultDTO($amount, $currency, 1.0, 'test', new \DateTimeImmutable());

		$this->enforcement->assertRouteUnchanged($purchase, $fx(9000000, 'UGX'));

		foreach ([$fx(9000001, 'UGX'), $fx(9000000, 'TZS'), $fx(360000, 'KES')] as $moved) {
			try {
				$this->enforcement->assertRouteUnchanged($purchase, $moved);
				$this->fail('a different payment amount must be a change');
			} catch (QuoteChangedException) {
				$this->addToAssertionCount(1);
			}
		}
	}

	public function testNoDisplayAmountShownMeansNothingToCompare(): void {
		$purchase = $this->enforcement->authorise($this->dto($this->quotedToken($this->fixedVersion())));

		$this->enforcement->assertRouteUnchanged($purchase, new FxEngineResultDTO(12345, 'UGX', 1.0, 'test', new \DateTimeImmutable()));
		$this->addToAssertionCount(1);
	}
}
