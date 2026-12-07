<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Tests\Unit\Controller;

use OCA\Libresign\AppInfo\Application;
use OCA\Libresign\Controller\AdminController;
use OCA\Libresign\Db\FileMapper;
use OCA\Libresign\Handler\CertificateEngine\CertificateEngineFactory;
use OCA\Libresign\Service\Certificate\ValidateService;
use OCA\Libresign\Service\Campaign\CampaignAccessService;
use OCA\Libresign\Service\Pricing\PricingParityService;
use OCA\Libresign\Service\CertificatePolicyService;
use OCA\Libresign\Service\DocMdp\ConfigService as DocMdpConfigService;
use OCA\Libresign\Service\FooterService;
use OCA\Libresign\Service\IdentifyMethodService;
use OCA\Libresign\Service\Install\ConfigureCheckService;
use OCA\Libresign\Service\Install\InstallService;
use OCA\Libresign\Service\Operations\Analytics\Report\PeriodReportService;
use OCA\Libresign\Service\ReminderService;
use OCA\Libresign\Service\SignatureBackgroundService;
use OCA\Libresign\Service\SignatureTextService;
use OCA\Libresign\Tests\Unit\TestCase;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\PasswordConfirmationRequired;
use OCP\Exceptions\AppConfigTypeConflictException;
use OCP\IAppConfig;
use OCP\IEventSource;
use OCP\IEventSourceFactory;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\IRequest;
use OCP\ISession;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\LoggerInterface;

/**
 * {@see AdminController::setPricingAuthority()}: the single authority switch is
 * written through the key the pricing code reads, an absent value is rejected
 * rather than read as a decision, the endpoint is admin-only and needs a
 * recent password confirmation on the server, and the change is audited.
 */
final class AdminControllerPricingAuthorityTest extends TestCase {
	private IAppConfig&MockObject $appConfig;
	private LoggerInterface&MockObject $logger;
	private IUserSession&MockObject $userSession;
	private AdminController $controller;

	public function setUp(): void {
		parent::setUp();
		$this->appConfig = $this->createMock(IAppConfig::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->userSession = $this->createMock(IUserSession::class);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);
		$eventSourceFactory = $this->createMock(IEventSourceFactory::class);
		$eventSourceFactory->method('create')->willReturn($this->createMock(IEventSource::class));

		$this->controller = new AdminController(
			$this->createMock(IRequest::class),
			$this->appConfig,
			$this->createMock(ConfigureCheckService::class),
			$this->createMock(InstallService::class),
			$this->createMock(CertificateEngineFactory::class),
			$eventSourceFactory,
			$this->createMock(SignatureTextService::class),
			$l10n,
			$this->createMock(ISession::class),
			$this->createMock(SignatureBackgroundService::class),
			$this->createMock(CertificatePolicyService::class),
			$this->createMock(ValidateService::class),
			$this->createMock(ReminderService::class),
			$this->createMock(FooterService::class),
			$this->createMock(DocMdpConfigService::class),
			$this->createMock(IdentifyMethodService::class),
			$this->createMock(FileMapper::class),
			$this->createMock(IGroupManager::class),
			$this->userSession,
			$this->logger,
			$this->createMock(PeriodReportService::class),
		);
	}

	public function testTheKeyIsTheOnePricingCodeReads(): void {
		$this->assertSame('pricing_engine_authoritative', PricingParityService::CONFIG_ENGINE_AUTHORITATIVE);
	}

	public function testEnablingWritesTheAuthoritySwitchAndAuditsIt(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('admin');
		$this->userSession->method('getUser')->willReturn($user);
		$this->appConfig->expects($this->once())
			->method('setValueBool')
			->with(Application::APP_ID, 'pricing_engine_authoritative', true);
		$this->logger->expects($this->once())
			->method('warning')
			->with($this->stringContains('pricing_engine_authoritative changed'), $this->callback(
				fn (array $ctx): bool => $ctx['authoritative'] === true && $ctx['user'] === 'admin'
			));

		$response = $this->controller->setPricingAuthority(true);

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertTrue($response->getData()['authoritative']);
	}

	public function testDisablingWritesFalse(): void {
		$this->appConfig->expects($this->once())
			->method('setValueBool')
			->with(Application::APP_ID, 'pricing_engine_authoritative', false);

		$response = $this->controller->setPricingAuthority(false);

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertFalse($response->getData()['authoritative']);
	}

	public function testAMissingValueIsRejectedAndNothingIsWrittenOrAudited(): void {
		$this->appConfig->expects($this->never())->method('setValueBool');
		$this->appConfig->expects($this->never())->method('deleteKey');
		$this->logger->expects($this->never())->method('warning');

		$response = $this->controller->setPricingAuthority(null);

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame('error', $response->getData()['status']);
	}

	public function testAFailedWriteIsNotReportedAsSuccessOrAudited(): void {
		$this->appConfig->method('setValueBool')->willThrowException(new \RuntimeException('db down'));
		$this->logger->expects($this->never())->method('warning');

		$this->expectException(\RuntimeException::class);
		$this->controller->setPricingAuthority(true);
	}

	public function testAKeyStoredAsAnotherTypeIsRetypedSoTheFormAndRuntimeAgree(): void {
		$calls = 0;
		$this->appConfig->method('setValueBool')->willReturnCallback(function () use (&$calls): bool {
			if (++$calls === 1) {
				throw new AppConfigTypeConflictException('stored as string');
			}
			return true;
		});
		$this->appConfig->expects($this->once())
			->method('deleteKey')
			->with(Application::APP_ID, 'pricing_engine_authoritative');

		$response = $this->controller->setPricingAuthority(true);

		$this->assertSame(2, $calls);
		$this->assertSame(Http::STATUS_OK, $response->getStatus());
	}

	public function testItIsAdminOnlyAndRequiresServerSidePasswordConfirmation(): void {
		// No #[NoAdminRequired]: a non-admin never reaches it. The password
		// confirmation is enforced by the framework, not just prompted by the client.
		foreach (['setPricingAuthority', 'setCampaignsConfig'] as $name) {
			$method = new \ReflectionMethod(AdminController::class, $name);
			$this->assertSame([], $method->getAttributes(NoAdminRequired::class), $name);
			$this->assertCount(1, $method->getAttributes(PasswordConfirmationRequired::class), $name);
		}
		$this->assertSame([], (new \ReflectionClass(AdminController::class))->getAttributes(NoAdminRequired::class));
	}
}
