<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Tests\Unit\Service\Pricing;

use InvalidArgumentException;
use OCA\Libresign\AppInfo\Application;
use OCA\Libresign\Db\Offer;
use OCA\Libresign\Db\OfferVersion;
use OCA\Libresign\Exception\Quote\InvalidPurchaseIntentException;
use OCA\Libresign\Exception\Quote\OfferNotFoundException;
use OCA\Libresign\Exception\Quote\OfferUnavailableException;
use OCA\Libresign\Service\Offer\CanonicalOfferProvisioner;
use OCA\Libresign\Service\Pricing\CreditPurchaseOfferSettings;
use OCA\Libresign\Service\Pricing\OfferResolver;
use OCA\Libresign\Service\Pricing\PurchaseIntent;
use OCA\Libresign\Service\Pricing\ResolvedOffer;
use OCP\Exceptions\AppConfigTypeConflictException;
use OCP\IAppConfig;
use PHPUnit\Framework\MockObject\MockObject;

final class CreditPurchaseOfferSettingsTest extends \OCA\Libresign\Tests\Unit\TestCase {
	private IAppConfig&MockObject $appConfig;
	private OfferResolver&MockObject $resolver;
	private CanonicalOfferProvisioner&MockObject $canonical;
	private CreditPurchaseOfferSettings $settings;

	public function setUp(): void {
		parent::setUp();
		$this->appConfig = $this->createMock(IAppConfig::class);
		$this->resolver = $this->createMock(OfferResolver::class);
		$this->canonical = $this->createMock(CanonicalOfferProvisioner::class);
		$this->settings = new CreditPurchaseOfferSettings($this->appConfig, $this->resolver, $this->canonical);
	}

	public function testAbsentSettingReadsAsStandardWithoutWriting(): void {
		$this->appConfig->method('getValueString')->willReturn('');
		$this->appConfig->expects($this->never())->method('setValueString');

		$this->assertSame('SIGN_DOCUMENT_STANDARD', $this->settings->getConfiguredCode());
	}

	public function testStoredSelectionIsReturnedAsStored(): void {
		$this->appConfig->method('getValueString')
			->with(Application::APP_ID, 'credit_purchase_offer_code', '')
			->willReturn('SIGN_DOCUMENT_DISCOUNTED');

		$this->assertSame('SIGN_DOCUMENT_DISCOUNTED', $this->settings->getConfiguredCode());
	}

	public function testCorruptStoredValueIsNotRepairedOrSubstituted(): void {
		$this->appConfig->method('getValueString')->willReturn('SOMETHING_ELSE');
		$this->appConfig->expects($this->never())->method('setValueString');

		$code = $this->settings->getConfiguredCode();

		$this->assertSame('SOMETHING_ELSE', $code);
		$this->assertFalse(CreditPurchaseOfferSettings::isCanonical($code));
	}

	public function testWrongTypeStoredValueReadsAsInvalidNotAsStandard(): void {
		$this->appConfig->method('getValueString')->willThrowException(new AppConfigTypeConflictException());

		$this->assertFalse(CreditPurchaseOfferSettings::isCanonical($this->settings->getConfiguredCode()));
	}

	/**
	 * @dataProvider canonicalCodes
	 */
	public function testSelectingAnAvailableCanonicalOfferStoresItAfterResolving(string $code): void {
		$this->resolver->expects($this->once())->method('resolve')
			->with($this->callback(static fn (PurchaseIntent $i): bool => $i->offerCode === $code
				&& $i->productCode === 'SIGN_DOCUMENT'
				&& $i->quantity === null))
			->willReturn(new ResolvedOffer(new Offer(), new OfferVersion()));
		$this->appConfig->expects($this->once())->method('setValueString')
			->with(Application::APP_ID, 'credit_purchase_offer_code', $code);

		$this->settings->select($code);
	}

