<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2020-2024 LibreCode coop and contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Db;

use OCA\Libresign\Enum\FileStatus;
use OCA\Libresign\Enum\SignRequestStatus;
use OCA\Libresign\Helper\Pagination;
use OCA\Libresign\Service\IdentifyMethod\IIdentifyMethod;
use OCA\Libresign\Service\IdentifyMethodService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\Entity;
use OCP\AppFramework\Db\MultipleObjectsReturnedException;
use OCP\DB\Exception;
use OCP\DB\QueryBuilder\IParameter;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\ICacheFactory;
use OCP\IDBConnection;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\IUser;

/**
 * Class SignRequestMapper
 *
 * @package OCA\Libresign\DB
 * @template-extends CachedQBMapper<SignRequest>
 */
class SignRequestMapper extends CachedQBMapper {
	private bool $firstNotification = false;

	public function __construct(
		IDBConnection $db,
		protected IL10N $l10n,
		protected FileMapper $fileMapper,
		private IURLGenerator $urlGenerator,
		ICacheFactory $cacheFactory,
	) {
		parent::__construct($db, $cacheFactory, 'libresign_sign_request');
	}

	#[\Override]
	public function update(Entity $entity): SignRequest {
		$entityId = $entity->getId();
		if ($entityId !== null) {
			$cached = $this->cacheGet('id:' . $entityId);
			if ($cached instanceof SignRequest) {
				$uuid = $cached->getUuid();
				if ($uuid !== '') {
					$this->cacheRemove('uuid:' . $uuid);
				}
			}
		}
		/** @var SignRequest */
		return parent::update($entity);
	}

	#[\Override]
	protected function cacheEntity(Entity $entity): void {
		parent::cacheEntity($entity);
		if ($entity instanceof SignRequest) {
			$uuid = $entity->getUuid();
			if ($uuid !== '') {
				$this->cacheSet('uuid:' . $uuid, $entity->getId());
			}
		}
	}

	/**
	 * @return boolean true when is the first notification
	 */
	public function incrementNotificationCounter(SignRequest $signRequest, string $method): bool {
		$this->db->beginTransaction();
		try {
			// Read the notification metadata after acquiring the row lock. An unlocked
			// read could race with settlement and overwrite entitlement_consumed using
			// a stale metadata snapshot.
			$fromDatabase = $this->findByIdForUpdate($signRequest->getId());
			if ($fromDatabase === null) {
				$this->db->rollBack();
				return $this->firstNotification;
			}
			$metadata = $fromDatabase->getMetadata();
			if (!isset($metadata['notify'])) {
				$this->firstNotification = true;
			}

			$notificationEntry = [
				'method' => $method,
				'date' => time(),
			];

			if (!empty($fromDatabase->getDescription())) {
				$notificationEntry['description'] = $fromDatabase->getDescription();
			}

			$metadata['notify'][] = $notificationEntry;
			$fromDatabase->setMetadata($metadata);
			$this->update($fromDatabase);
			$this->db->commit();
		} catch (\Throwable) {
			$this->db->rollBack();
		}
		return $this->firstNotification;
	}

	/**
	 * Get sign request by UUID
	 *
	 * @throws DoesNotExistException
	 */
	public function getByUuid(string $uuid): SignRequest {
		if ($uuid !== '') {
			$cachedId = $this->cacheGet('uuid:' . $uuid);
			if (is_int($cachedId) || (is_string($cachedId) && ctype_digit($cachedId))) {
				return $this->getById((int)$cachedId);
			}
		}
		$qb = $this->db->getQueryBuilder();

		$qb->select('*')
			->from($this->getTableName())
			->where(
				$qb->expr()->eq('uuid', $qb->createNamedParameter($uuid))
			);
		/** @var SignRequest */
		$signRequest = $this->findEntity($qb);
		$this->cacheEntity($signRequest);
		return $signRequest;
	}

	/**
	 * @throws DoesNotExistException
	 */
	public function getByUuidUncached(string $uuid): SignRequest {
		$qb = $this->db->getQueryBuilder();

		$qb->select('*')
			->from($this->getTableName())
			->where(
				$qb->expr()->eq('uuid', $qb->createNamedParameter($uuid))
			);

		/** @var SignRequest */
		return $this->findEntity($qb);
	}

	public function getByEmailAndFileId(string $email, int $fileId): SignRequest {
		$qb = $this->db->getQueryBuilder();

		$qb->select('*')
			->from($this->getTableName())
			->where(
				$qb->expr()->eq('email', $qb->createNamedParameter($email))
			)
			->andWhere(
				$qb->expr()->eq('file_id', $qb->createNamedParameter($fileId, IQueryBuilder::PARAM_INT))
			);
		/** @var SignRequest */
		$signRequest = $this->findEntity($qb);
		$this->cacheEntity($signRequest);
		return $signRequest;
	}

	/**
	 * Resolve a sign request on a file by a raw identify-method (key, value) pair,
	 * returning null when none matches (for conflict/idempotency checks in the
	 * requester reconciliation). Identity lives in libresign_identify_method, so
	 * this joins on it rather than the legacy sign_request.email column.
	 */
	public function getByIdentifierAndFileId(string $identifierKey, string $identifierValue, int $fileId): ?SignRequest {
		$qb = $this->db->getQueryBuilder();
		$qb->select('sr.*')
			->from($this->getTableName(), 'sr')
			->join('sr', 'libresign_identify_method', 'im', 'sr.id = im.sign_request_id')
			->where($qb->expr()->eq('im.identifier_key', $qb->createNamedParameter($identifierKey)))
			->andWhere($qb->expr()->eq('im.identifier_value', $qb->createNamedParameter($identifierValue)))
			->andWhere($qb->expr()->eq('sr.file_id', $qb->createNamedParameter($fileId, IQueryBuilder::PARAM_INT)))
			->setMaxResults(1);
		try {
			return $this->findEntity($qb);
		} catch (DoesNotExistException|MultipleObjectsReturnedException) {
			return null;
		}
	}

