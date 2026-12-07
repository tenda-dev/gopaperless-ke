<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Tests\Unit\Service\Campaign;

use OCA\Libresign\Db\Campaign;
use OCA\Libresign\Db\CampaignMapper;
use OCA\Libresign\Db\CampaignOffer;
use OCA\Libresign\Db\CampaignOfferMapper;
use OCA\Libresign\Db\Offer;
use OCA\Libresign\Db\OfferMapper;
use OCA\Libresign\Enum\Campaign\CampaignStatus;
use OCA\Libresign\Exception\Campaign\CampaignExistsException;
use OCA\Libresign\Exception\Campaign\InvalidCampaignException;
use OCA\Libresign\Service\Campaign\CampaignAccessService;
use OCA\Libresign\Service\Campaign\CampaignOfferService;
use OCA\Libresign\Service\Campaign\CampaignReferralConfigService;
use OCA\Libresign\Service\Campaign\CampaignService;
use OCA\Libresign\Service\Campaign\CampaignTypeCatalogue;
use OCP\DB\Exception;
use OCP\IDBConnection;
use PHPUnit\Framework\MockObject\MockObject;

/**
 * Replacement of a canonical Campaign, run through the real CampaignService,
 * CampaignOfferService and CampaignTypeCatalogue against an in-memory stand-in
 * for the `gopaperless_campaigns` table that enforces the same unique index on
 * `code_unique_key` as the migration (NULLs never collide).
 *
 * This proves the application keeps the key as the migration expects. It is
 * NOT a database test: it cannot show that MariaDB, PostgreSQL or SQLite
 * enforce the index, or exercise real concurrency. That needs the staging
 * checks in the Checkpoint 1 report.
 */
final class CampaignReplacementTest extends \OCA\Libresign\Tests\Unit\TestCase {
	use CampaignFixtures;

	private const FEATURED = 'FEATURED_OFFERS_CAMPAIGN';

	/** @var array<int, Campaign> */
	private array $rows = [];
	private int $nextId = 1;
	/** Number of upcoming non-retired lookups answered "nothing there" (a stale read). */
	private int $blindReads = 0;
	/** @var list<CampaignOffer> */
	private array $links = [];

	private CampaignService $service;
	private CampaignOfferService $offers;
	private CampaignTypeCatalogue $catalogue;
	private CampaignAccessService&MockObject $access;

	public function setUp(): void {
		parent::setUp();
		$this->rows = [];
		$this->links = [];
		$this->nextId = 1;
		$this->blindReads = 0;

		$mapper = $this->createMock(CampaignMapper::class);
		$mapper->method('insert')->willReturnCallback(function (Campaign $campaign): Campaign {
			$campaign->setId($this->nextId++);
			$this->store($campaign);

			return $campaign;
		});
		$mapper->method('update')->willReturnCallback(function (Campaign $campaign): Campaign {
			$this->store($campaign);

			return $campaign;
		});
		$mapper->method('findById')->willReturnCallback(fn (int $id): ?Campaign => isset($this->rows[$id]) ? clone $this->rows[$id] : null);
		$mapper->method('findByIdForUpdate')->willReturnCallback(fn (int $id): ?Campaign => isset($this->rows[$id]) ? clone $this->rows[$id] : null);
		$mapper->method('findNonRetiredByCode')->willReturnCallback(function (string $code): ?Campaign {
			if ($this->blindReads > 0) {
				$this->blindReads--;

				return null;
			}
			foreach (array_reverse($this->rows, true) as $row) {
				if ($row->getCode() === $code && $row->getStatusEnum() !== CampaignStatus::RETIRED) {
					return clone $row;
				}
			}

			return null;
		});
		$mapper->method('listByCode')->willReturnCallback(function (string $code): array {
			$found = array_values(array_filter($this->rows, static fn (Campaign $row): bool => $row->getCode() === $code));

			return array_map(static fn (Campaign $row): Campaign => clone $row, array_reverse($found));
		});

		$db = $this->createMock(IDBConnection::class);

		$linkMapper = $this->createMock(CampaignOfferMapper::class);
		$linkMapper->method('findByCampaignAndOffer')->willReturnCallback(function (int $campaignId, int $offerId): ?CampaignOffer {
			foreach ($this->links as $link) {
				if ($link->getCampaignId() === $campaignId && $link->getOfferId() === $offerId) {
					return $link;
				}
			}

			return null;
		});
		$linkMapper->method('insert')->willReturnCallback(function (CampaignOffer $link): CampaignOffer {
			$this->links[] = $link;

			return $link;
		});
		$linkMapper->method('listByCampaign')->willReturnCallback(fn (int $campaignId): array => array_values(array_filter(
			$this->links,
			static fn (CampaignOffer $link): bool => $link->getCampaignId() === $campaignId && $link->getActive(),
		)));

		$offer = new Offer();
		$offer->setId(7);
		$offer->setCode('PACK_50');
		$offerMapper = $this->createMock(OfferMapper::class);
		$offerMapper->method('findById')->willReturn($offer);

		$this->access = $this->createMock(CampaignAccessService::class);
		$this->access->method('isEnabled')->willReturn(true);

		$referral = $this->createMock(CampaignReferralConfigService::class);
		$this->service = new CampaignService($mapper, $referral, $db);
		$this->offers = new CampaignOfferService($mapper, $linkMapper, $offerMapper, $db);
		$this->catalogue = new CampaignTypeCatalogue($mapper, $this->access);
	}

