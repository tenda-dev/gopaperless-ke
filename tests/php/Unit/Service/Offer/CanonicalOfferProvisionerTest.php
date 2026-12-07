<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Tests\Unit\Service\Offer;

use InvalidArgumentException;
use OCA\Libresign\Db\Offer;
use OCA\Libresign\Db\OfferMapper;
use OCA\Libresign\Db\OfferVersion;
use OCA\Libresign\Db\Product;
use OCA\Libresign\Db\ProductMapper;
use OCA\Libresign\Enum\Offer\OfferClassification;
use OCA\Libresign\Enum\Offer\OfferStatus;
use OCA\Libresign\Enum\Offer\OfferType;
use OCA\Libresign\Enum\ProductCode;
use OCA\Libresign\Exception\Offer\InvalidOfferTermsException;
use OCA\Libresign\Exception\Offer\StaleOfferVersionException;
use OCA\Libresign\Exception\Quote\OfferUnavailableException;
use OCA\Libresign\Service\Offer\CanonicalOfferProvisioner as Provisioner;
use OCA\Libresign\Service\Offer\OfferPublicationService;
use OCA\Libresign\Service\Offer\OfferService;
use OCA\Libresign\Service\Offer\OfferVersionTerms;
use OCA\Libresign\Service\Offer\OfferVersionValidator;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\LoggerInterface;

final class CanonicalOfferProvisionerTest extends \OCA\Libresign\Tests\Unit\TestCase {
	private const STANDARD = 'SIGN_DOCUMENT_STANDARD';
	private const DISCOUNTED = 'SIGN_DOCUMENT_DISCOUNTED';

	private OfferMapper&MockObject $offers;
	private OfferService&MockObject $offerService;
	private OfferPublicationService&MockObject $publication;
	private ProductMapper&MockObject $products;
	private LoggerInterface&MockObject $logger;
	private Provisioner $provisioner;

