<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Service\Referral\Mail;

use OCP\IL10N;
use OCP\Mail\IEMailTemplate;
use OCP\Mail\IMailer;

/**
 * Sends the referral invitation through Nextcloud's own mailer, the same
 * transport, default sender and template machinery as `PeriodReportMailer`
 * (and therefore the same SMTP settings, Mailpit in development).
 *
 * One message, exactly one To address, no Cc/Bcc. Every dynamic string in the
 * HTML body is escaped; the plain-text alternative is supplied separately.
 */
class NextcloudInvitationMailer implements InvitationMailer {
	public const TEMPLATE_ID = 'libresign.ReferralInvitation';

	public function __construct(
		private IMailer $mailer,
		private IL10N $l10n,
	) {
	}

	#[\Override]
	public function isValidAddress(string $email): bool {
		return $this->mailer->validateMailAddress($email);
	}

	#[\Override]
	public function send(InvitationMessage $message): void {
		if (!$this->isValidAddress($message->recipientEmail)) {
			throw new \InvalidArgumentException('Invalid email address');
		}

		$name = $this->singleLine($message->recipientName);
		$mail = $this->mailer->createMessage();
		$mail->setTo([$message->recipientEmail => $name !== '' ? $name : $message->recipientEmail]);
		$mail->useTemplate($this->buildTemplate($message));

		$failed = $this->mailer->send($mail);
		if ($failed !== []) {
			// The transport may report a rejected recipient by return value
			// instead of throwing; counting that as sent would record a hand-off
			// for a message nobody received. No recipient detail in the message.
			throw new \RuntimeException('The mail transport rejected the message');
		}
	}

	public function buildTemplate(InvitationMessage $message): IEMailTemplate {
		$inviter = $this->singleLine($message->inviterName);
		$campaign = $this->singleLine($message->campaignName);

		$template = $this->mailer->createEMailTemplate(self::TEMPLATE_ID);
		$template->setSubject($this->l10n->t('%s invited you to GoPaperless', [$inviter]));
		$template->addHeader();
		$template->addHeading($this->l10n->t('You have been invited'));
		$this->text($template, $this->l10n->t('%1$s invited you to join GoPaperless through "%2$s".', [$inviter, $campaign]));
		$this->text($template, $this->l10n->t('Use the button below to accept the invitation.'));
		$template->addBodyButton($this->l10n->t('Accept invitation'), $message->link);

		return $template;
	}

	private function text(IEMailTemplate $template, string $text): void {
		$template->addBodyText(htmlspecialchars($text, ENT_QUOTES), $text);
	}

	/**
	 * Names end up in the subject and the To header; line breaks there would be header injection.
	 */
	private function singleLine(string $value): string {
		return trim((string)preg_replace('/[\r\n\t]+/', ' ', $value));
	}
}
