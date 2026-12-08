<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Service\Payment;

use OCA\Libresign\Db\Payment;

/**
 * Reconciles a provider-reported transaction against the amount the payment was
 * initiated with. The expectation is recomputed from the persisted snapshot
 * through the same normalisation contract used at initiation, never from
 * current Offer, pricing or FX state. Comparison is exact, in integer minor
 * units. A mismatch is recorded on the payment so it stays quarantined and is
 * never finalised or fulfilled.
 */
final class PaymentReconciliationService {
	public function __construct(
		private ProviderAmountNormaliser $normaliser,
		private AmountResolver $amounts,
	) {
	}

	public function isConsistent(Payment $payment, int|float|string|null $reportedAmount, ?string $reportedCurrency): bool {
		if (!is_numeric($reportedAmount)) {
			return false;
		}
		$expected = $this->expected($payment);
		if ($reportedCurrency === null || $reportedCurrency === ''
			|| strcasecmp($reportedCurrency, $expected['currency']) !== 0) {
			return false;
		}

		return $this->amounts->toMinorUnits((float)$reportedAmount, $expected['currency']) === $expected['minor'];
	}

	/**
	 * Records the quarantine marker and the mismatch evidence. Idempotent: a
	 * prior mismatch record is preserved rather than overwritten by a repeated
	 * callback or verification attempt.
	 */
	public function markMismatch(Payment $payment, int|float|string|null $reportedAmount, ?string $reportedCurrency): void {
		$payment->setVerificationStatus(Payment::VERIFICATION_STATUS_AMOUNT_MISMATCH);

		$meta = $payment->getProviderMetadataObject();
		if (($meta->providerError['type'] ?? null) === 'amount_mismatch') {
			return;
		}
		$expected = $this->expected($payment);
		$payment->setProviderMetadataObject($meta->with(providerError: [
			'type' => 'amount_mismatch',
			'expectedMinorUnits' => $expected['minor'],
			'expectedCurrency' => $expected['currency'],
			'reportedAmount' => is_numeric($reportedAmount) ? (string)$reportedAmount : null,
			'reportedCurrency' => $reportedCurrency,
			'source' => 'reconciliation',
		]));
	}

	/**
	 * Expected provider charge in integer minor units of the payment's charged
	 * currency, via the initiation-time normalisation contract.
	 *
	 * @return array{minor: int, currency: string}
	 */
	private function expected(Payment $payment): array {
		$currency = (string)($payment->getDisplayCurrency() ?? '');
		if ($currency === '') {
			$currency = $payment->getCurrency();
		}
		$minorCharged = $payment->getDisplayAmount() ?? $payment->getAmount();
		$major = $this->normaliser->normalise((int)$minorCharged, $currency, $payment->getProviderEnum());

		return [
			'minor' => $this->amounts->toMinorUnits((float)$major, $currency),
			'currency' => $currency,
		];
	}
}
