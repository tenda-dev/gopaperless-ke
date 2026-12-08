<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2020-2024 LibreCode coop and contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Tests\Unit\Settings;

use OCA\Libresign\AppInfo\Application;
use OCA\Libresign\Handler\CertificateEngine\CertificateEngineFactory;
use OCA\Libresign\Service\Campaign\CampaignAccessService;
use OCA\Libresign\Service\CertificatePolicyService;
use OCA\Libresign\Service\DocMdp\ConfigService as DocMdpConfigService;
use OCA\Libresign\Service\FooterService;
use OCA\Libresign\Service\IdentifyMethodService;
use OCA\Libresign\Service\Operations\Analytics\OperationsAccessService;
use OCA\Libresign\Service\Operations\Analytics\Report\PeriodReportService;
use OCA\Libresign\Service\Operations\Analytics\Report\PeriodSchedule;
use OCA\Libresign\Service\Payment\MnoRoutingRegistry;
use OCA\Libresign\Service\Payment\PhoneOverrideAdminService;
use OCA\Libresign\Service\Pricing\PricingParityService;
use OCA\Libresign\Service\SignatureBackgroundService;
use OCA\Libresign\Service\SignatureProfile\SignatureProfileService;
use OCA\Libresign\Service\SignatureTextService;
use OCA\Libresign\Service\UserOidcProviderService;
use OCA\Libresign\Settings\Admin;
use OCP\AppFramework\Services\IInitialState;
use OCP\IAppConfig;
use OCP\IConfig;
use PHPUnit\Framework\MockObject\MockObject;

/**
 * @internal
 */
final class AdminTest extends \OCA\Libresign\Tests\Unit\TestCase {
	private Admin $admin;
	private IInitialState&MockObject $initialState;
	private IdentifyMethodService&MockObject $identifyMethodService;
	private CertificateEngineFactory&MockObject $certificateEngineFactory;
	private CertificatePolicyService&MockObject $certificatePolicyService;
	private IAppConfig&MockObject $appConfig;
	private SignatureTextService&MockObject $signatureTextService;
	private SignatureBackgroundService&MockObject $signatureBackgroundService;
	private FooterService&MockObject $footerService;
	private DocMdpConfigService&MockObject $docMdpConfigService;
	private UserOidcProviderService&MockObject $userOidcProviderService;
	private PeriodReportService&MockObject $periodReportService;
	private CampaignAccessService&MockObject $campaignAccess;
	private PricingParityService&MockObject $pricingParity;
	private \OCA\Libresign\Service\Pricing\CreditPurchaseOfferSettings&MockObject $creditPurchaseOffer;
	public function setUp(): void {
		$this->initialState = $this->createMock(IInitialState::class);
		$this->identifyMethodService = $this->createMock(IdentifyMethodService::class);
		$this->certificateEngineFactory = $this->createMock(CertificateEngineFactory::class);
		$this->certificatePolicyService = $this->createMock(CertificatePolicyService::class);
		$this->appConfig = $this->createMock(IAppConfig::class);
		$this->signatureTextService = $this->createMock(SignatureTextService::class);
		$this->signatureBackgroundService = $this->createMock(SignatureBackgroundService::class);
		$this->footerService = $this->createMock(FooterService::class);
		$this->docMdpConfigService = $this->createMock(DocMdpConfigService::class);
		$this->userOidcProviderService = $this->createMock(UserOidcProviderService::class);
		$this->periodReportService = $this->createMock(PeriodReportService::class);
		$this->campaignAccess = $this->createMock(CampaignAccessService::class);
		$this->pricingParity = $this->createMock(PricingParityService::class);
		$this->creditPurchaseOffer = $this->createMock(\OCA\Libresign\Service\Pricing\CreditPurchaseOfferSettings::class);
		$this->admin = new Admin(
			$this->initialState,
			$this->identifyMethodService,
			$this->certificateEngineFactory,
			$this->certificatePolicyService,
			$this->appConfig,
			$this->createMock(IConfig::class),
			$this->signatureTextService,
			$this->signatureBackgroundService,
			$this->footerService,
			$this->docMdpConfigService,
			$this->createMock(SignatureProfileService::class),
			$this->createMock(PhoneOverrideAdminService::class),
			$this->createMock(MnoRoutingRegistry::class),
			$this->userOidcProviderService,
			$this->createMock(OperationsAccessService::class),
			$this->periodReportService,
			$this->campaignAccess,
			$this->pricingParity,
			$this->creditPurchaseOffer,
		);
	}

