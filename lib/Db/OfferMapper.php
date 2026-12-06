<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Db;

use OCA\Libresign\Enum\Offer\OfferStatus;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\MultipleObjectsReturnedException;
use OCP\AppFramework\Db\QBMapper;
use OCP\DB\Exception;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * Uncached on purpose: current_version_id and status decide what may be sold,
 * so readers must not see a stale copy.
 *
 * @template-extends QBMapper<Offer>
 */
class OfferMapper extends QBMapper {

	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'gopaperless_offers', Offer::class);
	}

	/**
	 * @throws Exception
	 */
	public function findById(int $id): ?Offer {
		return $this->findOne($this->selectById($id));
	}

	/**
	 * Locks the Offer identity row so that publications of one Offer serialise.
	 * The caller must own the transaction.
	 *
	 * @throws Exception
	 */
	public function findByIdForUpdate(int $id): ?Offer {
		return $this->findOne($this->selectById($id)->forUpdate());
	}

	/**
	 * @throws Exception
	 */
	public function findByCode(string $code): ?Offer {
		$qb = $this->db->getQueryBuilder();
		$qb->select('o.*')
			->from($this->getTableName(), 'o')
			->where($qb->expr()->eq('o.code', $qb->createNamedParameter($code, IQueryBuilder::PARAM_STR)))
			->setMaxResults(1);

		return $this->findOne($qb);
	}

	/**
	 * Filters on lifecycle status only; the starts_at/ends_at window is not
	 * applied, so an `active` result is not necessarily purchasable now.
	 *
	 * @return list<Offer>
	 * @throws Exception
	 */
	public function listByStatus(OfferStatus $status): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('o.*')
			->from($this->getTableName(), 'o')
			->where($qb->expr()->eq('o.status', $qb->createNamedParameter($status->value, IQueryBuilder::PARAM_STR)))
			->orderBy('o.id', 'ASC');

		return $this->findEntities($qb);
	}

	private function selectById(int $id): IQueryBuilder {
		$qb = $this->db->getQueryBuilder();
		$qb->select('o.*')
			->from($this->getTableName(), 'o')
			->where($qb->expr()->eq('o.id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)))
			->setMaxResults(1);

		return $qb;
	}

	/**
	 * @throws Exception
	 */
	private function findOne(IQueryBuilder $qb): ?Offer {
		try {
			return $this->findEntity($qb);
		} catch (DoesNotExistException|MultipleObjectsReturnedException) {
			return null;
		}
	}
}
