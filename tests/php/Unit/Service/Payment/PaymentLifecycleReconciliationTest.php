<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Tests\Unit\Service\Payment;

use OCA\Libresign\Db\Payment;
use OCA\Libresign\Db\PaymentRepository;
use OCA\Libresign\Enum\PaymentProvider;
use OCA\Libresign\Enum\PaymentStatus;
use OCA\Libresign\Service\Payment\AmountResolver;
use OCA\Libresign\Service\Payment\Dispatchers\VerificationDispatcherFactory;
use OCA\Libresign\Service\Payment\DpoPaymentService;
use OCA\Libresign\Service\Payment\DTO\DPOVerifyTokenResultDTO;
use OCA\Libresign\Service\Payment\PaymentDateTimeHelper;
use OCA\Libresign\Service\Payment\PaymentFinalizerService;
use OCA\Libresign\Service\Payment\PaymentLifecycleService;
use OCA\Libresign\Service\Payment\PaymentReconciliationService;
use OCA\Libresign\Service\Payment\PaymentResponseFactory;
use OCA\Libresign\Service\Payment\ProviderAmountNormaliser;
use OCA\Libresign\Service\Payment\VerificationService;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\LoggerInterface;

final class PaymentLifecycleReconciliationTest extends \OCA\Libresign\Tests\Unit\TestCase {
	private PaymentReconciliationService $reconciliation;
	private PaymentDateTimeHelper&MockObject $dateTime;

	public function setUp(): void {
		parent::setUp();
		$amounts = new AmountResolver();
		$this->reconciliation = new PaymentReconciliationService(new ProviderAmountNormaliser($amounts), $amounts);
		$this->dateTime = $this->createMock(PaymentDateTimeHelper::class);
		$this->dateTime->method('now')->willReturn('2026-01-01 00:00:00');
		$this->dateTime->method('nowImmutable')->willReturn(new \DateTimeImmutable('2026-01-01'));
	}

	// ---- FE-poll verifyPayment() -----------------------------------------

	public function testVerifyPaymentFinalisesWhenDpoVerifiedAmountReconciles(): void {
		$payment = $this->dpoPayment(100, 'KES');
		[$service, $finalizer] = $this->service(
			$payment,
			$this->dpo(new DPOVerifyTokenResultDTO(resultCode: '000', status: 'SUCCESS', transactionCurrency: 'KES', transactionAmount: 1.00)),
		);
		$finalizer->expects($this->once())->method('finalisePayment');

		$this->assertSame(PaymentStatus::PAID, $service->verifyPayment('ref'));
		$this->assertSame('SUCCESS', $payment->getVerificationStatus());
	}

	public function testVerifyPaymentQuarantinesWhenDpoVerifiedAmountMismatches(): void {
		$payment = $this->dpoPayment(100, 'KES');
		[$service, $finalizer, $repo] = $this->service(
			$payment,
			$this->dpo(new DPOVerifyTokenResultDTO(resultCode: '000', status: 'SUCCESS', transactionCurrency: 'KES', transactionAmount: 0.50)),
		);
		$finalizer->expects($this->never())->method('finalisePayment');
		$repo->expects($this->once())->method('update');

		$this->assertSame(PaymentStatus::PENDING, $service->verifyPayment('ref'));
		$this->assertSame(Payment::VERIFICATION_STATUS_AMOUNT_MISMATCH, $payment->getVerificationStatus());
	}

	public function testVerifyPaymentFailedDoesNotClearAnExistingMismatchMarker(): void {
		$payment = $this->dpoPayment(100, 'KES');
		$payment->setVerificationStatus(Payment::VERIFICATION_STATUS_AMOUNT_MISMATCH);
		[$service, $finalizer] = $this->service(
			$payment,
			$this->dpo(new DPOVerifyTokenResultDTO(resultCode: '904', status: 'FAILED')),
		);
		$finalizer->expects($this->never())->method('finalisePayment');

		$this->assertSame(PaymentStatus::PENDING, $service->verifyPayment('ref'));
		$this->assertSame(Payment::VERIFICATION_STATUS_AMOUNT_MISMATCH, $payment->getVerificationStatus());
	}

