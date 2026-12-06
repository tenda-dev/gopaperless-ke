<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Tests\Unit\Service\Offer;

use OCA\Libresign\Db\Offer;
use OCA\Libresign\Db\OfferMapper;
use OCA\Libresign\Enum\Offer\OfferClassification;
use OCA\Libresign\Enum\Offer\OfferStatus;
use OCA\Libresign\Enum\ProductCode;
use OCA\Libresign\Exception\Offer\InvalidOfferTermsException;
use OCA\Libresign\Exception\Offer\OfferNotPublishableException;
use OCA\Libresign\Service\Offer\OfferService;
use OCP\IDBConnection;
use PHPUnit\Framework\MockObject\MockObject;

final class OfferServiceTest extends \OCA\Libresign\Tests\Unit\TestCase {
	private OfferMapper&MockObject $offers;
	private IDBConnection&MockObject $db;
	private OfferService $service;

	public function setUp(): void {
		parent::setUp();
		$this->offers = $this->createMock(OfferMapper::class);
		$this->db = $this->createMock(IDBConnection::class);
		$this->service = new OfferService($this->offers, $this->db);
	}

	public function testCreatesDraftWithUtcWindow(): void {
		$this->offers->method('insert')->willReturnArgument(0);

		$offer = $this->service->createDraft(
			'PACK_50',
			OfferClassification::CREDIT_PACK,
			ProductCode::SIGN_DOCUMENT,
			new \DateTimeImmutable('2026-01-01 03:00:00+03:00'),
		);

		$this->assertSame(OfferStatus::DRAFT, $offer->getStatusEnum());
		$this->assertNull($offer->getCurrentVersionId());
		$this->assertSame('2026-01-01 00:00:00', $offer->getStartsAt()?->format('Y-m-d H:i:s'));
	}

	public function testRejectsInvalidDraftWithoutInserting(): void {
		$this->offers->expects($this->never())->method('insert');

		$this->expectException(InvalidOfferTermsException::class);
		$this->service->createDraft('', OfferClassification::CREDIT_PACK, ProductCode::SIGN_DOCUMENT);
	}

	public function testRetireKeepsTheCurrentVersionPointer(): void {
		$offer = new Offer();
		$offer->setStatusEnum(OfferStatus::ACTIVE);
		$offer->setCurrentVersionId(55);
		$this->offers->method('findByIdForUpdate')->willReturn($offer);
		$this->offers->expects($this->once())->method('update')->willReturnArgument(0);
		$this->db->expects($this->once())->method('commit');

		$retired = $this->service->retire(7);

		$this->assertSame(OfferStatus::RETIRED, $retired->getStatusEnum());
		$this->assertSame(55, $retired->getCurrentVersionId());
	}

	public function testRetiringTwiceWritesNothing(): void {
		$offer = new Offer();
		$offer->setStatusEnum(OfferStatus::RETIRED);
		$this->offers->method('findByIdForUpdate')->willReturn($offer);
		$this->offers->expects($this->never())->method('update');

		$this->service->retire(7);
	}

	public function testRetiringAMissingOfferRollsBack(): void {
		$this->db->expects($this->once())->method('rollBack');

		$this->expectException(OfferNotPublishableException::class);
		$this->service->retire(7);
	}
}
