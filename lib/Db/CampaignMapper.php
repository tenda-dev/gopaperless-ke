<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Db;

use OCA\Libresign\Enum\Campaign\CampaignStatus;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\MultipleObjectsReturnedException;
use OCP\AppFramework\Db\QBMapper;
use OCP\DB\Exception;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * Uncached on purpose: status decides whether a Campaign accepts activity,
 * so readers must not see a stale copy.
 *
 * @template-extends QBMapper<Campaign>
 */
class CampaignMapper extends QBMapper {

	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'gopaperless_campaigns', Campaign::class);
	}

	/**
	 * @throws Exception
	 */
	public function findById(int $id): ?Campaign {
		return $this->findOne($this->selectById($id));
	}

	/**
	 * Locks the Campaign row. It is the serialisation point for lifecycle
	 * changes and for everything that must agree with them (configuration
	 * edits, cap-checked conversions). The caller must own the transaction.
	 *
	 * @throws Exception
	 */
	public function findByIdForUpdate(int $id): ?Campaign {
		return $this->findOne($this->selectById($id)->forUpdate());
	}

	/**
	 * @throws Exception
	 */
	public function findByUuid(string $uuid): ?Campaign {
		return $this->findOne($this->selectBy('uuid', $uuid));
	}

	/**
	 * The draft or active Campaign holding $code, if any. At most one can exist
	 * for a canonical code (the database enforces it through code_unique_key),
	 * and custom codes are unique for good, so the result is never ambiguous.
	 *
	 * There is deliberately no plain "find by code": several retired Campaigns
	 * may share a canonical code, so such a lookup would return an arbitrary one.
	 *
	 * @throws Exception
	 */
	public function findNonRetiredByCode(string $code): ?Campaign {
		$qb = $this->db->getQueryBuilder();
		$qb->select('c.*')
			->from($this->getTableName(), 'c')
			->where($qb->expr()->eq('c.code', $qb->createNamedParameter($code, IQueryBuilder::PARAM_STR)))
			->andWhere($qb->expr()->neq('c.status', $qb->createNamedParameter(CampaignStatus::RETIRED->value, IQueryBuilder::PARAM_STR)))
			->orderBy('c.id', 'DESC')
			->setMaxResults(1);

		return $this->findOne($qb);
	}

	/**
	 * Every Campaign that ever carried $code, newest first: the history of a
	 * canonical identity.
	 *
	 * @return list<Campaign>
	 * @throws Exception
	 */
	public function listByCode(string $code): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('c.*')
			->from($this->getTableName(), 'c')
			->where($qb->expr()->eq('c.code', $qb->createNamedParameter($code, IQueryBuilder::PARAM_STR)))
			->orderBy('c.id', 'DESC');

		return $this->findEntities($qb);
	}

	/**
	 * @return list<Campaign> newest first
	 * @throws Exception
	 */
	public function listAll(): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('c.*')
			->from($this->getTableName(), 'c')
			->orderBy('c.id', 'DESC');

		return $this->findEntities($qb);
	}

	/**
	 * @return list<Campaign> newest first
	 * @throws Exception
	 */
	public function listByStatus(CampaignStatus $status): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('c.*')
			->from($this->getTableName(), 'c')
			->where($qb->expr()->eq('c.status', $qb->createNamedParameter($status->value, IQueryBuilder::PARAM_STR)))
			->orderBy('c.id', 'DESC');

		return $this->findEntities($qb);
	}

	private function selectById(int $id): IQueryBuilder {
		$qb = $this->db->getQueryBuilder();
		$qb->select('c.*')
			->from($this->getTableName(), 'c')
			->where($qb->expr()->eq('c.id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)))
			->setMaxResults(1);

		return $qb;
	}

	private function selectBy(string $column, string $value): IQueryBuilder {
		$qb = $this->db->getQueryBuilder();
		$qb->select('c.*')
			->from($this->getTableName(), 'c')
			->where($qb->expr()->eq('c.' . $column, $qb->createNamedParameter($value, IQueryBuilder::PARAM_STR)))
			->setMaxResults(1);

		return $qb;
	}

	/**
	 * @throws Exception
	 */
	private function findOne(IQueryBuilder $qb): ?Campaign {
		try {
			return $this->findEntity($qb);
		} catch (DoesNotExistException|MultipleObjectsReturnedException) {
			return null;
		}
	}
}
