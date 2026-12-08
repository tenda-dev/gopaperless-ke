<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Db;

use OCP\DB\Exception;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * Per-inviter, per-UTC-day counters behind the referral abuse controls.
 *
 * Counters move only by a single conditional UPDATE, so the database decides
 * who takes the last slot. ensureRow() is separate so a caller already inside a
 * transaction can create the row beforehand: on PostgreSQL a failed INSERT
 * would otherwise abort that transaction.
 */
class ReferralDailyUsageMapper {
	public const ATTEMPTS = 'attempts';
	public const HANDOFFS = 'handoffs';
	public const REWARDABLES = 'rewardables';
	private const COLUMNS = [self::ATTEMPTS, self::HANDOFFS, self::REWARDABLES];
	private const TABLE = 'gopaperless_referral_daily_usage';

	public function __construct(
		private IDBConnection $db,
	) {
	}

	public static function dayOf(\DateTimeInterface $at): string {
		return \DateTimeImmutable::createFromInterface($at)->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d');
	}

	/**
	 * @throws Exception
	 */
	public function ensureRow(string $inviterUserId, string $day): void {
		$qb = $this->db->getQueryBuilder();
		$qb->select('id')->from(self::TABLE)
			->where($qb->expr()->eq('inviter_user_id', $qb->createNamedParameter($inviterUserId)))
			->andWhere($qb->expr()->eq('usage_day', $qb->createNamedParameter($day)))
			->setMaxResults(1);
		$result = $qb->executeQuery();
		$exists = $result->fetchOne() !== false;
		$result->closeCursor();
		if ($exists) {
			return;
		}

		$insert = $this->db->getQueryBuilder();
		$insert->insert(self::TABLE)->values([
			'inviter_user_id' => $insert->createNamedParameter($inviterUserId),
			'usage_day' => $insert->createNamedParameter($day),
			'attempts' => $insert->createNamedParameter(0, IQueryBuilder::PARAM_INT),
			'handoffs' => $insert->createNamedParameter(0, IQueryBuilder::PARAM_INT),
			'rewardables' => $insert->createNamedParameter(0, IQueryBuilder::PARAM_INT),
		]);
		try {
			$insert->executeStatement();
		} catch (Exception $e) {
			// Another request created it first; that is the row we wanted.
			if ($e->getReason() !== Exception::REASON_UNIQUE_CONSTRAINT_VIOLATION) {
				throw $e;
			}
		}
	}

	/**
	 * Takes one slot. $limit null means unlimited (the count still moves, so a
	 * limit set later sees real usage). The row must exist (ensureRow()).
	 *
	 * @return bool whether a slot was taken
	 * @throws Exception
	 */
	public function tryIncrement(string $inviterUserId, string $day, string $counter, ?int $limit): bool {
		$this->assertCounter($counter);
		$qb = $this->db->getQueryBuilder();
		$qb->update(self::TABLE)
			->set($counter, $qb->createFunction($qb->getColumnName($counter) . ' + 1'))
			->where($qb->expr()->eq('inviter_user_id', $qb->createNamedParameter($inviterUserId)))
			->andWhere($qb->expr()->eq('usage_day', $qb->createNamedParameter($day)));
		if ($limit !== null) {
			$qb->andWhere($qb->expr()->lt($counter, $qb->createNamedParameter($limit, IQueryBuilder::PARAM_INT)));
		}

		return $qb->executeStatement() === 1;
	}

	/**
	 * Gives a slot back (a send that failed). Never goes below zero.
	 *
	 * @throws Exception
	 */
	public function release(string $inviterUserId, string $day, string $counter): void {
		$this->assertCounter($counter);
		$qb = $this->db->getQueryBuilder();
		$qb->update(self::TABLE)
			->set($counter, $qb->createFunction($qb->getColumnName($counter) . ' - 1'))
			->where($qb->expr()->eq('inviter_user_id', $qb->createNamedParameter($inviterUserId)))
			->andWhere($qb->expr()->eq('usage_day', $qb->createNamedParameter($day)))
			->andWhere($qb->expr()->gt($counter, $qb->createNamedParameter(0, IQueryBuilder::PARAM_INT)));
		$qb->executeStatement();
	}

	private function assertCounter(string $counter): void {
		if (!in_array($counter, self::COLUMNS, true)) {
			throw new \InvalidArgumentException('Unknown counter');
		}
	}
}
