<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Tests\Unit\Service\Referral\Mail;

use OCA\Libresign\Service\Referral\Mail\InvitationMailer;
use OCA\Libresign\Service\Referral\Mail\InvitationMessage;

/**
 * Test double only; it lives under tests/ and is never autoloaded by production code.
 */
final class FakeInvitationMailer implements InvitationMailer {
	/** @var list<InvitationMessage> */
	public array $sent = [];

	public function __construct(
		private bool $validAddress = true,
		private ?\Throwable $failure = null,
	) {
	}

	#[\Override]
	public function isValidAddress(string $email): bool {
		return $this->validAddress;
	}

	#[\Override]
	public function send(InvitationMessage $message): void {
		if ($this->failure !== null) {
			throw $this->failure;
		}
		$this->sent[] = $message;
	}
}
