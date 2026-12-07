<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Tests\Unit\Service\Offer;

use OCA\Libresign\Db\Offer;
use OCA\Libresign\Db\OfferMapper;
use OCA\Libresign\Db\OfferVersion;
use OCA\Libresign\Db\OfferVersionMapper;
use OCA\Libresign\Db\Product;
use OCA\Libresign\Db\ProductMapper;
use OCA\Libresign\Enum\Offer\OfferStatus;
use OCA\Libresign\Enum\Offer\OfferType;
use OCA\Libresign\Exception\Offer\InvalidOfferTermsException;
use OCA\Libresign\Exception\Offer\OfferNotPublishableException;
use OCA\Libresign\Exception\Offer\StaleOfferVersionException;
use OCA\Libresign\Service\Offer\OfferPublicationService;
use OCA\Libresign\Service\Offer\OfferVersionTerms;
use OCA\Libresign\Service\Offer\OfferVersionValidator;
use OCP\IDBConnection;
use PHPUnit\Framework\MockObject\MockObject;

final class OfferPublicationServiceTest extends \OCA\Libresign\Tests\Unit\TestCase {
	private OfferMapper&MockObject $offers;
	private OfferVersionMapper&MockObject $versions;
	private ProductMapper&MockObject $products;
	private IDBConnection&MockObject $db;
	private OfferPublicationService $service;
	/** @var list<string> */
	private array $calls = [];

	public function setUp(): void {
		parent::setUp();
		$this->calls = [];
		$this->offers = $this->createMock(OfferMapper::class);
		$this->versions = $this->createMock(OfferVersionMapper::class);
		$this->products = $this->createMock(ProductMapper::class);
		$this->db = $this->createMock(IDBConnection::class);
		foreach (['beginTransaction', 'commit', 'rollBack'] as $method) {
			$this->db->method($method)->willReturnCallback(function () use ($method): void {
				$this->calls[] = $method;
			});
		}
		$this->service = new OfferPublicationService(
			$this->offers,
			$this->versions,
			$this->products,
			new OfferVersionValidator(),
			$this->db,
		);
	}

	public function testPublishesAndRepointsInOneTransactionLockingFirst(): void {
		$offer = $this->offer();
		$this->wire($offer, maxVersion: 2);

		$version = $this->service->publish(7, null, $this->fixedTerms());

		$this->assertSame(
			['beginTransaction', 'lockOffer', 'readProduct', 'maxVersion', 'insertVersion', 'updateOffer', 'commit'],
			$this->calls,
		);
		$this->assertSame(3, $version->getVersion());
		$this->assertSame(400000, $version->getBaseAmount());
		$this->assertSame(40000, $version->getDiscountAmount());
		$this->assertSame(3, $version->getProductUsesPerUnit());
		$this->assertSame(101, $offer->getCurrentVersionId());
		$this->assertSame(OfferStatus::ACTIVE, $offer->getStatusEnum());
	}

	public function testFlexibleVersionStoresNoSnapshotsAndTheAuthoredStrategy(): void {
		$this->wire($this->offer());
		$rule = '{"type":"tiered","strategy":"WHOLE_ORDER","tiers":[{"minQty":10,"maxQty":null,"percentBps":500}]}';

		$version = $this->service->publish(7, null, new OfferVersionTerms(OfferType::FLEXIBLE, 5, 100, 8000, $rule, 'KES', 5));

		$this->assertNull($version->getBaseAmount());
		$this->assertNull($version->getDiscountAmount());
		$this->assertSame(5, $version->getQuantityStep());
		$this->assertStringContainsString('"strategy":"WHOLE_ORDER"', $version->getPricingRule());
	}

	public function testATieredRuleWithoutAStrategyIsRefusedAtPublicationAndNothingIsWritten(): void {
		$this->wire($this->offer());
		$this->versions->expects($this->never())->method('insert');
		$rule = '{"type":"tiered","tiers":[{"minQty":10,"maxQty":null,"percentBps":500}]}';

		$this->expectException(\OCA\Libresign\Exception\Offer\InvalidOfferTermsException::class);
		$this->expectExceptionMessage('explicit strategy');

		$this->service->publish(7, null, new OfferVersionTerms(OfferType::FLEXIBLE, 5, 100, 8000, $rule, 'KES', 5));
	}