	public function testGetSessionReturningAppId():void {
		$this->assertEquals($this->admin->getSection(), Application::APP_ID);
	}

	public function testGetPriority():void {
		$this->assertEquals($this->admin->getPriority(), 100);
	}

	public function testGetFormProvidesFreeCreditsAndOneTimeSigningInitialState(): void {
		$provided = [];
		$this->initialState
			->method('provideInitialState')
			->willReturnCallback(function (string $key, mixed $value) use (&$provided): void {
				$provided[$key] = $value;
			});

		$engine = $this->createMock(\OCA\Libresign\Handler\CertificateEngine\AEngineHandler::class);
		$engine->method('getName')->willReturn('JSignPdf');
		$this->certificateEngineFactory->method('getEngine')->willReturn($engine);
		$this->signatureTextService->method('parse')->willReturn(['parsed' => '']);
		$this->signatureTextService->method('getDefaultTemplate')->willReturn('');
		$this->signatureTextService->method('getDefaultTemplateFontSize')->willReturn(8.0);
		$this->signatureTextService->method('getSignatureFontSize')->willReturn(8.0);
		$this->signatureTextService->method('getFullSignatureHeight')->willReturn(100.0);
		$this->signatureTextService->method('getFullSignatureWidth')->willReturn(200.0);
		$this->signatureTextService->method('getTemplateFontSize')->willReturn(8.0);
		$this->signatureTextService->method('getTemplate')->willReturn('');
		$this->identifyMethodService->method('getIdentifyMethodsSettings')->willReturn([]);
		$this->signatureBackgroundService->method('getSignatureBackgroundType')->willReturn('');
		$this->footerService->method('getTemplateVariablesMetadata')->willReturn([]);
		$this->footerService->method('getTemplate')->willReturn('');
		$this->footerService->method('isDefaultTemplate')->willReturn(true);
		$this->docMdpConfigService->method('getConfig')->willReturn([]);

		$this->admin->getForm();

		$this->assertArrayHasKey('free_credits_enabled', $provided);
		$this->assertArrayHasKey('free_credits_uses', $provided);
		$this->assertArrayHasKey('one_time_signing_enabled', $provided);
	}

	public function testGetFormProvidesFeatureFlagInitialState(): void {
		$provided = [];
		$this->initialState
			->method('provideInitialState')
			->willReturnCallback(function (string $key, mixed $value) use (&$provided): void {
				$provided[$key] = $value;
			});

		$engine = $this->createMock(\OCA\Libresign\Handler\CertificateEngine\AEngineHandler::class);
		$engine->method('getName')->willReturn('JSignPdf');
		$this->certificateEngineFactory->method('getEngine')->willReturn($engine);
		$this->signatureTextService->method('parse')->willReturn(['parsed' => '']);
		$this->signatureTextService->method('getDefaultTemplate')->willReturn('');
		$this->signatureTextService->method('getDefaultTemplateFontSize')->willReturn(8.0);
		$this->signatureTextService->method('getSignatureFontSize')->willReturn(8.0);
		$this->signatureTextService->method('getFullSignatureHeight')->willReturn(100.0);
		$this->signatureTextService->method('getFullSignatureWidth')->willReturn(200.0);
		$this->signatureTextService->method('getTemplateFontSize')->willReturn(8.0);
		$this->signatureTextService->method('getTemplate')->willReturn('');
		$this->identifyMethodService->method('getIdentifyMethodsSettings')->willReturn([]);
		$this->signatureBackgroundService->method('getSignatureBackgroundType')->willReturn('');
		$this->footerService->method('getTemplateVariablesMetadata')->willReturn([]);
		$this->footerService->method('getTemplate')->willReturn('');
		$this->footerService->method('isDefaultTemplate')->willReturn(true);
		$this->docMdpConfigService->method('getConfig')->willReturn([]);

		$this->admin->getForm();

		// Both "Next" UI flags are opt-in and default to false (legacy UI).
		$this->assertArrayHasKey('files_list_next_enabled', $provided);
		$this->assertFalse($provided['files_list_next_enabled']);
		$this->assertArrayHasKey('visible_elements_next_enabled', $provided);
		$this->assertFalse($provided['visible_elements_next_enabled']);
	}