	public function testVerifyPaymentDoesNotVerifyNonDpoPayments(): void {
		$payment = $this->payment(PaymentProvider::DARAJA, 1800, 'KES');
		$dpo = $this->createMock(DpoPaymentService::class);
		$dpo->expects($this->never())->method('verifyToken');
		[$service, $finalizer] = $this->service($payment, $dpo);
		$finalizer->expects($this->never())->method('finalisePayment');

		$this->assertSame(PaymentStatus::PENDING, $service->verifyPayment('ref'));
	}

	// ---- background syncPaymentStatus() ----------------------------------

	public function testSyncFinalisesWhenDpoVerifiedAmountReconciles(): void {
		$payment = $this->dpoPayment(100, 'KES');
		[$service, $finalizer] = $this->service(
			$payment,
			$this->dpo(new DPOVerifyTokenResultDTO(resultCode: '000', status: 'SUCCESS', transactionCurrency: 'KES', transactionAmount: 1.00)),
		);
		$finalizer->expects($this->once())->method('finalisePayment');

		$service->syncPaymentStatus($payment);

		$this->assertSame('SUCCESS', $payment->getVerificationStatus());
	}

	public function testSyncQuarantinesAndDoesNotFinaliseOnMismatch(): void {
		$payment = $this->dpoPayment(100, 'KES');
		[$service, $finalizer, $repo] = $this->service(
			$payment,
			$this->dpo(new DPOVerifyTokenResultDTO(resultCode: '000', status: 'SUCCESS', transactionCurrency: 'KES', transactionAmount: 2.00)),
		);
		$finalizer->expects($this->never())->method('finalisePayment');
		$repo->expects($this->atLeastOnce())->method('update');

		$service->syncPaymentStatus($payment);

		$this->assertSame(Payment::VERIFICATION_STATUS_AMOUNT_MISMATCH, $payment->getVerificationStatus());
	}

	public function testSyncSkipsVerificationWhenAlreadyResolved(): void {
		$payment = $this->dpoPayment(100, 'KES');
		$payment->setPaymentStatus(PaymentStatus::PAID);
		$dpo = $this->createMock(DpoPaymentService::class);
		$dpo->expects($this->never())->method('verifyToken');
		[$service, $finalizer] = $this->service($payment, $dpo);
		$finalizer->expects($this->never())->method('finalisePayment');

		$service->syncPaymentStatus($payment);

		$this->assertSame(PaymentStatus::PAID, $payment->getPaymentStatus());
	}

	// ---- helpers ----------------------------------------------------------

	/** @return array{0:PaymentLifecycleService,1:PaymentFinalizerService&MockObject,2:PaymentRepository&MockObject} */
	private function service(Payment $payment, DpoPaymentService&MockObject $dpo): array {
		$repo = $this->createMock(PaymentRepository::class);
		$repo->method('fetchPaymentByProviderReference')->willReturn($payment);
		$finalizer = $this->createMock(PaymentFinalizerService::class);
		$service = new PaymentLifecycleService(
			$repo,
			$finalizer,
			$this->createMock(VerificationService::class),
			$dpo,
			$this->reconciliation,
			$this->dateTime,
			$this->createMock(LoggerInterface::class),
			$this->createMock(PaymentResponseFactory::class),
			$this->createMock(VerificationDispatcherFactory::class),
		);

		return [$service, $finalizer, $repo];
	}

	private function dpo(DPOVerifyTokenResultDTO $result): DpoPaymentService&MockObject {
		$dpo = $this->createMock(DpoPaymentService::class);
		$dpo->method('verifyToken')->willReturn($result);

		return $dpo;
	}

	private function dpoPayment(int $displayMinor, string $currency): Payment {
		return $this->payment(PaymentProvider::DPO, $displayMinor, $currency);
	}

	private function payment(PaymentProvider $provider, int $displayMinor, string $currency): Payment {
		$payment = new Payment();
		$payment->setProvider($provider->value);
		$payment->setPaymentStatus(PaymentStatus::PENDING);
		$payment->setProviderReference('ref');
		$payment->setDisplayAmount($displayMinor);
		$payment->setDisplayCurrency($currency);
		$payment->setCurrency($currency);
		$payment->setAmount($displayMinor);
		$payment->setCreatedAt(new \DateTimeImmutable('2026-01-01'));

		return $payment;
	}
}
