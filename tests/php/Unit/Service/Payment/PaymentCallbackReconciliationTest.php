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
use OCA\Libresign\Service\Payment\DpoPaymentService;
use OCA\Libresign\Service\Payment\DTO\DPOVerifyTokenResultDTO;
use OCA\Libresign\Service\Payment\PaymentCallbackService;
use OCA\Libresign\Service\Payment\PaymentDateTimeHelper;
use OCA\Libresign\Service\Payment\PaymentFinalizerService;
use OCA\Libresign\Service\Payment\PaymentReconciliationService;
use OCA\Libresign\Service\Payment\ProviderAmountNormaliser;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\LoggerInterface;

final class PaymentCallbackReconciliationTest extends \OCA\Libresign\Tests\Unit\TestCase {
	private PaymentReconciliationService $reconciliation;
	private PaymentDateTimeHelper&MockObject $dateTime;
	private LoggerInterface&MockObject $logger;

	public function setUp(): void {
		parent::setUp();
		$amounts = new AmountResolver();
		$this->reconciliation = new PaymentReconciliationService(new ProviderAmountNormaliser($amounts), $amounts);
		$this->dateTime = $this->createMock(PaymentDateTimeHelper::class);
		$this->dateTime->method('now')->willReturn('2026-01-01 00:00:00');
		$this->dateTime->method('nowImmutable')->willReturn(new \DateTimeImmutable('2026-01-01'));
		$this->logger = $this->createMock(LoggerInterface::class);
	}

	// ---- DPO webhook path -------------------------------------------------

	public function testDpoVerifiedExactAmountIsFinalised(): void {
		$payment = $this->payment(PaymentProvider::DPO, 100, 'KES');
		[$service, $finalizer] = $this->service(
			$payment,
			$this->dpo(new DPOVerifyTokenResultDTO(resultCode: '000', status: 'SUCCESS', transactionCurrency: 'KES', transactionAmount: 1.00)),
		);
		$finalizer->expects($this->once())->method('finalisePayment');

		$service->handleDpoCallback($this->dpoPayload('ref'));

		$this->assertSame('SUCCESS', $payment->getVerificationStatus());
		$this->assertNotSame(Payment::VERIFICATION_STATUS_AMOUNT_MISMATCH, $payment->getVerificationStatus());
	}

	public function testDpoVerifiedUnderpaymentIsQuarantinedNotFinalised(): void {
		$payment = $this->payment(PaymentProvider::DPO, 100, 'KES');
		[$service, $finalizer, $repo] = $this->service(
			$payment,
			$this->dpo(new DPOVerifyTokenResultDTO(resultCode: '000', status: 'SUCCESS', transactionCurrency: 'KES', transactionAmount: 0.50)),
		);
		$finalizer->expects($this->never())->method('finalisePayment');
		$repo->expects($this->once())->method('update');

		$status = $service->handleDpoCallback($this->dpoPayload('ref'));

		$this->assertSame(PaymentStatus::PENDING, $status);
		$this->assertSame(Payment::VERIFICATION_STATUS_AMOUNT_MISMATCH, $payment->getVerificationStatus());
	}

	public function testDpoVerifiedWrongCurrencyIsQuarantined(): void {
		$payment = $this->payment(PaymentProvider::DPO, 100, 'KES');
		[$service, $finalizer] = $this->service(
			$payment,
			$this->dpo(new DPOVerifyTokenResultDTO(resultCode: '000', status: 'SUCCESS', transactionCurrency: 'USD', transactionAmount: 1.00)),
		);
		$finalizer->expects($this->never())->method('finalisePayment');

		$service->handleDpoCallback($this->dpoPayload('ref'));

		$this->assertSame(Payment::VERIFICATION_STATUS_AMOUNT_MISMATCH, $payment->getVerificationStatus());
	}

	public function testDpoCallbackAmountFieldsAreNotTheAuthority(): void {
		// Callback carries the *correct* amount, but verifyToken (the authority)
		// reports a different one — the payment must be quarantined, proving the
		// callback's own amount fields are never trusted for reconciliation.
		$payment = $this->payment(PaymentProvider::DPO, 100, 'KES');
		[$service, $finalizer] = $this->service(
			$payment,
			$this->dpo(new DPOVerifyTokenResultDTO(resultCode: '000', status: 'SUCCESS', transactionCurrency: 'KES', transactionAmount: 2.00)),
		);
		$finalizer->expects($this->never())->method('finalisePayment');

		$payload = $this->dpoPayload('ref');
		$payload['TransactionAmount'] = '1.00';
		$payload['TransactionCurrency'] = 'KES';
		$service->handleDpoCallback($payload);

		$this->assertSame(Payment::VERIFICATION_STATUS_AMOUNT_MISMATCH, $payment->getVerificationStatus());
	}

	public function testDpoVerificationNotSuccessfulDoesNotFinaliseAndStaysPending(): void {
		$payment = $this->payment(PaymentProvider::DPO, 100, 'KES');
		[$service, $finalizer] = $this->service(
			$payment,
			$this->dpo(new DPOVerifyTokenResultDTO(resultCode: '000', status: 'PENDING')),
		);
		$finalizer->expects($this->never())->method('finalisePayment');

		$status = $service->handleDpoCallback($this->dpoPayload('ref'));

		$this->assertSame(PaymentStatus::PENDING, $status);
		$this->assertSame('PENDING', $payment->getVerificationStatus());
	}

