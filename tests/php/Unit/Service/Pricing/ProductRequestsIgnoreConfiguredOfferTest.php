<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Tests\Unit\Service\Pricing;

use OCA\Libresign\Controller\PaymentController;
use OCA\Libresign\Controller\QuoteController;
use OCA\Libresign\Service\Payment\PaymentFactory;
use OCA\Libresign\Service\Payment\PaymentInitiationService;
use OCA\Libresign\Service\Offer\CanonicalOfferProvisioner;
use OCA\Libresign\Service\Pricing\CreditPurchaseOfferSettings;
use OCA\Libresign\Service\Pricing\ImplicitOfferResolver;
use OCA\Libresign\Service\Pricing\OfferResolver;
use OCA\Libresign\Service\Pricing\PricingEngine;
use OCA\Libresign\Service\Pricing\PricingParityService;
use OCA\Libresign\Service\Pricing\QuoteEnforcementService;
use OCA\Libresign\Service\Pricing\QuoteService;

/**
 * `credit_purchase_offer_code` is a preference for the customer-facing UI. The
 * pricing and payment code must not be able to read it, so a request that names
 * a productCode can never be re-priced by the configured Offer, whatever the
 * administrator selected.
 */
final class ProductRequestsIgnoreConfiguredOfferTest extends \OCA\Libresign\Tests\Unit\TestCase {
	/**
	 * @dataProvider pricingAndPaymentClasses
	 */
	public function testNoPricingOrPaymentClassDependsOnTheConfiguredOffer(string $class): void {
		$constructor = (new \ReflectionClass($class))->getConstructor();
		$dependencies = array_map(
			static fn (\ReflectionParameter $p): string => (string)$p->getType(),
			$constructor?->getParameters() ?? [],
		);

		$this->assertNotContains(CreditPurchaseOfferSettings::class, $dependencies, $class);
	}

	/**
	 * @dataProvider productAndPaymentClasses
	 */
	public function testProductAndPaymentCodeCannotProvisionCanonicalOffers(string $class): void {
		$constructor = (new \ReflectionClass($class))->getConstructor();
		$dependencies = array_map(
			static fn (\ReflectionParameter $p): string => (string)$p->getType(),
			$constructor?->getParameters() ?? [],
		);

		$this->assertNotContains(CanonicalOfferProvisioner::class, $dependencies, $class);
	}

	public static function productAndPaymentClasses(): array {
		return [
			'product service' => [\OCA\Libresign\Service\Product\ProductService::class],
			'quote controller' => [QuoteController::class],
			'payment controller' => [PaymentController::class],
			'quote enforcement' => [QuoteEnforcementService::class],
			'offer resolver' => [OfferResolver::class],
			'implicit product resolver' => [ImplicitOfferResolver::class],
			'payment initiation' => [PaymentInitiationService::class],
			'payment factory' => [PaymentFactory::class],
		];
	}

	public function testOnlyTheQuoteServiceAndTheSettingsServiceUseTheProvisioner(): void {
		$users = [];
		$root = dirname(__DIR__, 5) . '/lib';
		$files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
		foreach ($files as $file) {
			if ($file->getExtension() === 'php' && str_contains((string)file_get_contents($file->getPathname()), 'CanonicalOfferProvisioner')) {
				$users[] = substr($file->getPathname(), strlen($root) + 1);
			}
		}
		sort($users);

		$this->assertSame([
			'Service/Offer/CanonicalOfferProvisioner.php',
			'Service/Pricing/CreditPurchaseOfferSettings.php',
			'Service/Pricing/QuoteService.php',
		], $users);
	}

	public static function pricingAndPaymentClasses(): array {
		return [
			'quote controller' => [QuoteController::class],
			'payment controller' => [PaymentController::class],
			'quote service' => [QuoteService::class],
			'quote enforcement' => [QuoteEnforcementService::class],
			'offer resolver' => [OfferResolver::class],
			'implicit product resolver' => [ImplicitOfferResolver::class],
			'pricing engine' => [PricingEngine::class],
			'pricing parity' => [PricingParityService::class],
			'payment initiation' => [PaymentInitiationService::class],
			'payment factory' => [PaymentFactory::class],
		];
	}

	public function testOnlyTheSettingsServiceItsControllerAndTheTwoInitialStateProvidersUseIt(): void {
		$users = [];
		$root = dirname(__DIR__, 5) . '/lib';
		$files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
		foreach ($files as $file) {
			if ($file->getExtension() === 'php' && str_contains((string)file_get_contents($file->getPathname()), 'CreditPurchaseOfferSettings')) {
				$users[] = substr($file->getPathname(), strlen($root) + 1);
			}
		}
		sort($users);

		$this->assertSame([
			'Controller/CreditPurchaseOfferController.php',
			'Controller/PageController.php',
			'Service/Offer/CanonicalOfferProvisioner.php',
			'Service/Pricing/CreditPurchaseOfferSettings.php',
			'Settings/Admin.php',
		], $users);
	}
}