	/**
	 * @dataProvider canonicalCodes
	 */
	public function testSelectingProvisionsOnlyTheChosenOfferBeforeResolving(string $code): void {
		$order = [];
		$this->canonical->expects($this->once())->method('ensure')->with($code)
			->willReturnCallback(function () use (&$order) {
				$order[] = 'ensure';
				return new Offer();
			});
		$this->resolver->method('resolve')->willReturnCallback(function () use (&$order) {
			$order[] = 'resolve';
			return new ResolvedOffer(new Offer(), new OfferVersion());
		});

		$this->settings->select($code);

		$this->assertSame(['ensure', 'resolve'], $order);
	}

	public function testReadingTheConfiguredCodeNeverProvisions(): void {
		$this->canonical->expects($this->never())->method('ensure');
		$this->appConfig->method('getValueString')->willReturn('');

		$this->settings->getConfiguredCode();
	}

	public function testNonCanonicalSelectionNeverProvisions(): void {
		$this->canonical->expects($this->never())->method('ensure');

		try {
			$this->settings->select('PROMO_2026');
		} catch (InvalidArgumentException) {
		}
	}

	public function testAProvisioningFailureStoresNothing(): void {
		$this->canonical->method('ensure')->willThrowException(new OfferUnavailableException('retired'));
		$this->appConfig->expects($this->never())->method('setValueString');

		$this->expectException(OfferUnavailableException::class);
		$this->settings->select('SIGN_DOCUMENT_STANDARD');
	}

	public static function canonicalCodes(): array {
		return [
			'standard' => ['SIGN_DOCUMENT_STANDARD'],
			'discounted' => ['SIGN_DOCUMENT_DISCOUNTED'],
		];
	}

	/**
	 * @dataProvider notCanonical
	 */
	public function testNonCanonicalCodesAreRejectedBeforeAnythingIsLookedUpOrStored(string $code): void {
		$this->resolver->expects($this->never())->method('resolve');
		$this->appConfig->expects($this->never())->method('setValueString');

		$this->expectException(InvalidArgumentException::class);
		$this->settings->select($code);
	}

	public static function notCanonical(): array {
		return [
			'another offer' => ['PROMO_2026'],
			'lowercase' => ['sign_document_standard'],
			'padded' => [' SIGN_DOCUMENT_STANDARD'],
			'empty' => [''],
		];
	}

	/**
	 * @dataProvider ineligibleOffers
	 */
	public function testAnOfferThatCannotBeSoldNowIsNeverStored(\Throwable $failure): void {
		$this->resolver->method('resolve')->willThrowException($failure);
		$this->appConfig->expects($this->never())->method('setValueString');

		$this->expectException($failure::class);
		$this->settings->select('SIGN_DOCUMENT_DISCOUNTED');
	}

	public static function ineligibleOffers(): array {
		return [
			'does not exist' => [new OfferNotFoundException('Offer not found')],
			'retired, unpublished or outside its window' => [new OfferUnavailableException('not available')],
			'belongs to another product' => [new InvalidPurchaseIntentException('productCode does not belong to this offer')],
		];
	}

	public function testSelectionNeverTouchesThePricingAuthoritySwitch(): void {
		$this->resolver->method('resolve')->willReturn(new ResolvedOffer(new Offer(), new OfferVersion()));
		$this->appConfig->expects($this->never())->method('setValueBool');
		$this->appConfig->expects($this->once())->method('setValueString')
			->with(Application::APP_ID, 'credit_purchase_offer_code', 'SIGN_DOCUMENT_STANDARD');

		$this->settings->select('SIGN_DOCUMENT_STANDARD');
	}

	public function testAKeyStoredAsAnotherTypeIsRetypedOnSave(): void {
		$this->resolver->method('resolve')->willReturn(new ResolvedOffer(new Offer(), new OfferVersion()));
		$calls = 0;
		$this->appConfig->method('setValueString')->willReturnCallback(function () use (&$calls): bool {
			if (++$calls === 1) {
				throw new AppConfigTypeConflictException();
			}
			return true;
		});
		$this->appConfig->expects($this->once())->method('deleteKey')
			->with(Application::APP_ID, 'credit_purchase_offer_code');

		$this->settings->select('SIGN_DOCUMENT_STANDARD');

		$this->assertSame(2, $calls);
	}
}