	public function getByIdentifyMethodAndFileId(IIdentifyMethod $identifyMethod, int $fileId): SignRequest {
		$qb = $this->db->getQueryBuilder();
		$qb->select('sr.*')
			->from($this->getTableName(), 'sr')
			->join('sr', 'libresign_identify_method', 'im', 'sr.id = im.sign_request_id')
			->where($qb->expr()->eq('im.identifier_key', $qb->createNamedParameter($identifyMethod->getEntity()->getIdentifierKey())))
			->andWhere($qb->expr()->eq('im.identifier_value', $qb->createNamedParameter($identifyMethod->getEntity()->getIdentifierValue())))
			->andWhere($qb->expr()->eq('sr.file_id', $qb->createNamedParameter($fileId, IQueryBuilder::PARAM_INT)));
		$cursor = $qb->executeQuery();
		$signRequests = [];
		while ($row = $cursor->fetch()) {
			$signRequests[] = SignRequest::fromRow($row);
		}
		$cursor->closeCursor();
		if (empty($signRequests)) {
			throw new DoesNotExistException('Sign request not found');
		}

		// Prefer the active pending sign request when duplicates exist, then the
		// newest draft, then any other record. This prevents a stale draft or
		// signed duplicate from being used for signing/update.
		usort($signRequests, function (SignRequest $a, SignRequest $b): int {
			$statusA = $a->getStatus();
			$statusB = $b->getStatus();
			$ableA = $statusA === SignRequestStatus::ABLE_TO_SIGN->value ? 0 : 1;
			$ableB = $statusB === SignRequestStatus::ABLE_TO_SIGN->value ? 0 : 1;
			if ($ableA !== $ableB) {
				return $ableA <=> $ableB;
			}
			$draftA = $statusA === SignRequestStatus::DRAFT->value ? 0 : 1;
			$draftB = $statusB === SignRequestStatus::DRAFT->value ? 0 : 1;
			if ($draftA !== $draftB) {
				return $draftB <=> $draftA;
			}
			return ($b->getId() ?? 0) <=> ($a->getId() ?? 0);
		});

		$signRequest = reset($signRequests);
		$this->cacheEntity($signRequest);
		return $signRequest;
	}

	/**
	 * Returns unsigned sign requests for public-workflow email signers matching
	 * the given email address.
	 *
	 * Restricts results to public workflows so ordinary authenticated signing
	 * requests are not affected by signer reconciliation.
	 *
	 * @return int[]
	 */
	public function findUnsignedPublicWorkflowSignRequestIdsByEmail(string $email): array {
		$qb = $this->db->getQueryBuilder();
		$qb->selectDistinct('sr.id')
			->from($this->getTableName(), 'sr')
			->join('sr', 'libresign_identify_method', 'im', $qb->expr()->eq('im.sign_request_id', 'sr.id'))
			->join('sr', 'libresign_file', 'f', $qb->expr()->eq('sr.file_id', 'f.id'))
			->join('f', 'gopaperless_public_workflows', 'pw', $qb->expr()->eq('pw.file_uuid', 'f.uuid'))
			->where($qb->expr()->eq('im.identifier_key', $qb->createNamedParameter('email')))
			->andWhere($qb->expr()->eq('im.identifier_value', $qb->createNamedParameter($email)))
			->andWhere($qb->expr()->isNull('sr.signed'));
		$ids = [];
		$result = $qb->executeQuery();
		while ($row = $result->fetch()) {
			$ids[] = (int)$row['id'];
		}
		$result->closeCursor();
		return $ids;
	}

	/**
	 * Get all signers by fileId
	 *
	 * @return SignRequest[]
	 */
	public function getByFileId(int $fileId): array {
		$qb = $this->db->getQueryBuilder();

		$qb->select('*')
			->from($this->getTableName())
			->where(
				$qb->expr()->eq('file_id', $qb->createNamedParameter($fileId, IQueryBuilder::PARAM_INT))
			);
		/** @var SignRequest[] */
		$signers = $this->findEntities($qb);
		foreach ($signers as $signRequest) {
			$this->cacheEntity($signRequest);
		}
		return $signers;
	}

	/**
	 * @throws DoesNotExistException
	 */
	public function getById(int $signRequestId): SignRequest {
		$cached = $this->cacheGet('id:' . $signRequestId);
		if ($cached instanceof SignRequest) {
			return $cached;
		}
		$qb = $this->db->getQueryBuilder();

		$qb->select('*')
			->from($this->getTableName())
			->where(
				$qb->expr()->eq('id', $qb->createNamedParameter($signRequestId, IQueryBuilder::PARAM_INT))
			);

		/** @var SignRequest */
		$signRequest = $this->findEntity($qb);
		$this->cacheEntity($signRequest);
		return $signRequest;
	}

