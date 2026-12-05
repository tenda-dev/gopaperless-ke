<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Db;

use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\Entity;
use OCP\AppFramework\Db\MultipleObjectsReturnedException;
use OCP\AppFramework\Db\QBMapper;
use OCP\DB\Exception;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * Insert and read only. Payments reference version rows indefinitely, so the
 * inherited write paths other than insert() are closed.
 *
 * @template-extends QBMapper<OfferVersion>
 */
class OfferVersionMapper extends QBMapper {

	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'gopaperless_offer_versions', OfferVersion::class);
	}

	#[\Override]
	public function update(Entity $entity): Entity {
		throw new \LogicException('OfferVersion is immutable; publish a new version instead');
	}

	#[\Override]
	public function insertOrUpdate(Entity $entity): Entity {
		throw new \LogicException('OfferVersion is immutable; use insert()');
	}

	#[\Override]
	public function delete(Entity $entity): Entity {
		throw new \LogicException('OfferVersion rows are never deleted');
	}

	/**
	 * @throws Exception
	 */
	public function findById(int $id): ?OfferVersion {
		$qb = $this->db->getQueryBuilder();
		$qb->select('v.*')
			->from($this->getTableName(), 'v')
			->where($qb->expr()->eq('v.id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)))
			->setMaxResults(1);

		return $this->findOne($qb);
	}

	/**
	 * @throws Exception
	 */
	public function findByOfferAndVersion(int $offerId, int $version): ?OfferVersion {
		$qb = $this->db->getQueryBuilder();
		$qb->select('v.*')
			->from($this->getTableName(), 'v')
			->where(
				$qb->expr()->eq('v.offer_id', $qb->createNamedParameter($offerId, IQueryBuilder::PARAM_INT)),
				$qb->expr()->eq('v.version', $qb->createNamedParameter($version, IQueryBuilder::PARAM_INT)),
			)
			->setMaxResults(1);

		return $this->findOne($qb);
	}

	/**
	 * Highest published version number, or 0 when none exists.
	 *
	 * This read takes no lock. Under snapshot isolation it can be stale even
	 * while the Offer row is locked, so the unique (offer_id, version) index
	 * remains the guarantee against duplicate numbers.
	 *
	 * @throws Exception
	 */
	public function maxVersionForOffer(int $offerId): int {
		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->func()->max('version'))
			->from($this->getTableName())
			->where($qb->expr()->eq('offer_id', $qb->createNamedParameter($offerId, IQueryBuilder::PARAM_INT)));

		$result = $qb->executeQuery();
		$max = $result->fetchOne();
		$result->closeCursor();

		// MAX() over no rows yields NULL.
		return (int)$max;
	}

	/**
	 * @throws Exception
	 */
	private function findOne(IQueryBuilder $qb): ?OfferVersion {
		try {
			return $this->findEntity($qb);
		} catch (DoesNotExistException|MultipleObjectsReturnedException) {
			return null;
		}
	}
}