	public function testSecondPublisherFromTheSameStartingPointIsRejected(): void {
		$offer = $this->offer();
		$this->wire($offer);
		$this->versions->expects($this->once())->method('insert');

		$this->service->publish(7, null, $this->fixedTerms());
		$this->calls = [];

		try {
			$this->service->publish(7, null, $this->fixedTerms());
			$this->fail('Expected a stale publication');
		} catch (StaleOfferVersionException $e) {
			$this->assertNull($e->getExpectedVersionId());
			$this->assertSame(101, $e->getActualVersionId());
		}
		$this->assertSame(['beginTransaction', 'lockOffer', 'rollBack'], $this->calls);
	}

	public function testRepublishFromTheCurrentVersionRepoints(): void {
		$offer = $this->offer();
		$offer->setCurrentVersionId(55);
		$offer->setStatusEnum(OfferStatus::ACTIVE);
		$this->wire($offer, maxVersion: 1);

		$this->service->publish(7, 55, $this->fixedTerms());

		$this->assertSame(101, $offer->getCurrentVersionId());
	}

	public function testRetiredOfferIsRejected(): void {
		$offer = $this->offer();
		$offer->setStatusEnum(OfferStatus::RETIRED);
		$this->wire($offer);
		$this->versions->expects($this->never())->method('insert');

		$this->expectException(OfferNotPublishableException::class);
		$this->service->publish(7, null, $this->fixedTerms());
	}

	public function testMissingOfferIsRejected(): void {
		$this->expectException(OfferNotPublishableException::class);

		$this->service->publish(7, null, $this->fixedTerms());
	}

	public function testInvalidTermsRollBackBeforeAnyWrite(): void {
		$this->wire($this->offer());
		$this->versions->expects($this->never())->method('insert');
		$this->offers->expects($this->never())->method('update');

		try {
			$this->service->publish(7, null, new OfferVersionTerms(OfferType::FIXED, 1, 1, 8000, '{"type":"percent","percentBps":10000}'));
			$this->fail('Expected invalid terms');
		} catch (InvalidOfferTermsException) {
			$this->assertSame(['beginTransaction', 'lockOffer', 'readProduct', 'rollBack'], $this->calls);
		}
	}

	public function testMissingProductIsNotCreated(): void {
		$this->offers->method('findByIdForUpdate')->willReturn($this->offer());
		$this->versions->expects($this->never())->method('insert');

		$this->expectException(InvalidOfferTermsException::class);
		$this->service->publish(7, null, $this->fixedTerms());
	}

	public function testFailureRepointingRollsBackTheInsertedVersion(): void {
		$this->wire($this->offer(), updateFails: true);

		try {
			$this->service->publish(7, null, $this->fixedTerms());
			$this->fail('Expected the update failure to propagate');
		} catch (\RuntimeException $e) {
			$this->assertSame('update failed', $e->getMessage());
		}
		$this->assertContains('insertVersion', $this->calls);
		$this->assertContains('rollBack', $this->calls);
		$this->assertNotContains('commit', $this->calls);
	}

	private function wire(Offer $offer, int $maxVersion = 0, bool $updateFails = false): void {
		$product = new Product();
		$product->setUses(3);

		$this->offers->method('findByIdForUpdate')->willReturnCallback(function () use ($offer): Offer {
			$this->calls[] = 'lockOffer';
			return $offer;
		});
		$this->offers->method('update')->willReturnCallback(function (Offer $updated) use ($updateFails): Offer {
			$this->calls[] = 'updateOffer';
			if ($updateFails) {
				throw new \RuntimeException('update failed');
			}
			return $updated;
		});
		$this->products->method('findDefaultByCode')->willReturnCallback(function () use ($product): Product {
			$this->calls[] = 'readProduct';
			return $product;
		});
		$this->versions->method('maxVersionForOffer')->willReturnCallback(function () use ($maxVersion): int {
			$this->calls[] = 'maxVersion';
			return $maxVersion;
		});
		$this->versions->method('insert')->willReturnCallback(function (OfferVersion $version): OfferVersion {
			$this->calls[] = 'insertVersion';
			$version->setId(101);
			return $version;
		});
	}

	private function offer(): Offer {
		$offer = new Offer();
		$offer->setId(7);
		$offer->setProductCode('SIGN_DOCUMENT');
		return $offer;
	}

	private function fixedTerms(): OfferVersionTerms {
		return new OfferVersionTerms(OfferType::FIXED, 50, 50, 8000, '{"type":"percent","percentBps":1000}');
	}
}
