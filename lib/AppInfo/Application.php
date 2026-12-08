<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2020-2024 LibreCode coop and contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\AppInfo;

use OCA\Files\Event\LoadAdditionalScriptsEvent;
use OCA\Files\Event\LoadSidebar;
use OCA\Libresign\Activity\Listener as ActivityListener;
use OCA\Libresign\Capabilities;
use OCA\Libresign\Dashboard\PendingSignaturesWidget;
use OCA\Libresign\Events\SendSignNotificationEvent;
use OCA\Libresign\Events\SignedEvent;
use OCA\Libresign\Events\SignRequestCanceledEvent;
use OCA\Libresign\Files\TemplateLoader;
use OCA\Libresign\Listener\BeforeNodeDeletedListener;
use OCA\Libresign\Listener\EntitlementConsumptionListener;
use OCA\Libresign\Listener\LoadAdditionalListener;
use OCA\Libresign\Listener\LoginPageListener;
use OCA\Libresign\Listener\MailNotifyListener;
use OCA\Libresign\Listener\NotificationListener;
use OCA\Libresign\Listener\RevokeClickToSignCertificateListener;
use OCA\Libresign\Listener\SecurySignCspListener;
use OCA\Libresign\Listener\SignedCallbackListener;
use OCA\Libresign\Listener\SmsNotifyListener;
use OCA\Libresign\Listener\TwofactorGatewayListener;
use OCA\Libresign\Listener\UserCreatedListener;
use OCA\Libresign\Listener\Referral\ReferralAccountListener;
use OCA\Libresign\Listener\Referral\ReferralSignedListener;
use OCA\Libresign\Listener\UserDeletedListener;
use OCA\Libresign\Listener\UserFirstTimeLoggedInListener;
use OCA\Libresign\Listener\UserLoggedInListener;
use OCA\Libresign\Listener\WhatsAppReceiptListener;
use OCA\Libresign\Listener\WhatsAppRequestListener;
use OCA\Libresign\Middleware\GlobalInjectionMiddleware;
use OCA\Libresign\Middleware\InjectionMiddleware;
use OCA\Libresign\Notification\Notifier;
use OCA\Libresign\Search\FileSearchProvider;
use OCP\AppFramework\App;
use OCP\AppFramework\Bootstrap\IBootContext;
use OCP\AppFramework\Bootstrap\IBootstrap;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\AppFramework\Http\Events\BeforeLoginTemplateRenderedEvent;
use OCP\Files\Cache\CacheEntryRemovedEvent;
use OCP\Files\Events\Node\BeforeNodeDeletedEvent;
use OCP\IAppConfig;
use OCP\Security\CSP\AddContentSecurityPolicyEvent;
use OCP\User\Events\UserCreatedEvent;
use OCP\User\Events\UserDeletedEvent;
use OCP\User\Events\UserFirstTimeLoggedInEvent;
use OCP\User\Events\UserLoggedInEvent;
use Psr\Log\LoggerInterface;

/**
 * @codeCoverageIgnore
 */
class Application extends App implements IBootstrap {
	public const APP_ID = 'libresign';
	/** App-config key for the external onboarding destination. */
	public const CONFIG_REGISTER_URL = 'register_url';
	/** Canonical production onboarding destination, used as the default when no override is configured. */
	public const DEFAULT_REGISTER_URL = 'https://tendaworld.com/get-started';

	public function __construct() {
		parent::__construct(self::APP_ID);
	}

	#[\Override]
	public function boot(IBootContext $context): void {
		// gopaperless assets are loaded per-page via templates/controllers,
		// not globally, to avoid resource-loader 404s on non-LibreSign pages.

		// Browsers keep our scripts for six months, and their URLs only change
		// with ?v=, which ends in the theming cachebuster. Bumping it once per new
		// build makes every browser load the new scripts after a deploy.
		// ponytail: a build is noticed by the main bundle's mtime.
		$context->injectFn(static function (IAppConfig $appConfig, LoggerInterface $logger): void {
			try {
				$build = (string)@filemtime(__DIR__ . '/../../js/libresign-main.mjs');
				if ($build === '' || $build === $appConfig->getValueString(self::APP_ID, 'js_build')) {
					return;
				}
				// Theming owns this key; NC 34 core reads AND writes it as an int
				// (ThemingDefaults::increaseCacheBuster). The row must stay int-typed:
				// a string write here makes core's getAppValueInt() throw
				// AppConfigTypeConflictException on every page render.
				$appConfig->setValueInt('theming', 'cachebuster', $appConfig->getValueInt('theming', 'cachebuster', 0) + 1);
				$appConfig->setValueString(self::APP_ID, 'js_build', $build);
			} catch (\Throwable $e) {
				// A legacy or previously mistyped row may not be int-typed, which
				// makes the read/write above throw. Delete and re-create it as an
				// int so theming's reads work again.
				try {
					$appConfig->deleteKey('theming', 'cachebuster');
					$appConfig->setValueInt('theming', 'cachebuster', 1);
					$build = (string)@filemtime(__DIR__ . '/../../js/libresign-main.mjs');
					if ($build !== '') {
						$appConfig->setValueString(self::APP_ID, 'js_build', $build);
					}
				} catch (\Throwable $e2) {
					// Stale browser caches are not worth a LibreSign that cannot boot.
					$logger->warning('Could not refresh the asset cachebuster', ['exception' => $e2]);
				}
			}
		});
	}

