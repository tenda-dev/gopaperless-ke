<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Tests\Unit\Service\Payment;

use OCA\Libresign\Db\Payment;
use OCA\Libresign\Enum\PaymentProvider;
use OCA\Libresign\Service\Payment\AmountResolver;
use OCA\Libresign\Service\Payment\PaymentReconciliationService;
use OCA\Libresign\Service\Payment\ProviderAmountNormaliser;

final class PaymentReconciliationServiceTest extends \OCA\Libresign\Tests\Unit\TestCase {
	private PaymentReconciliationService $service;

	public function setUp(): void {
		parent::setUp();
		$amounts = new AmountResolver();
		$this->service = new PaymentReconciliationService(new ProviderAmountNormaliser($amounts), $amounts);
	}

	public function testDpoExactAmountAndCurrencyReconciles(): void {
		$payment = $this->payment(PaymentProvider::DPO, 1250, 'USD');
		$this->assertTrue($this->service->isConsistent($payment, 12.50, 'USD'));
	}

	public function testDpoUnderpaymentDoesNotReconcile(): void {
		$payment = $this->payment(PaymentProvider::DPO, 1250, 'USD');
		$this->assertFalse($this->service->isConsistent($payment, 12.00, 'USD'));
	}

	public function testDpoOverpaymentDoesNotReconcile(): void {
		$payment = $this->payment(PaymentProvider::DPO, 1250, 'USD');
		$this->assertFalse($this->service->isConsistent($payment, 13.00, 'USD'));
	}

	public function testWrongCurrencyNeverReconciles(): void {
		$payment = $this->payment(PaymentProvider::DPO, 1250, 'USD');
		$this->assertFalse($this->service->isConsistent($payment, 12.50, 'KES'));
	}

	public function testMissingAmountNeverReconciles(): void {
		$payment = $this->payment(PaymentProvider::DPO, 1250, 'USD');
		$this->assertFalse($this->service->isConsistent($payment, null, 'USD'));
	}

	public function testMalformedAmountNeverReconciles(): void {
		$payment = $this->payment(PaymentProvider::DPO, 1250, 'USD');
		$this->assertFalse($this->service->isConsistent($payment, 'not-a-number', 'USD'));
	}

	public function testDarajaWholeShillingReconcilesAgainstTheAmountCharged(): void {
		// KES 18.00 (1800 minor) → 18 shillings charged.
		$payment = $this->payment(PaymentProvider::DARAJA, 1800, 'KES');
		$this->assertTrue($this->service->isConsistent($payment, 18, 'KES'));
		$this->assertFalse($this->service->isConsistent($payment, 17, 'KES'));
	}

	public function testDarajaExpectationFollowsTheProviderRoundingUsedAtInitiation(): void {
		// KES 18.50 (1850 minor) normalises to 19 whole shillings for Daraja, so
		// 19 is the amount that was charged and the amount that must reconcile.
		$payment = $this->payment(PaymentProvider::DARAJA, 1850, 'KES');
		$this->assertTrue($this->service->isConsistent($payment, 19, 'KES'));
		$this->assertFalse($this->service->isConsistent($payment, 18, 'KES'));
	}

	public function testMarkMismatchSetsTheQuarantineMarkerAndEvidence(): void {
		$payment = $this->payment(PaymentProvider::DARAJA, 1800, 'KES');
		$this->service->markMismatch($payment, 17, 'KES');

		$this->assertSame(Payment::VERIFICATION_STATUS_AMOUNT_MISMATCH, $payment->getVerificationStatus());
		$error = $payment->getProviderMetadataObject()->providerError;
		$this->assertSame('amount_mismatch', $error['type'] ?? null);
		$this->assertSame(1800, $error['expectedMinorUnits'] ?? null);
		$this->assertSame('KES', $error['expectedCurrency'] ?? null);
	}

	public function testMarkMismatchIsIdempotentAndPreservesTheFirstRecord(): void {
		$payment = $this->payment(PaymentProvider::DARAJA, 1800, 'KES');
		$this->service->markMismatch($payment, 17, 'KES');
		$this->service->markMismatch($payment, 5, 'KES');

		$error = $payment->getProviderMetadataObject()->providerError;
		// The first reported value is preserved, not overwritten by the second attempt.
		$this->assertSame('17', $error['reportedAmount'] ?? null);
	}

	private function payment(PaymentProvider $provider, int $displayMinor, string $displayCurrency): Payment {
		$payment = new Payment();
		$payment->setProvider($provider->value);
		$payment->setDisplayAmount($displayMinor);
		$payment->setDisplayCurrency($displayCurrency);
		$payment->setCurrency($displayCurrency);
		$payment->setAmount($displayMinor);

		return $payment;
	}
}
