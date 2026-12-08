<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Listener\Referral;

use OCA\Libresign\Enum\Referral\ReferralTrigger;
use OCA\Libresign\Events\SignedEvent;
use OCA\Libresign\Service\Campaign\CampaignAccessService;
use OCA\Libresign\Service\Referral\ReferralQualificationService;
use OCA\Libresign\Service\Sponsorship\SignerResolverService;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Psr\Log\LoggerInterface;

/**
 * Reports a completed signature to referral attribution for the account that
 * signed. The signer is resolved the same way entitlement settlement does it,
 * because SignedEvent::getUser() is the file owner, not necessarily the signer.
 *
 * Does nothing unless campaigns are enabled, and a referral problem can never
 * invalidate a signature that has already completed.
 *
 * @template-implements IEventListener<SignedEvent>
 */
class ReferralSignedListener implements IEventListener {
	public function __construct(
		private CampaignAccessService $access,
		private SignerResolverService $signerResolver,
		private ReferralQualificationService $qualification,
		private LoggerInterface $logger,
	) {
	}

	#[\Override]
	public function handle(Event $event): void {
		if (!$event instanceof SignedEvent) {
			return;
		}

		try {
			if (!$this->access->isEnabled()) {
				return;
			}
			$resolution = $this->signerResolver->resolve($event->getSignRequest()->getId());
			if ($resolution->resolved && $resolution->userId !== null) {
				$this->qualification->onAccountEvent(ReferralTrigger::DOCUMENT_SIGNED, $resolution->userId);
			}
		} catch (\Throwable $e) {
			$this->logger->error('[ReferralSignedListener] referral attribution failed', ['exception' => $e]);
		}
	}
}