	#[\Override]
	public function register(IRegistrationContext $context): void {
		$context->registerMiddleWare(GlobalInjectionMiddleware::class, true);
		$context->registerMiddleWare(InjectionMiddleware::class);
		$context->registerMiddleWare(\OCA\Libresign\Middleware\SecurySignMiddleware::class);
		$context->registerCapability(Capabilities::class);

		// The one production implementation of the referral invitation mailer.
		$context->registerServiceAlias(\OCA\Libresign\Service\Referral\Mail\InvitationMailer::class, \OCA\Libresign\Service\Referral\Mail\NextcloudInvitationMailer::class);

		$context->registerNotifierService(Notifier::class);

		$context->registerSearchProvider(FileSearchProvider::class);

		$context->registerEventListener(LoadSidebar::class, TemplateLoader::class);
		$context->registerEventListener(BeforeNodeDeletedEvent::class, BeforeNodeDeletedListener::class);
		$context->registerEventListener(CacheEntryRemovedEvent::class, BeforeNodeDeletedListener::class);
		$context->registerEventListener(SignedEvent::class, SignedCallbackListener::class);

		// Files newFile listener
		$context->registerEventListener(LoadAdditionalScriptsEvent::class, LoadAdditionalListener::class);

		// GoPaperless login card on Nextcloud's /login page, and its Register button
		$context->registerEventListener(BeforeLoginTemplateRenderedEvent::class, LoginPageListener::class);
		$context->registerEventListener(\OCP\AppFramework\Http\Events\BeforeTemplateRenderedEvent::class, LoginPageListener::class);
		$context->registerAlternativeLoginProvider(\OCA\Libresign\Login\RegisterLoginProvider::class);

		// Allow SecurySign's signing window in a frame
		$context->registerEventListener(AddContentSecurityPolicyEvent::class, SecurySignCspListener::class);

		// Activity listeners
		$context->registerEventListener(SendSignNotificationEvent::class, ActivityListener::class);
		$context->registerEventListener(SignedEvent::class, ActivityListener::class);
		$context->registerEventListener(SignRequestCanceledEvent::class, ActivityListener::class);

		// Notification listeners
		$context->registerEventListener(SendSignNotificationEvent::class, NotificationListener::class);
		$context->registerEventListener(SignedEvent::class, NotificationListener::class);
		$context->registerEventListener(SignRequestCanceledEvent::class, NotificationListener::class);

		// MailNotify listener
		$context->registerEventListener(SendSignNotificationEvent::class, MailNotifyListener::class);
		$context->registerEventListener(SignedEvent::class, MailNotifyListener::class);
		$context->registerEventListener(SignRequestCanceledEvent::class, MailNotifyListener::class);

		// SMSNotify listener
		$context->registerEventListener(SendSignNotificationEvent::class, SmsNotifyListener::class);
		// Certificate Revocation listener
		$context->registerEventListener(SignedEvent::class, RevokeClickToSignCertificateListener::class);

		// TwofactorGateway listener
		$context->registerEventListener(SendSignNotificationEvent::class, TwofactorGatewayListener::class);
		$context->registerEventListener(SignedEvent::class, TwofactorGatewayListener::class);
		$context->registerEventListener(SignedEvent::class, WhatsAppReceiptListener::class);
		$context->registerEventListener(SendSignNotificationEvent::class, WhatsAppRequestListener::class);

		// Entitlement settlement is triggered by successful signing events, keeping
		// credit consumption within the backend signing lifecycle.
		$context->registerEventListener(SignedEvent::class, EntitlementConsumptionListener::class);

		$context->registerEventListener(UserCreatedEvent::class, UserCreatedListener::class);
		$context->registerEventListener(UserFirstTimeLoggedInEvent::class, UserFirstTimeLoggedInListener::class);
		$context->registerEventListener(UserLoggedInEvent::class, UserLoggedInListener::class);
		$context->registerEventListener(UserDeletedEvent::class, UserDeletedListener::class);

		// Referral attribution. Inert unless campaigns are enabled, and never fatal to the triggering flow.
		$context->registerEventListener(UserCreatedEvent::class, ReferralAccountListener::class);
		$context->registerEventListener(UserFirstTimeLoggedInEvent::class, ReferralAccountListener::class);
		$context->registerEventListener(SignedEvent::class, ReferralSignedListener::class);

		$context->registerDashboardWidget(PendingSignaturesWidget::class);
	}
}