	public function setUp(): void {
		parent::setUp();
		$this->offers = $this->createMock(OfferMapper::class);
		$this->offerService = $this->createMock(OfferService::class);
		$this->publication = $this->createMock(OfferPublicationService::class);
		$this->products = $this->createMock(ProductMapper::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->products->method('findDefaultByCode')->with('SIGN_DOCUMENT')->willReturn($this->product());
		// No real sleeping in unit tests.
		$this->provisioner = new Provisioner($this->offers, $this->offerService, $this->publication, $this->products, $this->logger, 0);
	}

	/**
	 * @dataProvider canonicalCodes
	 */
	public function testAMissingOfferIsProvisionedOnExplicitRequestAndNothingElseIs(string $code, string $other): void {
		$looked = [];
		$this->offers->method('findByCode')->willReturnCallback(static function (string $c) use (&$looked): ?Offer {
			$looked[] = $c;
			return null;
		});
		$this->offers->method('findById')->willReturn($this->offer(11, $code, currentVersionId: 100));
		$this->offerService->expects($this->once())->method('createDraft')
			->with($code, OfferClassification::CREDIT_PACK, ProductCode::SIGN_DOCUMENT)
			->willReturn($this->offer(11, $code));
		$this->publication->expects($this->once())->method('publish')
			->with(11, null, $this->isInstanceOf(OfferVersionTerms::class))
			->willReturn(new OfferVersion());

		$offer = $this->provisioner->ensure($code);

		$this->assertSame($code, $offer->getCode());
		$this->assertSame(100, $offer->getCurrentVersionId());
		// The other canonical Offer was never even looked up, let alone created.
		$this->assertSame([$code], $looked);
		$this->assertNotContains($other, $looked);
	}

	/**
	 * @dataProvider canonicalCodes
	 */
	public function testAnExistingPublishedOfferIsReturnedUnchanged(string $code): void {
		$existing = $this->offer(5, $code, currentVersionId: 99);
		$this->offers->method('findByCode')->with($code)->willReturn($existing);
		$this->offerService->expects($this->never())->method('createDraft');
		$this->publication->expects($this->never())->method('publish');
		$this->offers->expects($this->never())->method('update');

		$this->assertSame($existing, $this->provisioner->ensure($code));
	}

	/**
	 * @dataProvider canonicalCodes
	 */
	public function testRepeatedResolutionCreatesNothingTheSecondTime(string $code): void {
		$stored = null;
		$this->offers->method('findByCode')->willReturnCallback(static function () use (&$stored): ?Offer {
			return $stored;
		});
		$this->offers->method('findById')->willReturnCallback(static function () use (&$stored): ?Offer {
			return $stored;
		});
		$this->offerService->expects($this->once())->method('createDraft')
			->willReturnCallback(function () use (&$stored, $code): Offer {
				return $stored = $this->offer(3, $code);
			});
		$this->publication->expects($this->once())->method('publish')
			->willReturnCallback(function () use (&$stored): OfferVersion {
				$stored->setCurrentVersionId(70);
				return new OfferVersion();
			});

		$first = $this->provisioner->ensure($code);
		$second = $this->provisioner->ensure($code);

		$this->assertSame(70, $first->getCurrentVersionId());
		$this->assertSame($first, $second);
	}

	public static function canonicalCodes(): array {
		return [
			'standard' => [self::STANDARD, self::DISCOUNTED],
			'discounted' => [self::DISCOUNTED, self::STANDARD],
		];
	}

	public function testOnlyTheTwoCanonicalCodesAreAccepted(): void {
		$this->offers->expects($this->never())->method('findByCode');
		$this->offerService->expects($this->never())->method('createDraft');

		foreach (['PROMO_2026', 'sign_document_standard', '', 'CERTIFICATE_ACCESS'] as $code) {
			try {
				$this->provisioner->ensure($code);
				$this->fail("Accepted $code");
			} catch (InvalidArgumentException) {
			}
		}
	}

	public function testTheProvisionedTermsAreTheAgreedOnesAndPassTheRealValidator(): void {
		$this->offers->method('findByCode')->willReturn(null);
		$this->offers->method('findById')->willReturn($this->offer(1, self::STANDARD, currentVersionId: 1));
		$this->offerService->method('createDraft')
			->willReturnCallback(fn (string $code) => $this->offer($code === self::STANDARD ? 1 : 2, $code));
		$terms = [];
		$this->publication->method('publish')
			->willReturnCallback(function (int $offerId, ?int $expected, OfferVersionTerms $t) use (&$terms): OfferVersion {
				$terms[$offerId] = $t;
				return new OfferVersion();
			});

		$this->provisioner->ensure(self::STANDARD);
		$this->provisioner->ensure(self::DISCOUNTED);

		foreach ($terms as $t) {
			$this->assertSame(OfferType::FLEXIBLE, $t->quantityModel);
			$this->assertSame([1, 100, 100, 1, 'KES'], [$t->minQuantity, $t->maxQuantity, $t->unitAmount, $t->quantityStep, $t->currency]);
			// The domain validator, not a copy of its rules, accepts them.
			(new OfferVersionValidator())->validate($t, 1);
		}
		$this->assertSame('{"type":"none"}', $terms[1]->pricingRule);
		$this->assertSame(
			[
				'type' => 'tiered',
				'strategy' => 'WHOLE_ORDER',
				'tiers' => [
					['minQty' => 1, 'maxQty' => 9, 'percentBps' => 0],
					['minQty' => 10, 'maxQty' => 19, 'percentBps' => 500],
					['minQty' => 20, 'maxQty' => 49, 'percentBps' => 1000],
					['minQty' => 50, 'maxQty' => 100, 'percentBps' => 1500],
				],
			],
			json_decode($terms[2]->pricingRule, true),
		);
	}

	public function testARetiredOfferIsNotReactivatedOrReplaced(): void {
		$this->offers->method('findByCode')->willReturn($this->offer(3, self::STANDARD, currentVersionId: 9, status: OfferStatus::RETIRED));
		$this->offerService->expects($this->never())->method('createDraft');
		$this->publication->expects($this->never())->method('publish');
		$this->offers->expects($this->never())->method('update');

		$this->expectException(OfferUnavailableException::class);
		$this->provisioner->ensure(self::STANDARD);
	}

	public function testAnOfferOwnedByAnotherProductIsNotRepaired(): void {
		$foreign = $this->offer(3, self::STANDARD, currentVersionId: 9);
		$foreign->setProductCode('CERTIFICATE_ACCESS');
		$this->offers->method('findByCode')->willReturn($foreign);
		$this->publication->expects($this->never())->method('publish');
		$this->offers->expects($this->never())->method('update');
		$this->logger->expects($this->atLeastOnce())->method('error');

		try {
			$this->provisioner->ensure(self::STANDARD);
			$this->fail('Expected a refusal');
		} catch (OfferUnavailableException) {
		}
		$this->assertSame('CERTIFICATE_ACCESS', $foreign->getProductCode());
	}

	public function testAnExistingPublishedVersionIsNeverRepublished(): void {
		$this->offers->method('findByCode')->willReturn($this->offer(3, self::DISCOUNTED, currentVersionId: 42));
		$this->publication->expects($this->never())->method('publish');

		$this->assertSame(42, $this->provisioner->ensure(self::DISCOUNTED)->getCurrentVersionId());
	}

	public function testAnExistingDraftWithoutAPublishedVersionIsNotPublishedByUs(): void {
		$draft = $this->offer(3, self::STANDARD, status: OfferStatus::DRAFT);
		$this->offers->method('findByCode')->willReturn($draft);
		$this->offers->method('findById')->willReturn($draft);
		$this->publication->expects($this->never())->method('publish');
		$this->offerService->expects($this->never())->method('createDraft');
		$this->logger->expects($this->atLeastOnce())->method('error');

		$this->expectException(OfferUnavailableException::class);
		$this->expectExceptionMessage('Offer Management');
		$this->provisioner->ensure(self::STANDARD);
	}

	public function testALoserOfTheCreationRaceWaitsForTheWinnersVersionAndPublishesNothing(): void {
		$lookups = 0;
		$this->offers->method('findByCode')->willReturnCallback(function () use (&$lookups): ?Offer {
			// Missing on the first look; present (still a draft) afterwards.
			return ++$lookups === 1 ? null : $this->offer(7, self::STANDARD, status: OfferStatus::DRAFT);
		});
		$this->offerService->expects($this->once())->method('createDraft')
			->willThrowException(new InvalidOfferTermsException('An offer with this code already exists'));
		$reads = 0;
		$this->offers->method('findById')->willReturnCallback(function () use (&$reads): Offer {
			// The winner's publication lands on the second re-read.
			return $this->offer(7, self::STANDARD, currentVersionId: ++$reads >= 2 ? 55 : null);
		});
		$this->publication->expects($this->never())->method('publish');

		$offer = $this->provisioner->ensure(self::STANDARD);

		$this->assertSame(55, $offer->getCurrentVersionId());
	}

	public function testALoserWhoNeverSeesTheWinnersRowRethrowsTheConflict(): void {
		$this->offers->method('findByCode')->willReturn(null);
		$this->offerService->method('createDraft')->willThrowException(new InvalidOfferTermsException('terms rejected'));
		$this->publication->expects($this->never())->method('publish');

		$this->expectException(InvalidOfferTermsException::class);
		$this->provisioner->ensure(self::STANDARD);
	}

	public function testTheCreatorTreatsAStalePublicationAsSomeoneElseHavingPublished(): void {
		$this->offers->method('findByCode')->willReturn(null);
		$this->offers->method('findById')->willReturn($this->offer(9, self::STANDARD, currentVersionId: 50));
		$this->offerService->method('createDraft')->willReturn($this->offer(9, self::STANDARD));
		$this->publication->expects($this->once())->method('publish')->willThrowException(new StaleOfferVersionException(null, 50));

		$this->assertSame(50, $this->provisioner->ensure(self::STANDARD)->getCurrentVersionId());
	}

	public function testTheCreatorRefusesWhenTheConcurrentlyPublishedOfferIsNotUsable(): void {
		$this->offers->method('findByCode')->willReturn(null);
		$this->offerService->method('createDraft')->willReturn($this->offer(9, self::STANDARD));
		$this->publication->expects($this->once())->method('publish')->willThrowException(new StaleOfferVersionException(null, 50));
		// The concurrent winner's version exists, but the Offer is now retired.
		$this->offers->method('findById')->willReturn($this->offer(9, self::STANDARD, currentVersionId: 50, status: OfferStatus::RETIRED));

		$this->expectException(OfferUnavailableException::class);
		$this->provisioner->ensure(self::STANDARD);
	}

	public function testTheCreatorRefusesWhenTheOfferIsRetiredBetweenPublicationAndReload(): void {
		$this->offers->method('findByCode')->willReturn(null);
		$this->offerService->method('createDraft')->willReturn($this->offer(9, self::STANDARD));
		// Our own publication succeeds, then an administrator retires the Offer before we re-read it.
		$this->publication->expects($this->once())->method('publish')->willReturn(new OfferVersion());
		$this->offers->method('findById')->willReturn($this->offer(9, self::STANDARD, currentVersionId: 60, status: OfferStatus::RETIRED));

		$this->expectException(OfferUnavailableException::class);
		$this->provisioner->ensure(self::STANDARD);
	}

	public function testAnExistingOfferWithAnUnexpectedClassificationIsRefusedAndNotRepaired(): void {
		$offer = $this->offer(4, self::STANDARD, currentVersionId: 8, classification: OfferClassification::PROMOTIONAL);
		$this->offers->method('findByCode')->willReturn($offer);
		$this->offerService->expects($this->never())->method('createDraft');
		$this->publication->expects($this->never())->method('publish');
		$this->offers->expects($this->never())->method('update');
		$this->logger->expects($this->atLeastOnce())->method('error');

		try {
			$this->provisioner->ensure(self::STANDARD);
			$this->fail('Expected a refusal');
		} catch (OfferUnavailableException) {
		}
		$this->assertSame(OfferClassification::PROMOTIONAL, $offer->getClassificationEnum());
	}

	public function testTheProductIsNeverCreatedAndAMissingOneFailsClearly(): void {
		$products = $this->createMock(ProductMapper::class);
		$products->method('findDefaultByCode')->willReturn(null);
		$products->expects($this->never())->method('insert');
		$provisioner = new Provisioner($this->offers, $this->offerService, $this->publication, $products, $this->logger, 0);
		$this->offerService->expects($this->never())->method('createDraft');

		$this->expectException(OfferUnavailableException::class);
		$provisioner->ensure(self::STANDARD);
	}

	/**
	 * @dataProvider ineligibleProducts
	 */
	public function testAnIneligibleProductBlocksProvisioning(bool $active, int $uses): void {
		$products = $this->createMock(ProductMapper::class);
		$products->method('findDefaultByCode')->willReturn($this->product($active, $uses));
		$provisioner = new Provisioner($this->offers, $this->offerService, $this->publication, $products, $this->logger, 0);
		$this->offerService->expects($this->never())->method('createDraft');

		$this->expectException(OfferUnavailableException::class);
		$provisioner->ensure(self::DISCOUNTED);
	}

	public static function ineligibleProducts(): array {
		return [
			'inactive' => [false, 1],
			'not one use per unit' => [true, 5],
		];
	}

	private function offer(int $id, string $code, ?int $currentVersionId = null, OfferStatus $status = OfferStatus::ACTIVE, OfferClassification $classification = OfferClassification::CREDIT_PACK): Offer {
		$offer = new Offer();
		$offer->setId($id);
		$offer->setCode($code);
		$offer->setProductCode(ProductCode::SIGN_DOCUMENT->value);
		$offer->setClassificationEnum($classification);
		$offer->setStatusEnum($status);
		$offer->setCurrentVersionId($currentVersionId);

		return $offer;
	}

	private function product(bool $active = true, int $uses = 1): Product {
		$product = new Product();
		$product->setCode('SIGN_DOCUMENT');
		$product->setIsDefault(true);
		$product->setActive($active);
		$product->setUses($uses);

		return $product;
	}
}
