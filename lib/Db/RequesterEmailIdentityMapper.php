<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
namespace OCA\Libresign\Db;

use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\QBMapper;
use OCP\IDBConnection;

/** @template-extends QBMapper<RequesterEmailIdentity> */
class RequesterEmailIdentityMapper extends QBMapper {
	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'gopaperless_requester_identity', RequesterEmailIdentity::class);
	}
	public function findByUserAndNormalizedEmail(string $userId, string $normalizedEmail): ?RequesterEmailIdentity {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->eq('normalized_email', $qb->createNamedParameter($normalizedEmail)))
			->setMaxResults(1);
		try {
			/** @var RequesterEmailIdentity */
			return $this->findEntity($qb);
		} catch (DoesNotExistException) {
			return null;
		}
	}
	/** @return list<RequesterEmailIdentity> */
	public function findByUser(string $userId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->orderBy('identity_type', 'ASC')->addOrderBy('normalized_email', 'ASC');
		/** @var list<RequesterEmailIdentity> */
		return $this->findEntities($qb);
	}
	/** @return list<RequesterEmailIdentity> */
	public function findActiveByNormalizedEmail(string $normalizedEmail): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('normalized_email', $qb->createNamedParameter($normalizedEmail)))
			->andWhere($qb->expr()->isNull('invalidate_at'));
		/** @var list<RequesterEmailIdentity> */
		return $this->findEntities($qb);
	}
}