	public function testGetFormProvidesPublicUploadOidcProviderIdInitialState(): void {
		$provided = [];
		$this->initialState
			->method('provideInitialState')
			->willReturnCallback(function (string $key, mixed $value) use (&$provided): void {
				$provided[$key] = $value;
			});

		$engine = $this->createMock(\OCA\Libresign\Handler\CertificateEngine\AEngineHandler::class);
		$engine->method('getName')->willReturn('JSignPdf');
		$this->certificateEngineFactory->method('getEngine')->willReturn($engine);
		$this->signatureTextService->method('parse')->willReturn(['parsed' => '']);
		$this->signatureTextService->method('getDefaultTemplate')->willReturn('');
		$this->signatureTextService->method('getDefaultTemplateFontSize')->willReturn(8.0);
		$this->signatureTextService->method('getSignatureFontSize')->willReturn(8.0);
		$this->signatureTextService->method('getFullSignatureHeight')->willReturn(100.0);
		$this->signatureTextService->method('getFullSignatureWidth')->willReturn(200.0);
		$this->signatureTextService->method('getTemplateFontSize')->willReturn(8.0);
		$this->signatureTextService->method('getTemplate')->willReturn('');
		$this->identifyMethodService->method('getIdentifyMethodsSettings')->willReturn([]);
		$this->signatureBackgroundService->method('getSignatureBackgroundType')->willReturn('');
		$this->footerService->method('getTemplateVariablesMetadata')->willReturn([]);
		$this->footerService->method('getTemplate')->willReturn('');
		$this->footerService->method('isDefaultTemplate')->willReturn(true);
		$this->docMdpConfigService->method('getConfig')->willReturn([]);
		$this->userOidcProviderService->method('getAvailableProviders')->willReturn([
			['id' => 2, 'label' => 'GoPaperless OIDC'],
		]);

		$this->admin->getForm();

		// Unconfigured by default (0); independent of oidc_sso_handoff_enabled.
		$this->assertArrayHasKey('public_upload_login_provider_id', $provided);
		$this->assertSame(0, $provided['public_upload_login_provider_id']);
		$this->assertArrayHasKey('oidc_sso_handoff_enabled', $provided);
		$this->assertFalse($provided['oidc_sso_handoff_enabled']);

		// The dropdown's option list comes straight from the discovery
		// service -- the admin never types a provider id.
		$this->assertArrayHasKey('user_oidc_providers', $provided);
		$this->assertSame([
			['id' => 2, 'label' => 'GoPaperless OIDC'],
		], $provided['user_oidc_providers']);
	}

