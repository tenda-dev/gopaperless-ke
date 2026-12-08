<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Tests\Unit\Db;

use OCA\Libresign\Db\Offer;
use OCA\Libresign\Db\OfferMapper;
use OCA\Libresign\Enum\Offer\OfferClassification;
use OCA\Libresign\Enum\Offer\OfferStatus;
use OCP\IDBConnection;
use OCP\Server;

/**
 * @group DB
 */
final class OfferMapperTest extends \OCA\Libresign\Tests\Unit\TestCase {
	private const CODE_PREFIX = 'OFFERMAPTEST_';

	private OfferMapper $mapper;
	private IDBConnection $db;

	public function setUp(): void {
		parent::setUp();
		$this->mapper = Server::get(OfferMapper::class);
		$this->db = Server::get(IDBConnection::class);
		$this->deleteTestRows();
	}

	public function tearDown(): void {
		$this->deleteTestRows();
		parent::tearDown();
	}

	public function testInsertAndFindRoundTrip(): void {
		$inserted = $this->mapper->insert($this->makeOffer('ROUNDTRIP'));

		$byId = $this->mapper->findById($inserted->getId());
		$byCode = $this->mapper->findByCode(self::CODE_PREFIX . 'ROUNDTRIP');

		$this->assertNotNull($byId);
		$this->assertNotNull($byCode);
		$this->assertSame($inserted->getId(), $byCode->getId());
		$this->assertSame(OfferClassification::CREDIT_PACK, $byId->getClassificationEnum());
		$this->assertSame(OfferStatus::DRAFT, $byId->getStatusEnum());
		$this->assertNull($byId->getCurrentVersionId());
	}

	public function testMissingRowsReturnNull(): void {
		$this->assertNull($this->mapper->findById(2000000000));
		$this->assertNull($this->mapper->findByCode(self::CODE_PREFIX . 'ABSENT'));
	}

	public function testFindByIdForUpdateInsideTransaction(): void {
		$inserted = $this->mapper->insert($this->makeOffer('LOCK'));

		$this->db->beginTransaction();
		try {
			$locked = $this->mapper->findByIdForUpdate($inserted->getId());
			$this->assertNotNull($locked);
			$this->assertSame($inserted->getId(), $locked->getId());
		} finally {
			$this->db->rollBack();
		}
	}

	public function testListByStatusFilters(): void {
		$draft = $this->mapper->insert($this->makeOffer('DRAFT'));
		$retired = $this->makeOffer('RETIRED');
		$retired->setStatusEnum(OfferStatus::RETIRED);
		$retired = $this->mapper->insert($retired);

		$ids = array_map(
			static fn (Offer $offer): int => $offer->getId(),
			$this->mapper->listByStatus(OfferStatus::RETIRED),
		);

		$this->assertContains($retired->getId(), $ids);
		$this->assertNotContains($draft->getId(), $ids);
	}

	private function makeOffer(string $suffix): Offer {
		$offer = new Offer();
		$offer->setCode(self::CODE_PREFIX . $suffix);
		$offer->setClassificationEnum(OfferClassification::CREDIT_PACK);
		$offer->setProductCode('SIGN_DOCUMENT');
		return $offer;
	}

	private function deleteTestRows(): void {
		$qb = $this->db->getQueryBuilder();
		$qb->delete('gopaperless_offers')
			->where($qb->expr()->like('code', $qb->createNamedParameter(
				$this->db->escapeLikeParameter(self::CODE_PREFIX) . '%'
			)));
		$qb->executeStatement();
	}
}
