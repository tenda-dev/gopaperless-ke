<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Listener\Referral;

use OCA\Libresign\Enum\Referral\ReferralTrigger;
use OCA\Libresign\Service\Campaign\CampaignAccessService;
use OCA\Libresign\Service\Referral\ReferralAccountAttributionService;
use OCA\Libresign\Service\Referral\ReferralAttributionService;
use OCA\Libresign\Service\Referral\ReferralQualificationService;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IRequest;
use OCP\User\Events\UserCreatedEvent;
use OCP\User\Events\UserFirstTimeLoggedInEvent;
use Psr\Log\LoggerInterface;

/**
 * Feeds account creation and first login into referral attribution. This is
 * where a new account is bound to the referral it arrived through, using the
 * continuity cookie of the request that created or first signed in the account.
 *
 * Does nothing unless campaigns are enabled, and never lets a referral problem
 * interrupt account creation or authentication.
 *
 * @template-implements IEventListener<UserCreatedEvent|UserFirstTimeLoggedInEvent>
 */
class ReferralAccountListener implements IEventListener {
	public function __construct(
		private IRequest $request,
		private CampaignAccessService $access,
		private ReferralQualificationService $qualification,
		private ReferralAccountAttributionService $accountAttribution,
		private LoggerInterface $logger,
	) {
	}

	#[\Override]
	public function handle(Event $event): void {
		$trigger = match (true) {
			$event instanceof UserCreatedEvent => ReferralTrigger::ACCOUNT_CREATED,
			$event instanceof UserFirstTimeLoggedInEvent => ReferralTrigger::FIRST_LOGIN,
			default => null,
		};
		if ($trigger === null) {
			return;
		}

		try {
			if (!$this->access->isEnabled()) {
				return;
			}
			$cookie = $this->request->getCookie(ReferralAttributionService::COOKIE_NAME);
			$this->qualification->onAccountEvent($trigger, $event->getUser()->getUID(), $cookie);
		} catch (\Throwable $e) {
			$this->logger->error('[ReferralAccountListener] referral attribution failed', ['exception' => $e]);
		}

		// Separate on purpose: an invitation-sent attribution failure must not
		// stop the reward-conversion path above, nor the other way round.
		try {
			if ($this->access->isEnabled()) {
				$this->accountAttribution->attribute($event->getUser(), $this->request->getCookie(ReferralAttributionService::COOKIE_NAME));
			}
		} catch (\Throwable $e) {
			$this->logger->error('[ReferralAccountListener] invitation attribution failed', ['exception' => $e]);
		}
	}
}