	/**
	 * Get sign requests of child files from an envelope for the same signer
	 *
	 * @return SignRequest[]
	 */
	public function getByEnvelopeChildrenAndIdentifyMethod(int $parentFileId, int $signRequestId): array {
		$qb = $this->db->getQueryBuilder();

		$qb->select('sr.*')
			->from('libresign_file', 'f')
			->innerJoin('f', $this->getTableName(), 'sr', $qb->expr()->eq('sr.file_id', 'f.id'))
			->innerJoin('sr', 'libresign_identify_method', 'im', $qb->expr()->eq('im.sign_request_id', 'sr.id'))
			->innerJoin('im', 'libresign_identify_method', 'im2',
				$qb->expr()->andX(
					$qb->expr()->eq('im2.sign_request_id', $qb->createNamedParameter($signRequestId, IQueryBuilder::PARAM_INT)),
					$qb->expr()->eq('im2.identifier_key', 'im.identifier_key'),
					$qb->expr()->eq('im2.identifier_value', 'im.identifier_value')
				)
			)
			->where(
				$qb->expr()->eq('f.parent_file_id', $qb->createNamedParameter($parentFileId, IQueryBuilder::PARAM_INT))
			);

		/** @var SignRequest[] */
		$signRequests = $this->findEntities($qb);
		foreach ($signRequests as $signRequest) {
			$this->cacheEntity($signRequest);
		}
		return $signRequests;
	}

	/**
	 * @return \Generator<IdentifyMethod>
	 */
	public function findRemindersCandidates(): \Generator {
		$qb = $this->db->getQueryBuilder();
		$qb->select(
			'sr.id AS sr_id',
			'sr.file_id AS sr_file_id',
			'sr.uuid AS sr_uuid',
			'sr.display_name AS sr_display_name',
			'sr.description AS sr_description',
			'sr.metadata AS sr_metadata',
			'sr.signed_hash AS sr_signed_hash',
			'sr.created_at AS sr_created_at',
			'sr.signed AS sr_signed',

			'im.id AS im_id',
			'im.mandatory AS im_mandatory',
			'im.code AS im_code',
			'im.identifier_key AS im_identifier_key',
			'im.identifier_value AS im_identifier_value',
			'im.attempts AS im_attempts',
			'im.identified_at_date AS im_identified_at_date',
			'im.last_attempt_date AS im_last_attempt_date',
			'im.sign_request_id AS im_sign_request_id',
			'im.metadata AS im_metadata',
		)
			->from('libresign_sign_request', 'sr')
			->join('sr', 'libresign_identify_method', 'im', 'sr.id = im.sign_request_id')
			->join('sr', 'libresign_file', 'f', 'sr.file_id = f.id')
			->where($qb->expr()->isNull('sr.signed'))
			->andWhere($qb->expr()->neq('im.identifier_value', $qb->createNamedParameter('deleted_users')))
			->andWhere($qb->expr()->in('f.status', $qb->createNamedParameter([
				FileStatus::ABLE_TO_SIGN->value,
				FileStatus::PARTIAL_SIGNED->value
			], IQueryBuilder::PARAM_INT_ARRAY)))
			->setParameter('st', [1,2], IQueryBuilder::PARAM_INT_ARRAY)
			->orderBy('sr.id', 'ASC');

		$result = $qb->executeQuery();
		try {
			/** @var array<string, mixed> $row */
			while ($row = $result->fetch()) {
				$signRequest = new SignRequest();
				$identifyMethod = new IdentifyMethod();
				foreach ($row as $key => $value) {
					$prop = $identifyMethod->columnToProperty(substr($key, 3));
					if (str_starts_with($key, 'sr_')) {
						$signRequest->{'set' . lcfirst($prop)}($value);
					} else {
						$identifyMethod->{'set' . lcfirst($prop)}($value);
					}
				}
				$signRequest->resetUpdatedFields();
				$identifyMethod->resetUpdatedFields();
				$this->cacheEntity($signRequest);
				yield $identifyMethod;
			}
		} finally {
			$result->closeCursor();
		}
	}

	/**
	 * Get all signers by multiple fileId
	 * Includes signers from both the files themselves and their children files (for envelopes)
	 *
	 * @return SignRequest[]
	 */
	public function getByMultipleFileId(array $fileId) {
		$qb = $this->db->getQueryBuilder();

		$qb->select('sr.*')
			->from($this->getTableName(), 'sr')
			->join('sr', 'libresign_file', 'f', $qb->expr()->eq('sr.file_id', 'f.id'))
			->where(
				$qb->expr()->orX(
					$qb->expr()->in('f.id', $qb->createNamedParameter($fileId, IQueryBuilder::PARAM_INT_ARRAY)),
					$qb->expr()->in('f.parent_file_id', $qb->createNamedParameter($fileId, IQueryBuilder::PARAM_INT_ARRAY))
				)
			)
			->orderBy('sr.id', 'ASC');

		/** @var SignRequest[] */
		$signers = $this->findEntities($qb);
		foreach ($signers as $signRequest) {
			$this->cacheEntity($signRequest);
		}
		return $signers;
	}

	/**
	 * Get all signers by fileId
	 *
	 * @return SignRequest[]
	 */
	public function getByNodeId(int $nodeId) {
		$qb = $this->db->getQueryBuilder();

		$qb->select('sr.*')
			->from($this->getTableName(), 'sr')
			->join('sr', 'libresign_file', 'f', 'sr.file_id = f.id')
			->where(
				$qb->expr()->eq('f.node_id', $qb->createNamedParameter($nodeId, IQueryBuilder::PARAM_INT))
			);

		/** @var SignRequest[] */
		$signers = $this->findEntities($qb);
		foreach ($signers as $signRequest) {
			$this->cacheEntity($signRequest);
		}
		return $signers;
	}