	public function testGetFormProvidesPeriodReportInitialState(): void {
		$provided = [];
		$this->initialState
			->method('provideInitialState')
			->willReturnCallback(function (string $key, mixed $value) use (&$provided): void {
				$provided[$key] = $value;
			});
		$this->periodReportService->method('isEnabled')->willReturn(true);
		$this->periodReportService->method('getSchedule')->willReturn(PeriodSchedule::default());
		$this->periodReportService->method('nextRun')->willReturn(null);

		$engine = $this->createMock(\OCA\Libresign\Handler\CertificateEngine\AEngineHandler::class);
		$engine->method('getName')->willReturn('JSignPdf');
		$this->certificateEngineFactory->method('getEngine')->willReturn($engine);
		$this->signatureTextService->method('parse')->willReturn(['parsed' => '']);
		$this->signatureTextService->method('getDefaultTemplate')->willReturn('');
		$this->signatureTextService->method('getDefaultTemplateFontSize')->willReturn(8.0);
		$this->signatureTextService->method('getSignatureFontSize')->willReturn(8.0);
		$this->signatureTextService->method('getFullSignatureHeight')->willReturn(100.0);
		$this->signatureTextService->method('getFullSignatureWidth')->willReturn(200.0);
		$this->signatureTextService->method('getTemplateFontSize')->willReturn(8.0);
		$this->signatureTextService->method('getTemplate')->willReturn('');
		$this->identifyMethodService->method('getIdentifyMethodsSettings')->willReturn([]);
		$this->signatureBackgroundService->method('getSignatureBackgroundType')->willReturn('');
		$this->footerService->method('getTemplateVariablesMetadata')->willReturn([]);
		$this->footerService->method('getTemplate')->willReturn('');
		$this->footerService->method('isDefaultTemplate')->willReturn(true);
		$this->docMdpConfigService->method('getConfig')->willReturn([]);

		$this->admin->getForm();

		$this->assertTrue($provided['operations_email_reports_admin_enabled']);
		$this->assertSame(PeriodSchedule::default()->toArray(), $provided['operations_email_reports_admin_schedule']);
		$this->assertNull($provided['operations_email_reports_admin_next']);
	}

	public function testGetFormProvidesTheRawCampaignsSwitchAndPricingAuthorityStatus(): void {
		$provided = [];
		$this->initialState
			->method('provideInitialState')
			->willReturnCallback(function (string $key, mixed $value) use (&$provided): void {
				$provided[$key] = $value;
			});
		$this->campaignAccess->method('isEnabled')->willReturn(true);
		$this->pricingParity->method('isEngineAuthoritative')->willReturn(false);
		$this->creditPurchaseOffer->method('getConfiguredCode')->willReturn('SIGN_DOCUMENT_DISCOUNTED');
		$this->periodReportService->method('getSchedule')->willReturn(PeriodSchedule::default());

		$engine = $this->createMock(\OCA\Libresign\Handler\CertificateEngine\AEngineHandler::class);
		$engine->method('getName')->willReturn('JSignPdf');
		$this->certificateEngineFactory->method('getEngine')->willReturn($engine);
		$this->signatureTextService->method('parse')->willReturn(['parsed' => '']);
		$this->signatureTextService->method('getDefaultTemplate')->willReturn('');
		$this->signatureTextService->method('getDefaultTemplateFontSize')->willReturn(8.0);
		$this->signatureTextService->method('getSignatureFontSize')->willReturn(8.0);
		$this->signatureTextService->method('getFullSignatureHeight')->willReturn(100.0);
		$this->signatureTextService->method('getFullSignatureWidth')->willReturn(200.0);
		$this->signatureTextService->method('getTemplateFontSize')->willReturn(8.0);
		$this->signatureTextService->method('getTemplate')->willReturn('');
		$this->identifyMethodService->method('getIdentifyMethodsSettings')->willReturn([]);
		$this->signatureBackgroundService->method('getSignatureBackgroundType')->willReturn('');
		$this->footerService->method('getTemplateVariablesMetadata')->willReturn([]);
		$this->footerService->method('getTemplate')->willReturn('');
		$this->footerService->method('isDefaultTemplate')->willReturn(true);
		$this->docMdpConfigService->method('getConfig')->willReturn([]);

		$this->admin->getForm();

		// The raw switch, read through the same reader the application uses.
		$this->assertTrue($provided['campaigns_admin_enabled']);
		$this->assertFalse($provided['pricing_engine_authoritative']);
		// The Offer choice is independent of the authority switch: OFF does not hide or reset it.
		$this->assertSame('SIGN_DOCUMENT_DISCOUNTED', $provided['credit_purchase_offer_code']);
		// The effective-access key belongs to the main app shell, never to this page.
		$this->assertArrayNotHasKey('campaigns_enabled', $provided);
	}
}
