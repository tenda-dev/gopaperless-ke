<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Tests\Unit\Service\Campaign;

use OCA\Libresign\Db\CampaignMapper;
use OCA\Libresign\Db\CampaignOffer;
use OCA\Libresign\Db\CampaignOfferMapper;
use OCA\Libresign\Db\Offer;
use OCA\Libresign\Db\OfferMapper;
use OCA\Libresign\Enum\Campaign\CampaignStatus;
use OCA\Libresign\Enum\Offer\OfferStatus;
use OCA\Libresign\Exception\Campaign\CampaignNotFoundException;
use OCA\Libresign\Exception\Campaign\InvalidCampaignException;
use OCA\Libresign\Service\Campaign\CampaignOfferService;
use OCP\IDBConnection;
use PHPUnit\Framework\MockObject\MockObject;

final class CampaignOfferServiceTest extends \OCA\Libresign\Tests\Unit\TestCase {
	use CampaignFixtures;

	private CampaignMapper&MockObject $campaigns;
	private CampaignOfferMapper&MockObject $links;
	private OfferMapper&MockObject $offers;
	private IDBConnection&MockObject $db;
	private CampaignOfferService $service;

	public function setUp(): void {
		parent::setUp();
		$this->campaigns = $this->createMock(CampaignMapper::class);
		$this->links = $this->createMock(CampaignOfferMapper::class);
		$this->offers = $this->createMock(OfferMapper::class);
		$this->db = $this->createMock(IDBConnection::class);
		$this->service = new CampaignOfferService($this->campaigns, $this->links, $this->offers, $this->db);
	}

	private function offer(OfferStatus $status = OfferStatus::ACTIVE): Offer {
		$offer = new Offer();
		$offer->setId(7);
		$offer->setCode('PACK_50');
		$offer->setStatusEnum($status);

		return $offer;
	}

	private function link(bool $active): CampaignOffer {
		$link = new CampaignOffer();
		$link->setCampaignId(5);
		$link->setOfferId(7);
		$link->setOfferCode('PACK_50');
		$link->setActive($active);

		return $link;
	}

	public function testAssociatesAnOfferAndCopiesItsCodeForDisplay(): void {
		$this->offers->method('findById')->with(7)->willReturn($this->offer());
		$this->campaigns->method('findByIdForUpdate')->willReturn($this->campaign(CampaignStatus::DRAFT));
		$this->links->method('findByCampaignAndOffer')->willReturn(null);
		$this->links->expects($this->once())->method('insert')->willReturnArgument(0);

		$link = $this->service->associate(5, 7);

		$this->assertSame('PACK_50', $link->getOfferCode());
		$this->assertTrue($link->getActive());
	}

	public function testAssociatingTwiceReturnsTheExistingLinkWithoutWriting(): void {
		$this->offers->method('findById')->willReturn($this->offer());
		$this->campaigns->method('findByIdForUpdate')->willReturn($this->campaign());
		$existing = $this->link(true);
		$this->links->method('findByCampaignAndOffer')->willReturn($existing);
		$this->links->expects($this->never())->method('insert');
		$this->links->expects($this->never())->method('update');

		$this->assertSame($existing, $this->service->associate(5, 7));
	}

	public function testAssociatingAgainReactivatesADeactivatedLink(): void {
		$this->offers->method('findById')->willReturn($this->offer());
		$this->campaigns->method('findByIdForUpdate')->willReturn($this->campaign());
		$this->links->method('findByCampaignAndOffer')->willReturn($this->link(false));
		$this->links->expects($this->once())->method('update')->willReturnArgument(0);

		$this->assertTrue($this->service->associate(5, 7)->getActive());
	}

	public function testALosingRaceOnTheUniqueIndexIsReportedNotThrownRaw(): void {
		$this->offers->method('findById')->willReturn($this->offer());
		$this->campaigns->method('findByIdForUpdate')->willReturn($this->campaign());
		$this->links->method('findByCampaignAndOffer')->willReturn(null);
		$this->links->method('insert')->willThrowException($this->uniqueConstraintViolation());
		$this->db->expects($this->once())->method('rollBack');

		$this->expectException(InvalidCampaignException::class);
		$this->service->associate(5, 7);
	}

	public function testAUnknownOfferIsRejectedBeforeAnyTransaction(): void {
		$this->offers->method('findById')->willReturn(null);
		$this->db->expects($this->never())->method('beginTransaction');
		$this->expectException(InvalidCampaignException::class);
		$this->service->associate(5, 7);
	}

	public function testARetiredOfferCannotBePromoted(): void {
		$this->offers->method('findById')->willReturn($this->offer(OfferStatus::RETIRED));
		$this->links->expects($this->never())->method('insert');
		$this->expectException(InvalidCampaignException::class);
		$this->service->associate(5, 7);
	}

	public function testARetiredCampaignIsFrozen(): void {
		$this->offers->method('findById')->willReturn($this->offer());
		$this->campaigns->method('findByIdForUpdate')->willReturn($this->campaign(CampaignStatus::RETIRED));
		$this->links->expects($this->never())->method('insert');
		$this->expectException(InvalidCampaignException::class);
		$this->service->associate(5, 7);
	}

	public function testUnknownCampaignIsReported(): void {
		$this->offers->method('findById')->willReturn($this->offer());
		$this->campaigns->method('findByIdForUpdate')->willReturn(null);
		$this->expectException(CampaignNotFoundException::class);
		$this->service->associate(5, 7);
	}

	public function testDissociatingDeactivatesRatherThanDeleting(): void {
		$this->campaigns->method('findByIdForUpdate')->willReturn($this->campaign());
		$link = $this->link(true);
		$this->links->method('findByCampaignAndOffer')->willReturn($link);
		$this->links->expects($this->once())->method('update')->willReturnArgument(0);
		$this->links->expects($this->never())->method('delete');

		$this->service->dissociate(5, 7);

		$this->assertFalse($link->getActive());
	}

	public function testDissociatingSomethingNotLinkedIsANoOp(): void {
		$this->campaigns->method('findByIdForUpdate')->willReturn($this->campaign());
		$this->links->method('findByCampaignAndOffer')->willReturn(null);
		$this->links->expects($this->never())->method('update');

		$this->service->dissociate(5, 7);
		$this->addToAssertionCount(1);
	}

	public function testAssociationNeverTouchesTheOfferItself(): void {
		$this->offers->method('findById')->willReturn($this->offer());
		$this->offers->expects($this->never())->method('update');
		$this->offers->expects($this->never())->method('insert');
		$this->campaigns->method('findByIdForUpdate')->willReturn($this->campaign());
		$this->links->method('findByCampaignAndOffer')->willReturn(null);
		$this->links->method('insert')->willReturnArgument(0);

		$this->service->associate(5, 7);
	}
}
