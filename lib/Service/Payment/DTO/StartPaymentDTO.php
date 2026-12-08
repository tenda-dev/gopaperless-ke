<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2025 LibreCode coop and contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */


namespace OCA\Libresign\Service\Payment\DTO;

use OCA\Libresign\Enum\PaymentMethod;
use OCA\Libresign\Enum\PaymentProvider;
use OCA\Libresign\Enum\PaymentPurpose;

class StartPaymentDTO {
	public function __construct(
		public string $userEmail,
		// Optional for non-signing payments (credits/wallet/etc)
		public ?string $signUuid,
		// Optional for non-signing payments
		public ?int $signRequestId,
		// Defines business intent of payment
		public PaymentPurpose $purpose,
		// Payment provider callback/redirect URL
		public ?string $redirectUrl,
		public string $userId,
		// provider hint
		public ?PaymentProvider $provider,
		public string $productCode,
		// 'card' | 'mobile'
		public PaymentMethod $paymentMethod,
		public int $quantity = 1,
		public ?string $callbackUrl = null,
		public ?string $paymentAttemptId = null,
		public ?string $phoneNumber = null,
		// Where the user should be returned after payment verification
		public ?string $returnUrl = null,
		// Draft file UUID for a sponsorship-workflow card credit purchase, so the
		// requester can be navigated back to that draft after the DPO redirect.
		public ?string $sponsorshipWorkflowFileUuid = null,
		// Offer purchase: any Offer identity makes this an Offer flow, which
		// requires the quote token the client was given by the quote endpoint.
		public ?int $offerId = null,
		public ?string $offerCode = null,
		public ?int $offerVersionId = null,
		public ?string $quoteToken = null,
	) {
	}

	public function hasOfferIdentity(): bool {
		return $this->offerId !== null
			|| ($this->offerCode !== null && trim($this->offerCode) !== '')
			|| $this->offerVersionId !== null;
	}
}