	public function testDpoDuplicateAfterTerminalStateDoesNotReverify(): void {
		$payment = $this->payment(PaymentProvider::DPO, 100, 'KES');
		$payment->setPaymentStatus(PaymentStatus::PAID);
		$dpo = $this->createMock(DpoPaymentService::class);
		$dpo->expects($this->never())->method('verifyToken');
		[$service, $finalizer] = $this->service($payment, $dpo);
		$finalizer->expects($this->never())->method('finalisePayment');

		$status = $service->handleDpoCallback($this->dpoPayload('ref'));

		$this->assertSame(PaymentStatus::PAID, $status);
	}

	// ---- Daraja webhook path ---------------------------------------------

	public function testDarajaExactAmountIsFinalised(): void {
		$payment = $this->payment(PaymentProvider::DARAJA, 1800, 'KES');
		[$service, $finalizer] = $this->service($payment, $this->createMock(DpoPaymentService::class));
		$finalizer->expects($this->once())->method('finalisePayment');

		$service->handleDarajaCallback($this->darajaPayload('ref', 0, 18));

		$this->assertSame('SUCCESS', $payment->getVerificationStatus());
	}

	public function testDarajaUnderpaymentIsQuarantinedNotFinalised(): void {
		$payment = $this->payment(PaymentProvider::DARAJA, 1800, 'KES');
		[$service, $finalizer, $repo] = $this->service($payment, $this->createMock(DpoPaymentService::class));
		$finalizer->expects($this->never())->method('finalisePayment');
		$repo->expects($this->once())->method('update');

		$service->handleDarajaCallback($this->darajaPayload('ref', 0, 17));

		$this->assertSame(Payment::VERIFICATION_STATUS_AMOUNT_MISMATCH, $payment->getVerificationStatus());
	}

	public function testDarajaMissingAmountIsQuarantinedNotFinalised(): void {
		$payment = $this->payment(PaymentProvider::DARAJA, 1800, 'KES');
		[$service, $finalizer] = $this->service($payment, $this->createMock(DpoPaymentService::class));
		$finalizer->expects($this->never())->method('finalisePayment');

		$payload = ['CheckoutRequestID' => 'ref', 'ResultCode' => 0, 'ResultDesc' => 'ok', 'CallbackMetadata' => ['Item' => []]];
		$service->handleDarajaCallback($payload);

		$this->assertSame(Payment::VERIFICATION_STATUS_AMOUNT_MISMATCH, $payment->getVerificationStatus());
	}

	public function testDarajaDuplicateAfterTerminalStateIsIgnored(): void {
		$payment = $this->payment(PaymentProvider::DARAJA, 1800, 'KES');
		$payment->setPaymentStatus(PaymentStatus::PAID);
		[$service, $finalizer] = $this->service($payment, $this->createMock(DpoPaymentService::class));
		$finalizer->expects($this->never())->method('finalisePayment');

		$service->handleDarajaCallback($this->darajaPayload('ref', 0, 18));

		$this->assertSame(PaymentStatus::PAID, $payment->getPaymentStatus());
	}

	// ---- helpers ----------------------------------------------------------

	/** @return array{0:PaymentCallbackService,1:PaymentFinalizerService&MockObject,2:PaymentRepository&MockObject} */
	private function service(Payment $payment, DpoPaymentService&MockObject $dpo): array {
		$repo = $this->createMock(PaymentRepository::class);
		$repo->method('fetchPaymentByProviderReference')->willReturn($payment);
		$finalizer = $this->createMock(PaymentFinalizerService::class);
		$service = new PaymentCallbackService($repo, $finalizer, $this->dateTime, $dpo, $this->reconciliation, $this->logger);

		return [$service, $finalizer, $repo];
	}

	private function dpo(DPOVerifyTokenResultDTO $result): DpoPaymentService&MockObject {
		$dpo = $this->createMock(DpoPaymentService::class);
		$dpo->method('verifyToken')->willReturn($result);

		return $dpo;
	}

	private function dpoPayload(string $reference): array {
		return ['TransactionToken' => $reference, 'Result' => '000'];
	}

	private function darajaPayload(string $reference, int $resultCode, int $amount): array {
		return [
			'CheckoutRequestID' => $reference,
			'ResultCode' => $resultCode,
			'ResultDesc' => 'ok',
			'CallbackMetadata' => ['Item' => [
				['Name' => 'Amount', 'Value' => $amount],
				['Name' => 'MpesaReceiptNumber', 'Value' => 'ABC123'],
			]],
		];
	}

	private function payment(PaymentProvider $provider, int $displayMinor, string $displayCurrency): Payment {
		$payment = new Payment();
		$payment->setProvider($provider->value);
		$payment->setPaymentStatus(PaymentStatus::PENDING);
		$payment->setDisplayAmount($displayMinor);
		$payment->setDisplayCurrency($displayCurrency);
		$payment->setCurrency($displayCurrency);
		$payment->setAmount($displayMinor);

		return $payment;
	}
}
