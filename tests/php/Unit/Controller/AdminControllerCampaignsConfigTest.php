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
use OCP\Exceptions\AppConfigTypeConflictException;
use OCP\IAppConfig;
use OCP\IEventSource;
use OCP\IEventSourceFactory;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\IRequest;
use OCP\ISession;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\LoggerInterface;

/**
 * {@see AdminController::setCampaignsConfig()}: the raw Campaigns switch is written
 * through the single key the application reads, an absent value is rejected
 * rather than read as a decision, and the endpoint stays admin-only.
 */
final class AdminControllerCampaignsConfigTest extends TestCase {
	private IAppConfig&MockObject $appConfig;
	private AdminController $controller;

	public function setUp(): void {
		parent::setUp();
		$this->appConfig = $this->createMock(IAppConfig::class);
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
			$this->createMock(IUserSession::class),
			$this->createMock(LoggerInterface::class),
			$this->createMock(PeriodReportService::class),
		);
	}

	public function testEnablingWritesTheRawKeyTheApplicationReads(): void {
		$this->appConfig->expects($this->once())
			->method('setValueBool')
			->with(Application::APP_ID, 'campaigns_enabled', true);

		$response = $this->controller->setCampaignsConfig(true);

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertTrue($response->getData()['enabled']);
	}

	public function testDisablingWritesFalse(): void {
		$this->appConfig->expects($this->once())
			->method('setValueBool')
			->with(Application::APP_ID, 'campaigns_enabled', false);

		$response = $this->controller->setCampaignsConfig(false);

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertFalse($response->getData()['enabled']);
	}

	public function testAMissingValueIsRejectedAndNothingIsWritten(): void {
		$this->appConfig->expects($this->never())->method('setValueBool');
		$this->appConfig->expects($this->never())->method('deleteKey');

		$response = $this->controller->setCampaignsConfig(null);

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame('error', $response->getData()['status']);
	}

	public function testTheKeyConstantIsTheOneCampaignAccessServiceReads(): void {
		$this->assertSame('campaigns_enabled', CampaignAccessService::CONFIG_ENABLED);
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
			->with(Application::APP_ID, 'campaigns_enabled');

		$response = $this->controller->setCampaignsConfig(true);

		$this->assertSame(2, $calls);
		$this->assertSame(Http::STATUS_OK, $response->getStatus());
	}

	public function testTheEndpointIsAdminOnlyByTheFrameworkGate(): void {
		// No #[NoAdminRequired] on the method or the class: a non-admin never
		// reaches it. campaign_managers can manage campaigns but not this switch.
		$method = new \ReflectionMethod(AdminController::class, 'setCampaignsConfig');
		$this->assertSame([], $method->getAttributes(\OCP\AppFramework\Http\Attribute\NoAdminRequired::class));
		$this->assertSame([], (new \ReflectionClass(AdminController::class))->getAttributes(\OCP\AppFramework\Http\Attribute\NoAdminRequired::class));
	}
}