	/**
	 * Get all signers by File Uuid
	 *
	 * @param string $nodeId
	 * @return SignRequest[]
	 */
	public function getByFileUuid(string $uuid) {
		$qb = $this->db->getQueryBuilder();

		$qb->select('sr.*')
			->from($this->getTableName(), 'sr')
			->join('sr', 'libresign_file', 'f', 'sr.file_id = f.id')
			->where(
				$qb->expr()->eq('f.uuid', $qb->createNamedParameter($uuid))
			);

		/** @var SignRequest[] */
		$signers = $this->findEntities($qb);
		foreach ($signers as $signRequest) {
			$this->cacheEntity($signRequest);
		}
		return $signers;
	}

	public function getBySignerUuidAndUserId(string $uuid): SignRequest {
		$qb = $this->db->getQueryBuilder();

		$qb->select('sr.*')
			->from($this->getTableName(), 'sr')
			->where(
				$qb->expr()->eq('sr.uuid', $qb->createNamedParameter($uuid))
			);

		/** @var SignRequest */
		$signRequest = $this->findEntity($qb);
		$this->cacheEntity($signRequest);
		return $signRequest;
	}

	public function getByFileIdAndUserId(int $file_id): SignRequest {
		$qb = $this->db->getQueryBuilder();

		$qb->select('sr.*')
			->from($this->getTableName(), 'sr')
			->join('sr', 'libresign_file', 'f', 'sr.file_id = f.id')
			->where(
				$qb->expr()->eq('f.node_id', $qb->createNamedParameter($file_id, IQueryBuilder::PARAM_INT))
			);

		/** @var SignRequest */
		$signRequest = $this->findEntity($qb);
		$this->cacheEntity($signRequest);
		return $signRequest;
	}

	public function getByFileIdAndEmail(int $file_id, string $email): SignRequest {
		$qb = $this->db->getQueryBuilder();

		$qb->select('sr.*')
			->from($this->getTableName(), 'sr')
			->join('sr', 'libresign_file', 'f', 'sr.file_id = f.id')
			->where(
				$qb->expr()->eq('f.node_id', $qb->createNamedParameter($file_id, IQueryBuilder::PARAM_INT))
			)
			->andWhere(
				$qb->expr()->eq('sr.email', $qb->createNamedParameter($email))
			);

		/** @var SignRequest */
		$signRequest = $this->findEntity($qb);
		$this->cacheEntity($signRequest);
		return $signRequest;
	}

	public function getByFileIdAndSignRequestId(int $fileId, int $signRequestId): SignRequest {
		$qb = $this->db->getQueryBuilder();

		$qb->select('sr.*')
			->from($this->getTableName(), 'sr')
			->where(
				$qb->expr()->eq('sr.file_id', $qb->createNamedParameter($fileId))
			)
			->andWhere(
				$qb->expr()->eq('sr.id', $qb->createNamedParameter($signRequestId))
			);

		/** @var SignRequest */
		$signRequest = $this->findEntity($qb);
		$this->cacheEntity($signRequest);
		return $signRequest;
	}

	/**
	 * @return array{data: list<File>, pagination: Pagination}
	 */
	public function getFilesAssociatedFilesWithMe(
		IUser $user,
		array $filter,
		?int $page = null,
		?int $length = null,
		?array $sort = [],
	): array {
		$filter['email'] = $user->getEMailAddress();
		$filter['length'] = $length;
		$filter['page'] = $page;
		$pagination = $this->getFilesAssociatedFilesWithMeStmt($user->getUID(), $filter, $sort);
		$pagination->setMaxPerPage($length);
		$pagination->setCurrentPage($page);
		$currentPageResults = $pagination->getCurrentPageResults();

		$data = [];
		foreach ($currentPageResults as $row) {
			$file = new File();
			$data[] = $file->fromRow($row);
		}
		/** @var array{data: list<File>, pagination: Pagination} */
		return [
			'data' => $data,
			'pagination' => $pagination,
		];
	}

	/**
	 * Whether the user may see the given file's thumbnail: the same association
	 * policy as getFilesAssociatedFilesWithMe — owner, or signer matched by
	 * account uid (non-draft file and sign request) or by email.
	 */
	public function isUserAssociatedWithFile(int $fileId, string $userId, string $email): bool {
		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->func()->count('*', 'count'))
			->from('libresign_file', 'f')
			->leftJoin('f', 'libresign_sign_request', 'sr', 'sr.file_id = f.id')
			->leftJoin('f', 'libresign_identify_method', 'im', $qb->expr()->eq('sr.id', 'im.sign_request_id'))
			->where($qb->expr()->eq('f.id', $qb->createNamedParameter($fileId, IQueryBuilder::PARAM_INT)));

