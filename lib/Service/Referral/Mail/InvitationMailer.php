<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Service\Referral\Mail;

/**
 * Hands one invitation email to the mail transport.
 *
 * Returning normally means the transport accepted the message for its single
 * recipient: a hand-off, not proof of delivery. Every other outcome throws, in
 * the style of `PeriodReportMailer`; there is no success-looking result for a
 * message that was not accepted. An implementation never writes to the
 * database: recording the hand-off is the caller's job.
 */
interface InvitationMailer {
	public function isValidAddress(string $email): bool;

	/**
	 * @throws \InvalidArgumentException when the recipient address is not valid
	 * @throws \Throwable when the message could not be built or the transport rejected it
	 */
	public function send(InvitationMessage $message): void;
}