	/**
	 * The unique index on code_unique_key: a non-NULL key may appear once.
	 */
	private function store(Campaign $campaign): void {
		$key = $campaign->getCodeUniqueKey();
		if ($key !== null) {
			foreach ($this->rows as $id => $row) {
				if ($id !== $campaign->getId() && $row->getCodeUniqueKey() === $key) {
					throw $this->uniqueConstraintViolation();
				}
			}
		}
		$this->rows[$campaign->getId()] = clone $campaign;
	}

	private function createFeatured(): Campaign {
		return $this->service->createDraft(self::FEATURED, 'Featured Offers', 'admin');
	}

	/**
	 * @return list<string|null>
	 */
	private function storedKeys(): array {
		return array_values(array_map(static fn (Campaign $row): ?string => $row->getCodeUniqueKey(), $this->rows));
	}

	private function nonRetiredCount(string $code): int {
		return count(array_filter(
			$this->rows,
			static fn (Campaign $row): bool => $row->getCode() === $code && $row->getStatusEnum() !== CampaignStatus::RETIRED,
		));
	}

	public function testFirstCanonicalCreationSucceeds(): void {
		$campaign = $this->createFeatured();

		$this->assertSame(1, $campaign->getId());
		$this->assertSame(CampaignStatus::DRAFT, $campaign->getStatusEnum());
		$this->assertSame(self::FEATURED, $campaign->getCodeUniqueKey());
	}

	public function testDuplicateCreationWhileADraftExistsIsRejectedAndChangesNothing(): void {
		$draft = $this->createFeatured();
		$before = $this->storedKeys();

		try {
			$this->createFeatured();
			$this->fail('A second non-retired campaign must be refused');
		} catch (CampaignExistsException $e) {
			$this->assertSame($draft->getId(), $e->existing?->getId());
		}
		$this->assertSame($before, $this->storedKeys());
		$this->assertCount(1, $this->rows);
	}

	public function testDuplicateCreationWhileAnActiveCampaignExistsIsRejected(): void {
		$active = $this->service->activate($this->createFeatured()->getId());

		try {
			$this->createFeatured();
			$this->fail('A second non-retired campaign must be refused');
		} catch (CampaignExistsException $e) {
			$this->assertSame($active->getId(), $e->existing?->getId());
			$this->assertSame(CampaignStatus::ACTIVE, $e->existing->getStatusEnum());
		}
		$this->assertSame(1, $this->nonRetiredCount(self::FEATURED));
	}

	public function testRetirementReleasesTheKeyAndLeavesTheRestOfTheRecordUntouched(): void {
		$first = $this->service->activate($this->createFeatured()->getId());
		$snapshot = $this->snapshot($first->getId());

		$retired = $this->service->retire($first->getId());

		$this->assertNull($retired->getCodeUniqueKey());
		$after = $this->snapshot($first->getId());
		$this->assertSame(CampaignStatus::RETIRED->value, $after['status']);
		unset($snapshot['status'], $after['status'], $snapshot['updatedAt'], $after['updatedAt']);
		$this->assertSame($snapshot, $after);
	}

	public function testAReplacementCanBeCreatedAfterRetirementWithItsOwnIdentity(): void {
		$first = $this->service->activate($this->createFeatured()->getId());
		$this->service->retire($first->getId());

		$replacement = $this->createFeatured();

		$this->assertNotSame($first->getId(), $replacement->getId());
		$this->assertNotSame($first->getUuid(), $replacement->getUuid());
		$this->assertSame(self::FEATURED, $replacement->getCode());
		$this->assertSame(CampaignStatus::DRAFT, $replacement->getStatusEnum());
		$this->assertSame(self::FEATURED, $replacement->getCodeUniqueKey());
		$this->assertSame(1, $this->nonRetiredCount(self::FEATURED));
	}

	public function testManyRetiredInstancesOfOneCodeCoexistWithOneCurrentInstance(): void {
		for ($i = 0; $i < 3; $i++) {
			$campaign = $this->service->activate($this->createFeatured()->getId());
			$this->service->retire($campaign->getId());
		}
		$current = $this->createFeatured();

		$this->assertCount(4, $this->rows);
		$this->assertSame(1, $this->nonRetiredCount(self::FEATURED));
		$this->assertSame([null, null, null, self::FEATURED], $this->storedKeys());
		$this->assertSame($current->getId(), $this->rows[$current->getId()]->getId());
	}