		$or = [
			$qb->expr()->eq('f.user_id', $qb->createNamedParameter($userId)),
			$qb->expr()->andX(
				$qb->expr()->eq('im.identifier_key', $qb->createNamedParameter(IdentifyMethodService::IDENTIFY_ACCOUNT)),
				$qb->expr()->eq('im.identifier_value', $qb->createNamedParameter($userId)),
				$qb->expr()->neq('f.status', $qb->createNamedParameter(FileStatus::DRAFT->value)),
				$qb->expr()->neq('sr.status', $qb->createNamedParameter(SignRequestStatus::DRAFT->value)),
			),
		];
		if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
			$or[] = $qb->expr()->andX(
				$qb->expr()->eq('im.identifier_key', $qb->createNamedParameter(IdentifyMethodService::IDENTIFY_EMAIL)),
				$qb->expr()->eq('im.identifier_value', $qb->createNamedParameter($email)),
			);
		}
		$qb->andWhere($qb->expr()->orX(...$or));

		$result = $qb->executeQuery();
		$count = (int)$result->fetchOne();
		$result->closeCursor();
		return $count > 0;
	}

	public function getFilesToSearchProvider(IUser $user, string $fileName, int $limit, int $offset): array {
		$filter = [
			'page' => ($offset / $limit) + 1,
			'length' => $limit,
			'fileName' => $fileName,
		];

		$sort = [
			'sortBy' => 'created_at',
			'sortDirection' => 'desc',
		];

		$qb = $this->getFilesAssociatedFilesWithMeQueryBuilder($user->getUID(), $filter, false, $sort);

		$result = $qb->executeQuery();
		$files = [];

		while ($row = $result->fetch()) {
			try {
				$file = File::fromRow($row);

				$files[] = $file;
			} catch (\Exception $e) {
				continue;
			}
		}

		$result->closeCursor();

		return $files;
	}

	/**
	 * @param array<SignRequest> $signRequests
	 * @return FileElement[][]
	 */
	public function getVisibleElementsFromSigners(array $signRequests): array {
		$signRequestIds = array_map(fn (SignRequest $signRequest): int => $signRequest->getId(), $signRequests);
		if (!$signRequestIds) {
			return [];
		}
		$qb = $this->db->getQueryBuilder();

		$qb->select('fe.*')
			->from('libresign_file_element', 'fe')
			->where(
				$qb->expr()->in('fe.sign_request_id', $qb->createParameter('signRequestIds'))
			);

		$return = [];
		foreach (array_chunk($signRequestIds, 1000) as $signRequestIdsChunk) {
			$qb->setParameter('signRequestIds', $signRequestIdsChunk, IQueryBuilder::PARAM_INT_ARRAY);
			$cursor = $qb->executeQuery();
			while ($row = $cursor->fetch()) {
				$return[$row['sign_request_id']][] = (new FileElement())->fromRow($row);
			}
		}
		return $return;
	}

	/**
	 * @param array<SignRequest> $signRequests
	 * @return array<array-key, array<array-key, \OCP\AppFramework\Db\Entity&\OCA\Libresign\Db\IdentifyMethod>>
	 */
	public function getIdentifyMethodsFromSigners(array $signRequests): array {
		$signRequestIds = array_map(fn (SignRequest $signRequest): int => $signRequest->getId(), $signRequests);
		if (!$signRequestIds) {
			return [];
		}
		$qb = $this->db->getQueryBuilder();
		$qb->select('im.*')
			->from('libresign_identify_method', 'im')
			->where(
				$qb->expr()->in('im.sign_request_id', $qb->createParameter('signRequestIds'))
			)
			->orderBy('im.mandatory', 'DESC')
			->addOrderBy('im.identified_at_date', 'ASC');

		$return = [];
		foreach (array_chunk($signRequestIds, 1000) as $signRequestIdsChunk) {
			$qb->setParameter('signRequestIds', $signRequestIdsChunk, IQueryBuilder::PARAM_INT_ARRAY);
			$cursor = $qb->executeQuery();
			while ($row = $cursor->fetch()) {
				$identifyMethod = new IdentifyMethod();
				$return[$row['sign_request_id']][$row['identifier_key']] = $identifyMethod->fromRow($row);
			}
		}
		return $return;
	}

	public function getMyLibresignFile(string $userId, ?array $filter = []): File {
		$qb = $this->getFilesAssociatedFilesWithMeQueryBuilder(
			userId: $userId,
			filter: $filter,
		);
		$cursor = $qb->executeQuery();
		$row = $cursor->fetch();
		if (!$row) {
			throw new DoesNotExistException('LibreSign file not found');
		}

		$file = new File();
		return $file->fromRow($row);
	}

	private function getFilesAssociatedFilesWithMeQueryBuilder(
		string $userId,
		array $filter = [],
		bool $count = false,
		array $sort = [],
	): IQueryBuilder {
		$qb = $this->db->getQueryBuilder();
		$qb->from('libresign_file', 'f')
			->leftJoin('f', 'libresign_sign_request', 'sr', 'sr.file_id = f.id')
			->leftJoin('f', 'libresign_identify_method', 'im', $qb->expr()->eq('sr.id', 'im.sign_request_id'))
			->leftJoin('f', 'libresign_id_docs', 'id', 'id.file_id = f.id');
		if ($count) {
			$qb->select($qb->func()->count())
				->setFirstResult(0)
				->setMaxResults(null);
		} else {
			$qb->select(
				'f.id',
				'f.node_id',
				'f.signed_node_id',
				'f.user_id',
				'f.uuid',
				'f.name',
				'f.status',
				'f.metadata',
				'f.created_at',
				'f.signature_flow',
				'f.docmdp_level',
				'f.node_type',
				'f.parent_file_id',
				'f.requested_as'
			)
				->groupBy(
					'f.id',
					'f.node_id',
					'f.signed_node_id',
					'f.user_id',
					'f.uuid',
					'f.name',
					'f.status',
					'f.created_at',
					'f.signature_flow',
					'f.docmdp_level',
					'f.node_type',
					'f.parent_file_id',
					'f.requested_as'
				);
			// metadata is a json column, the right way is to use f.metadata::text
			// when the database is PostgreSQL. The problem is that the command
			// addGroupBy add quotes over all text send as argument. With
			// PostgreSQL json columns don't have problem if not added to group by.
			if ($qb->getConnection()->getDatabaseProvider() !== IDBConnection::PLATFORM_POSTGRES) {
				$qb->addGroupBy('f.metadata');
			}
			if (isset($filter['length']) && isset($filter['page'])) {
				$qb->setFirstResult($filter['length'] * ($filter['page'] - 1));
				$qb->setMaxResults($filter['length']);
			}
		}

		$or = [
			$qb->expr()->eq('f.user_id', $qb->createNamedParameter($userId)),
			$qb->expr()->andX(
				$qb->expr()->eq('im.identifier_key', $qb->createNamedParameter(IdentifyMethodService::IDENTIFY_ACCOUNT)),
				$qb->expr()->eq('im.identifier_value', $qb->createNamedParameter($userId)),
				$qb->expr()->neq('f.status', $qb->createNamedParameter(FileStatus::DRAFT->value)),
				$qb->expr()->neq('sr.status', $qb->createNamedParameter(SignRequestStatus::DRAFT->value)),
			)
		];
		$qb->where($qb->expr()->orX(...$or))
			->andWhere($qb->expr()->isNull('id.id'));

		if ($filter) {
			if (isset($filter['requested_as']) && $filter['requested_as'] !== '') {
				// A profile filters only what this person sent: requests from others
				// always show. Documents sent before work addresses existed carry no
				// requested_as, and are the personal profile's.
				$sentAs = [$qb->expr()->eq('f.requested_as', $qb->createNamedParameter($filter['requested_as']))];
				if (!empty($filter['requested_as_personal'])) {
					$sentAs[] = $qb->expr()->isNull('f.requested_as');
				}
				$qb->andWhere($qb->expr()->orX(
					$qb->expr()->neq('f.user_id', $qb->createNamedParameter($userId)),
					...$sentAs,
				));
			}
			if (isset($filter['email']) && filter_var($filter['email'], FILTER_VALIDATE_EMAIL)) {
				$or[] = $qb->expr()->andX(
					$qb->expr()->eq('im.identifier_key', $qb->createNamedParameter(IdentifyMethodService::IDENTIFY_EMAIL)),
					$qb->expr()->eq('im.identifier_value', $qb->createNamedParameter($filter['email']))
				);
			}
			if (!empty($filter['signer_uuid']) && !empty($filter['parentFileId'])) {
				$qb->leftJoin('f', 'libresign_file', 'parent', $qb->expr()->eq('f.parent_file_id', 'parent.id'));
				$qb->innerJoin('parent', 'libresign_sign_request', 'psr', $qb->expr()->eq('psr.file_id', 'parent.id'))
					->andWhere($qb->expr()->eq('psr.uuid', $qb->createNamedParameter($filter['signer_uuid'])));
			} elseif (!empty($filter['signer_uuid'])) {
				$qb->andWhere(
					$qb->expr()->eq('sr.uuid', $qb->createNamedParameter($filter['signer_uuid']))
				);
			}
			if (!empty($filter['nodeIds'])) {
				$qb->andWhere(
					$qb->expr()->orX(
						$qb->expr()->in('f.node_id', $qb->createNamedParameter($filter['nodeIds'], IQueryBuilder::PARAM_INT_ARRAY)),
						$qb->expr()->in('f.signed_node_id', $qb->createNamedParameter($filter['nodeIds'], IQueryBuilder::PARAM_INT_ARRAY))
					)
				);
			}
			if (!empty($filter['fileIds'])) {
				$qb->andWhere(
					$qb->expr()->in('f.id', $qb->createNamedParameter($filter['fileIds'], IQueryBuilder::PARAM_INT_ARRAY))
				);
			}
			if (!empty($filter['status'])) {
				$qb->andWhere(
					$qb->expr()->in('f.status', $qb->createNamedParameter($filter['status'], IQueryBuilder::PARAM_INT_ARRAY))
				);
			}
			if (!empty($filter['start'])) {
				$start = (new \DateTime('@' . $filter['start'], new \DateTimeZone('UTC')))->format('Y-m-d H:i:s');
				$qb->andWhere(
					$qb->expr()->gte('f.created_at', $qb->createNamedParameter($start, IQueryBuilder::PARAM_STR))
				);
			}
			if (!empty($filter['end'])) {
				$end = (new \DateTime('@' . $filter['end'], new \DateTimeZone('UTC')))->format('Y-m-d H:i:s');
				$qb->andWhere(
					$qb->expr()->lte('f.created_at', $qb->createNamedParameter($end, IQueryBuilder::PARAM_STR))
				);
			}
			if (!empty($filter['fileName'])) {
				$qb->andWhere(
					$qb->expr()->like('f.name', $qb->createNamedParameter('%' . $this->db->escapeLikeParameter($filter['fileName']) . '%'))
				);
			}
			if (!empty($filter['parentFileId'])) {
				$qb->andWhere(
					$qb->expr()->eq('f.parent_file_id', $qb->createNamedParameter($filter['parentFileId'], IQueryBuilder::PARAM_INT))
				);
			} else {
				$qb->andWhere($qb->expr()->isNull('f.parent_file_id'));
			}
		}

		if (!empty($sort['sortBy']) && !empty($sort['sortDirection'])) {
			switch ($sort['sortBy']) {
				case 'name':
					$qb->orderBy(
						$qb->func()->lower('f.' . $sort['sortBy']),
						$sort['sortDirection'] == 'asc' ? 'asc' : 'desc'
					);
					break;
				case 'status':
				case 'created_at':
					$qb->orderBy(
						'f.' . $sort['sortBy'],
						$sort['sortDirection'] == 'asc' ? 'asc' : 'desc'
					);
					break;
				case 'signers':
					if (!$count) {
						$qb->addOrderBy($qb->createFunction('COUNT(DISTINCT sr.id)'), $sort['sortDirection'] == 'asc' ? 'asc' : 'desc');
					}
					break;
			}
		}

		return $qb;
	}


	/**
	 * @throws MultipleObjectsReturnedException
	 * @throws DoesNotExistException
	 * @throws Exception
	 */
	public function getByIdForUpdate(int $id): SignRequest {
		$qb = $this->db->getQueryBuilder();

		$qb->select('*')
			->from($this->getTableName())
			->where(
				$qb->expr()->eq('id', $qb->createNamedParameter($id))
			)
			->setMaxResults(1);

		$qb->forUpdate();
		return $this->findEntity($qb);
	}

	/**
	 * Returns the sign request with a FOR UPDATE lock or null if it does not exist.
	 *
	 * @throws MultipleObjectsReturnedException
	 * @throws Exception
	 */
	public function findByIdForUpdate(int $id): ?SignRequest {
		$qb = $this->db->getQueryBuilder();

		$qb->select('*')
			->from($this->getTableName())
			->where(
				$qb->expr()->eq('id', $qb->createNamedParameter($id))
			)
			->setMaxResults(1);

		$qb->forUpdate();

		try {
			/** @var SignRequest */
			return $this->findEntity($qb);
		} catch (DoesNotExistException) {
			return null;
		}
	}

	/**
	 * Returns the sign request under a row lock, or null if it does not exist.
	 *
	 * Reads directly from the database so metadata updates operate on the latest
	 * committed state before merging changes. This prevents stale writes from
	 * overwriting metadata updated by concurrent settlement.
	 *
	 * @throws MultipleObjectsReturnedException
	 * @throws Exception
	 */
	public function findByUuidForUpdate(string $uuid): ?SignRequest {
		$qb = $this->db->getQueryBuilder();

		$qb->select('*')
			->from($this->getTableName())
			->where(
				$qb->expr()->eq('uuid', $qb->createNamedParameter($uuid))
			)
			->setMaxResults(1);

		$qb->forUpdate();

		try {
			/** @var SignRequest */
			return $this->findEntity($qb);
		} catch (DoesNotExistException) {
			return null;
		}
	}

	/**
	 * Returns a keyset page of signed requests ordered by `(signed, id)`.
	 *
	 * Supports bounded forward scans and full recovery scans. The expanded
	 * two-column predicate is used instead of a row-value comparison because
	 * the QueryBuilder does not provide a portable equivalent.
	 *
	 * Cursor timestamps are whole-second UTC epochs and are bound as UTC
	 * datetimes to match the SQL DATETIME column.
	 *
	 * Metadata-based settlement and retry classification is performed by the
	 * reconciliation job after loading the page.
	 *
	 * @return list<SignRequest>
	 */
	public function findReconcileKeysetPage(
		?int $afterSigned,
		?int $afterId,
		?int $upperSignedExclusive,
		int $limit,
	): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->isNotNull('signed'));

		if ($afterSigned !== null && $afterId !== null) {
			$qb->andWhere($this->keysetAfter($qb, $afterSigned, $afterId));
		}
		if ($upperSignedExclusive !== null) {
			$qb->andWhere($qb->expr()->lt('signed', $this->reconcileSignedParam($qb, $upperSignedExclusive)));
		}

		$qb->orderBy('signed', 'ASC')
			->addOrderBy('id', 'ASC')
			->setMaxResults($limit);

		return $this->findEntities($qb);
	}

	/**
	 * Returns a keyset page starting at an inclusive signing-time boundary.
	 *
	 * The initial page includes every ID at the boundary timestamp, ensuring
	 * records with lower IDs are not missed when subsequent pages advance using
	 * the composite cursor.
	 *
	 * @return list<SignRequest>
	 */
	public function findReconcileAtOrAbovePage(
		int $fromSignedInclusive,
		?int $afterSigned,
		?int $afterId,
		int $limit,
	): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->isNotNull('signed'));

		if ($afterSigned !== null && $afterId !== null) {
			$qb->andWhere($this->keysetAfter($qb, $afterSigned, $afterId));
		} else {
			$qb->andWhere($qb->expr()->gte('signed', $this->reconcileSignedParam($qb, $fromSignedInclusive)));
		}

		$qb->orderBy('signed', 'ASC')
			->addOrderBy('id', 'ASC')
			->setMaxResults($limit);

		return $this->findEntities($qb);
	}

	/**
	 * Returns a page of requests sharing an exact signing timestamp, ordered by ID.
	 *
	 * This independent scan allows late-arriving records at the boundary timestamp
	 * to be discovered even after the main cursor has advanced.
	 *
	 * @return list<SignRequest>
	 */
	public function findReconcileEqualsPage(int $signedValue, ?int $afterId, int $limit): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('signed', $this->reconcileSignedParam($qb, $signedValue)));

		if ($afterId !== null) {
			$qb->andWhere($qb->expr()->gt('id', $qb->createNamedParameter($afterId, IQueryBuilder::PARAM_INT)));
		}

		$qb->orderBy('id', 'ASC')
			->setMaxResults($limit);

		return $this->findEntities($qb);
	}

	/**
	 * Records settlement retry or dead-letter state on the sign request.
	 *
	 * Re-reads the row under lock and skips bookkeeping if settlement has
	 * already completed. Only settlement-related metadata is updated, leaving
	 * the entitlement_consumed marker untouched.
	 *
	 * @param bool $needsIntervention Dead-letter immediately when retrying
	 *                                cannot succeed without external intervention.
	 */
	public function recordSettlementFailure(
		int $id,
		string $failureClass,
		bool $needsIntervention,
		int $maxAttempts,
		int $now,
	): void {
		$this->db->beginTransaction();
		try {
			$signRequest = $this->findByIdForUpdate($id);
			if ($signRequest === null) {
				$this->db->rollBack();
				return;
			}

			$metadata = $signRequest->getMetadata() ?? [];
			if (($metadata['entitlement_consumed'] ?? false) === true) {
				$this->db->rollBack();
				return;
			}

			$attempts = (int)($metadata['settlement_attempts'] ?? 0) + 1;
			$metadata['settlement_attempts'] = $attempts;
			$metadata['settlement_last_attempt_at'] = $now;
			$metadata['settlement_last_error'] = $failureClass;

			if ($needsIntervention || $attempts >= $maxAttempts) {
				$metadata['settlement_dead_letter'] = $now;
			}

			$signRequest->setMetadata($metadata);
			$this->update($signRequest);
			$this->db->commit();
		} catch (\Throwable $e) {
			$this->db->rollBack();
			throw $e;
		}
	}

	private function keysetAfter(IQueryBuilder $qb, int $afterSigned, int $afterId): object {
		// Advance strictly beyond the cursor, using ID to break timestamp ties.
		// The expanded predicate is used because the QueryBuilder does not support
		// portable row-value comparisons.
		return $qb->expr()->orX(
			$qb->expr()->gt('signed', $this->reconcileSignedParam($qb, $afterSigned)),
			$qb->expr()->andX(
				$qb->expr()->eq('signed', $this->reconcileSignedParam($qb, $afterSigned)),
				$qb->expr()->gt('id', $qb->createNamedParameter($afterId, IQueryBuilder::PARAM_INT)),
			),
		);
	}

	/**
	 * Binds a reconciliation cursor timestamp as a UTC datetime for comparison
	 * with the SQL DATETIME column.
	 *
	 * Binding the epoch as an integer would cause MariaDB to compare incompatible
	 * representations and produce incorrect boundary results. Cursor values remain
	 * integer epochs internally; conversion happens only when building the query.
	 */
	private function reconcileSignedParam(IQueryBuilder $qb, int $epoch): IParameter {
		return $qb->createNamedParameter(new \DateTime('@' . $epoch), IQueryBuilder::PARAM_DATETIME_MUTABLE);
	}

	private function getFilesAssociatedFilesWithMeStmt(
		string $userId,
		?array $filter = [],
		?array $sort = [],
	): Pagination {
		$qb = $this->getFilesAssociatedFilesWithMeQueryBuilder($userId, $filter, false, $sort);

		$countQb = $this->getFilesAssociatedFilesWithMeQueryBuilder(
			userId: $userId,
			filter: $filter,
			count: true,
		);

		$pagination = new Pagination($qb, $this->urlGenerator, $countQb);
		return $pagination;
	}

	public function getTextOfSignerStatus(int $status): string {
		return SignRequestStatus::from($status)->getLabel($this->l10n);
	}

	/**
	 * Returns whether the account has successfully signed at least one document.
	 *
	 * Used during ExtendedAccount migration to distinguish legacy signing users
	 * from newly-created accounts.
	 */
	public function hasSignedDocuments(
		string $userId,
		?string $email = null,
	): bool {

		$qb = $this->db->getQueryBuilder();

		$identityConditions = [
			$qb->expr()->andX(
				$qb->expr()->eq(
					'im.identifier_key',
					$qb->createNamedParameter(
						IdentifyMethodService::IDENTIFY_ACCOUNT,
					),
				),
				$qb->expr()->eq(
					'im.identifier_value',
					$qb->createNamedParameter($userId),
				),
			),
		];

		if ($email !== null && $email !== '') {
			$identityConditions[] = $qb->expr()->andX(
				$qb->expr()->eq(
					'im.identifier_key',
					$qb->createNamedParameter(
						IdentifyMethodService::IDENTIFY_EMAIL,
					),
				),
				$qb->expr()->eq(
					'im.identifier_value',
					$qb->createNamedParameter($email),
				),
			);
		}

		$qb->select('sr.id')
			->from($this->getTableName(), 'sr')
			->innerJoin(
				'sr',
				'libresign_identify_method',
				'im',
				'im.sign_request_id = sr.id',
			)
			->where(
				$qb->expr()->orX(...$identityConditions),
			)
			->andWhere(
				$qb->expr()->isNotNull('sr.signed'),
			)
			->setMaxResults(1);

		$result = $qb->executeQuery();

		$exists = $result->fetchOne() !== false;

		$result->closeCursor();

		return $exists;
	}
}
