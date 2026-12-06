<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Tests\Unit\Db;

use OCA\Libresign\Db\OfferVersion;
use OCA\Libresign\Enum\Offer\OfferType;
use PHPUnit\Framework\Attributes\DataProvider;

final class OfferVersionTest extends \OCA\Libresign\Tests\Unit\TestCase {

	public function testRowHydratesQuantityModelAndIntegerMoney(): void {
		$version = OfferVersion::fromRow([
			'id' => '1',
			'offer_id' => '7',
			'version' => '2',
			'offer_type' => 'FIXED',
			'min_quantity' => '50',
			'max_quantity' => '50',
			'quantity_step' => '1',
			'unit_amount' => '8000',
			'currency' => 'KES',
			'pricing_rule' => '{"type":"none"}',
			'product_uses_per_unit' => '1',
			'base_amount' => '400000',
			'discount_amount' => '0',
			'published_at' => '2026-01-01 00:00:00',
		]);

		$this->assertSame(OfferType::FIXED, $version->getQuantityModelEnum());
		$this->assertSame(8000, $version->getUnitAmount());
		$this->assertSame(400000, $version->getBaseAmount());
		$this->assertSame(0, $version->getDiscountAmount());
		$this->assertSame('offer_type', $version->propertyToColumn('quantityModel'));
	}

	public function testZeroDiscountIsPersistedAndAbsentDiscountStaysNull(): void {
		$fixed = new OfferVersion();
		$fixed->setDiscountAmount(0);
		$this->assertArrayHasKey('discountAmount', $fixed->getUpdatedFields());

		$flexible = new OfferVersion();
		$this->assertNull($flexible->getBaseAmount());
		$this->assertNull($flexible->getDiscountAmount());
		$this->assertArrayHasKey('publishedAt', $flexible->getUpdatedFields());
	}

	public function testHasNoActivationState(): void {
		foreach (['status', 'active', 'isActive', 'type', 'offerType'] as $property) {
			$this->assertFalse(property_exists(OfferVersion::class, $property), $property);
		}
	}

	public function testValidVersionPasses(): void {
		$this->expectNotToPerformAssertions();

		$this->validVersion()->validate();
	}

	#[DataProvider('invalidVersions')]
	public function testValidateRejects(string $setter, mixed $value): void {
		$version = $this->validVersion();
		$version->$setter($value);

		$this->expectException(\InvalidArgumentException::class);
		$version->validate();
	}

	public static function invalidVersions(): array {
		return [
			'no offer' => ['setOfferId', 0],
			'version zero' => ['setVersion', 0],
			'classification used as quantity model' => ['setQuantityModel', 'CREDIT_PACK'],
			'min zero' => ['setMinQuantity', 0],
			'max below min' => ['setMaxQuantity', 1],
			'step zero' => ['setQuantityStep', 0],
			'free unit' => ['setUnitAmount', 0],
			'bad currency' => ['setCurrency', 'KSH.'],
			'no pricing rule' => ['setPricingRule', ''],
			'no benefit' => ['setProductUsesPerUnit', 0],
			'negative base' => ['setBaseAmount', -1],
			'negative discount' => ['setDiscountAmount', -1],
		];
	}

	private function validVersion(): OfferVersion {
		$version = new OfferVersion();
		$version->setOfferId(1);
		$version->setVersion(1);
		$version->setQuantityModelEnum(OfferType::FLEXIBLE);
		$version->setMinQuantity(5);
		$version->setMaxQuantity(100);
		$version->setUnitAmount(8000);
		$version->setCurrency('KES');
		$version->setPricingRule('{"type":"none"}');
		$version->setProductUsesPerUnit(1);
		return $version;
	}
}