	public function testHistoricalAssociationsStayOnTheOriginalAndTheReplacementStartsEmpty(): void {
		$first = $this->service->activate($this->createFeatured()->getId());
		$this->offers->associate($first->getId(), 7);
		$this->assertCount(1, $this->offers->listActive($first->getId()));
		$this->service->retire($first->getId());

		$replacement = $this->createFeatured();

		$this->assertCount(1, $this->offers->listActive($first->getId()), 'history stays on the retired campaign');
		$this->assertSame([], $this->offers->listActive($replacement->getId()), 'the replacement has its own, empty set');

		$this->offers->associate($replacement->getId(), 7);
		$this->assertCount(1, $this->offers->listActive($replacement->getId()));
		$this->assertSame($first->getId(), $this->offers->listActive($first->getId())[0]->getCampaignId());
		$this->assertSame($replacement->getId(), $this->offers->listActive($replacement->getId())[0]->getCampaignId());

		$this->expectException(InvalidCampaignException::class);
		$this->offers->dissociate($first->getId(), 7);
	}

	public function testALosingConcurrentCreateIsStoppedByTheKeyEvenWhenTheFriendlyCheckPasses(): void {
		$winner = $this->createFeatured();
		// The loser's friendly pre-check read nothing; only the unique key stops it.
		$this->blindReads = 1;

		try {
			$this->createFeatured();
			$this->fail('The unique key must refuse the second insert');
		} catch (CampaignExistsException $e) {
			$this->assertSame($winner->getId(), $e->existing?->getId());
			$this->assertNotNull($e->getPrevious(), 'refused by the storage layer, not by the pre-check');
		}
		$this->assertSame(1, $this->nonRetiredCount(self::FEATURED));
	}

	public function testACustomCodeStaysUniqueForeverEvenAfterRetirement(): void {
		$first = $this->service->createDraft('LAUNCH', 'Launch', 'admin');
		$this->service->retire($this->service->activate($first->getId())->getId());
		$this->assertSame('LAUNCH', $this->rows[$first->getId()]->getCodeUniqueKey());

		try {
			$this->service->createDraft('LAUNCH', 'Launch again', 'admin');
			$this->fail('A custom code must never be reusable');
		} catch (CampaignExistsException) {
			$this->fail('A custom duplicate is a plain invalid-campaign error, not a canonical conflict');
		} catch (InvalidCampaignException $e) {
			$this->assertStringContainsString('already exists', $e->getMessage());
		}
		$this->assertCount(1, $this->rows);
	}

	public function testTheCatalogueReportsNoneDraftActiveAndRetiredOnly(): void {
		$state = fn (): array => $this->typeByCode(self::FEATURED);

		$this->assertSame('none', $state()['state']);
		$this->assertTrue($state()['available']);
		$this->assertNull($state()['current']);

		$campaign = $this->createFeatured();
		$this->assertSame('draft', $state()['state']);
		$this->assertFalse($state()['available']);
		$this->assertSame('EXISTS_DRAFT', $state()['unavailableReason']);
		$this->assertSame($campaign->getId(), $state()['current']['id']);

		$this->service->activate($campaign->getId());
		$this->assertSame('active', $state()['state']);
		$this->assertSame('EXISTS_ACTIVE', $state()['unavailableReason']);

		$this->service->retire($campaign->getId());
		$this->assertSame('retired_only', $state()['state']);
		$this->assertTrue($state()['available'], 'a retired-only type can be created again');
		$this->assertNull($state()['current']);
		$this->assertSame(1, $state()['retiredCount']);

		$replacement = $this->createFeatured();
		$this->assertSame('draft', $state()['state']);
		$this->assertSame(1, $state()['retiredCount']);
		$this->assertSame($replacement->getId(), $state()['current']['id']);
	}

	public function testTheCatalogueListsBothCanonicalTypesWithTheirPurpose(): void {
		$types = $this->catalogue->types();

		$this->assertSame(['INVITE_USER_CAMPAIGN', 'FEATURED_OFFERS_CAMPAIGN'], array_column($types, 'code'));
		$this->assertSame(['REFERRAL', 'MERCHANDISING'], array_column($types, 'purpose'));
	}

	/**
	 * @return array<string, mixed>
	 */
	private function typeByCode(string $code): array {
		foreach ($this->catalogue->types() as $type) {
			if ($type['code'] === $code) {
				return $type;
			}
		}
		$this->fail('type missing: ' . $code);
	}

	/**
	 * @return array<string, mixed>
	 */
	private function snapshot(int $id): array {
		$row = $this->rows[$id];

		return [
			'id' => $row->getId(),
			'uuid' => $row->getUuid(),
			'code' => $row->getCode(),
			'name' => $row->getName(),
			'status' => $row->getStatus(),
			'startsAt' => $row->getStartsAt()?->format(DATE_ATOM),
			'endsAt' => $row->getEndsAt()?->format(DATE_ATOM),
			'createdBy' => $row->getCreatedBy(),
			'createdAt' => $row->getCreatedAt()->format(DATE_ATOM),
			'updatedAt' => $row->getUpdatedAt()->format(DATE_ATOM),
		];
	}
}
