<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Tests\Unit\Service\Payment;

use OCA\Libresign\Db\Payment;
use OCA\Libresign\Db\PaymentMapper;
use OCA\Libresign\Enum\Offer\OfferType;
use OCA\Libresign\Enum\PaymentCapability;
use OCA\Libresign\Enum\PaymentFlowMode;
use OCA\Libresign\Enum\PaymentMethod;
use OCA\Libresign\Enum\PaymentProvider;
use OCA\Libresign\Enum\PaymentPurpose;
use OCA\Libresign\Enum\ResolutionConfidence;
use OCA\Libresign\Service\Payment\DTO\FxEngineResultDTO;
use OCA\Libresign\Service\Payment\DTO\MnoRoutingResultDTO;
use OCA\Libresign\Service\Payment\DTO\PricingDTO;
use OCA\Libresign\Service\Payment\DTO\StartPaymentDTO;
use OCA\Libresign\Service\Payment\PaymentDateTimeHelper;
use OCA\Libresign\Service\Payment\PaymentFactory;

final class PaymentFactorySnapshotTest extends \OCA\Libresign\Tests\Unit\TestCase {
	private PaymentFactory $factory;
	private ?Payment $inserted = null;

	public function setUp(): void {
		parent::setUp();
		$mapper = $this->createMock(PaymentMapper::class);
		$mapper->method('insert')->willReturnCallback(function (Payment $p) {
			$this->inserted = $p;
			return $p;
		});
		$time = $this->createMock(PaymentDateTimeHelper::class);
		$time->method('now')->willReturn('2026-12-06 10:00:00');
		$this->factory = new PaymentFactory($mapper, $time);
	}

	public function testLegacyPurchaseGetsAnUndiscountedSnapshot(): void {
		$payment = $this->create(24000, null);

		$this->assertSame(24000, $payment->getBaseAmount());
		$this->assertSame(0, $payment->getDiscountAmount());
		$this->assertNull($payment->getOfferVersionId());
		$this->assertNull($payment->getOfferCode());
		$this->assertNull($payment->getOfferVersion());
		$this->assertSame(24000, $payment->getAmount());
		$this->assertSame($payment, $this->inserted);
	}

	public function testPricingSnapshotIsPersistedAndAmountStaysTheFinalPayable(): void {
		$payment = $this->create(360000, $this->pricing(400000, 40000));

		$this->assertSame(400000, $payment->getBaseAmount());
		$this->assertSame(40000, $payment->getDiscountAmount());
		$this->assertSame(360000, $payment->getAmount());
		$this->assertSame([101, 'PACK_50', 2], [$payment->getOfferVersionId(), $payment->getOfferCode(), $payment->getOfferVersion()]);
	}

	public function testASnapshotThatDoesNotAddUpToTheAmountIsRejectedBeforeInsert(): void {
		$this->expectException(\InvalidArgumentException::class);
		try {
			$this->create(360001, $this->pricing(400000, 40000));
		} finally {
			$this->assertNull($this->inserted);
		}
	}

	public function testEntityRejectsNegativeDiscount(): void {
		$payment = $this->create(24000, null);
		$payment->setDiscountAmount(-1);

		$this->expectException(\InvalidArgumentException::class);
		$payment->validate();
	}

	public function testHistoricalRowWithoutBaseAmountStillValidates(): void {
		$payment = $this->create(24000, null);
		$payment->setBaseAmount(null);

		$payment->validate();
		$this->addToAssertionCount(1);
	}

	private function create(int $amount, ?PricingDTO $pricing): Payment {
		$dto = new StartPaymentDTO(
			userEmail: 'user@example.com',
			signUuid: null,
			signRequestId: null,
			purpose: PaymentPurpose::CREDIT_PURCHASE,
			redirectUrl: null,
			userId: 'user-1',
			provider: null,
			productCode: 'SIGN_CREDIT',
			paymentMethod: PaymentMethod::MOBILE,
			quantity: 3,
		);
		$route = new MnoRoutingResultDTO(
			capability: PaymentCapability::MOBILE_MONEY,
			preferredProvider: PaymentProvider::DARAJA,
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
		$fx = new FxEngineResultDTO($amount, 'KES', 1.0, 'identity', new \DateTimeImmutable('2026-12-06T10:00:00+00:00'));

		return $this->factory->createPayment(
			dto: $dto,
			route: $route,
			fxEngineResult: $fx,
			amountMinor: $amount,
			unitAmount: 8000,
			uses: 3,
			currency: 'KES',
			e164: null,
			paymentAttemptId: 'attempt-1',
			pricing: $pricing,
		);
	}

	private function pricing(int $base, int $discount): PricingDTO {
		return new PricingDTO(
			7, 101, 'PACK_50', 2, OfferType::FIXED, 'SIGN_DOCUMENT', 50,
			8000, $base, $discount, $base - $discount, 'KES',
			'', '', '', '', $discount, '', 150, new \DateTimeImmutable('2026-12-06T10:00:00+00:00'),
		);
	}
}
