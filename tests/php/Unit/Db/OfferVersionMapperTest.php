<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Tests\Unit\Db;

use OCA\Libresign\Db\OfferVersion;
use OCA\Libresign\Db\OfferVersionMapper;
use OCA\Libresign\Enum\Offer\OfferType;
use OCP\DB\Exception;
use OCP\IDBConnection;
use OCP\Server;

/**
 * @group DB
 */
final class OfferVersionMapperTest extends \OCA\Libresign\Tests\Unit\TestCase {
	// Far outside any autoincrement range a test database will reach.
	private const OFFER_ID = 1900000001;

	private OfferVersionMapper $mapper;
	private IDBConnection $db;

	public function setUp(): void {
		parent::setUp();
		$this->mapper = Server::get(OfferVersionMapper::class);
		$this->db = Server::get(IDBConnection::class);
		$this->deleteTestRows();
	}

	public function tearDown(): void {
		$this->deleteTestRows();
		parent::tearDown();
	}

	public function testRoundTripKeepsMoneyAboveInt32AndNullSnapshots(): void {
		$version = $this->makeVersion(1);
		$version->setUnitAmount(3000000000);
		$inserted = $this->mapper->insert($version);

		$found = $this->mapper->findById($inserted->getId());

		$this->assertNotNull($found);
		$this->assertSame(3000000000, $found->getUnitAmount());
		$this->assertSame(OfferType::FLEXIBLE, $found->getQuantityModelEnum());
		$this->assertSame(1, $found->getQuantityStep());
		$this->assertNull($found->getBaseAmount());
		$this->assertNull($found->getDiscountAmount());
	}

	public function testFindByOfferAndVersionAndMaxVersion(): void {
		$this->assertSame(0, $this->mapper->maxVersionForOffer(self::OFFER_ID));

		$this->mapper->insert($this->makeVersion(1));
		$second = $this->mapper->insert($this->makeVersion(2));

		$this->assertSame(2, $this->mapper->maxVersionForOffer(self::OFFER_ID));
		$this->assertSame($second->getId(), $this->mapper->findByOfferAndVersion(self::OFFER_ID, 2)?->getId());
		$this->assertNull($this->mapper->findByOfferAndVersion(self::OFFER_ID, 3));
	}

	public function testDuplicateVersionNumberIsACatchableUniqueViolation(): void {
		$this->mapper->insert($this->makeVersion(1));

		try {
			$this->mapper->insert($this->makeVersion(1));
			$this->fail('Expected the unique (offer_id, version) index to reject the row');
		} catch (Exception $e) {
			$this->assertSame(Exception::REASON_UNIQUE_CONSTRAINT_VIOLATION, $e->getReason());
		}
	}

	private function makeVersion(int $number): OfferVersion {
		$version = new OfferVersion();
		$version->setOfferId(self::OFFER_ID);
		$version->setVersion($number);
		$version->setQuantityModelEnum(OfferType::FLEXIBLE);
		$version->setMinQuantity(5);
		$version->setMaxQuantity(100);
		$version->setUnitAmount(8000);
		$version->setCurrency('KES');
		$version->setPricingRule('{"type":"none"}');
		$version->setProductUsesPerUnit(1);
		return $version;
	}

	private function deleteTestRows(): void {
		// The mapper refuses deletes, so cleanup goes through the query builder.
		$qb = $this->db->getQueryBuilder();
		$qb->delete('gopaperless_offer_versions')
			->where($qb->expr()->eq('offer_id', $qb->createNamedParameter(self::OFFER_ID)));
		$qb->executeStatement();
	}
}
