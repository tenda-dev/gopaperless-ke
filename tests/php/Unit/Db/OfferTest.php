<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Tests\Unit\Db;

use OCA\Libresign\Db\Offer;
use OCA\Libresign\Enum\Offer\OfferClassification;
use OCA\Libresign\Enum\Offer\OfferStatus;
use PHPUnit\Framework\Attributes\DataProvider;

final class OfferTest extends \OCA\Libresign\Tests\Unit\TestCase {

	public function testTypeColumnMapsToClassification(): void {
		$offer = Offer::fromRow([
			'id' => '7',
			'code' => 'PACK_50',
			'type' => 'CREDIT_PACK',
			'product_code' => 'SIGN_DOCUMENT',
			'status' => 'active',
			'current_version_id' => '3',
			'starts_at' => '2026-01-01 00:00:00',
			'ends_at' => null,
			'created_at' => '2026-01-01 00:00:00',
			'updated_at' => '2026-01-02 00:00:00',
		]);

		$this->assertSame(OfferClassification::CREDIT_PACK, $offer->getClassificationEnum());
		$this->assertSame(OfferStatus::ACTIVE, $offer->getStatusEnum());
		$this->assertSame(3, $offer->getCurrentVersionId());
		$this->assertNull($offer->getEndsAt());
		$this->assertSame('type', $offer->propertyToColumn('classification'));
		$this->assertSame([], $offer->getUpdatedFields());
	}

	public function testBareTypeAccessorDoesNotExist(): void {
		$this->expectException(\BadFunctionCallException::class);

		(new Offer())->getType();
	}

	public function testNewOfferMarksTimestampsForInsert(): void {
		$fields = (new Offer())->getUpdatedFields();

		$this->assertArrayHasKey('createdAt', $fields);
		$this->assertArrayHasKey('updatedAt', $fields);
		$this->assertSame(OfferStatus::DRAFT, (new Offer())->getStatusEnum());
	}

	public function testValidOfferPasses(): void {
		$this->expectNotToPerformAssertions();

		$this->validOffer()->validate();
	}

	#[DataProvider('invalidOffers')]
	public function testValidateRejects(string $setter, mixed $value): void {
		$offer = $this->validOffer();
		$offer->$setter($value);

		$this->expectException(\InvalidArgumentException::class);
		$offer->validate();
	}

	public static function invalidOffers(): array {
		return [
			'empty code' => ['setCode', ''],
			'code too long' => ['setCode', str_repeat('a', 65)],
			'unknown classification' => ['setClassification', 'FIXED'],
			'empty product code' => ['setProductCode', ''],
			'unknown status' => ['setStatus', 'published'],
			'window ends before it starts' => ['setEndsAt', '2025-01-01 00:00:00'],
		];
	}

	private function validOffer(): Offer {
		$offer = new Offer();
		$offer->setCode('PACK_50');
		$offer->setClassificationEnum(OfferClassification::CREDIT_PACK);
		$offer->setProductCode('SIGN_DOCUMENT');
		$offer->setStartsAt('2026-01-01 00:00:00');
		return $offer;
	}
}
