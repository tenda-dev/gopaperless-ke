<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Tests\Unit\Service\Pricing;

use OCA\Libresign\Db\OfferMapper;
use OCA\Libresign\Db\OfferVersionMapper;
use OCA\Libresign\Enum\Offer\OfferStatus;
use OCA\Libresign\Exception\Quote\InvalidPurchaseIntentException;
use OCA\Libresign\Exception\Quote\OfferNotFoundException;
use OCA\Libresign\Exception\Quote\OfferUnavailableException;
use OCA\Libresign\Service\Pricing\OfferResolver;
use OCA\Libresign\Service\Pricing\PurchaseIntent;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;

final class OfferResolverTest extends \OCA\Libresign\Tests\Unit\TestCase {
	use OfferFixtures;

	private const NOW = 1796000000;

	private OfferMapper&MockObject $offers;
	private OfferVersionMapper&MockObject $versions;
	private OfferResolver $resolver;

	public function setUp(): void {
		parent::setUp();
		$this->offers = $this->createMock(OfferMapper::class);
		$this->versions = $this->createMock(OfferVersionMapper::class);
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getTime')->willReturn(self::NOW);
		$this->resolver = new OfferResolver($this->offers, $this->versions, $time);
	}

	public function testResolvesByIdCodeOrVersionToTheCurrentVersion(): void {
		$offer = $this->activeOffer();
		$current = $this->fixedVersion(101);
		$this->offers->method('findById')->willReturn($offer);
		$this->offers->method('findByCode')->willReturn($offer);
		$this->versions->method('findById')->willReturnMap([[101, $current]]);

		foreach ([
			PurchaseIntent::forInitiation(7, null, null, null, null),
			PurchaseIntent::forInitiation(null, 'PACK_50', null, null, null),
			PurchaseIntent::forInitiation(null, null, 101, 'SIGN_CREDIT', null),
			PurchaseIntent::forInitiation(7, 'PACK_50', 101, null, null),
		] as $intent) {
			$resolved = $this->resolver->resolve($intent);
			$this->assertSame($offer, $resolved->offer);
			$this->assertSame($current, $resolved->version);
		}
	}

	public function testASupersededVersionIdStillResolvesToTheCurrentOne(): void {
		$offer = $this->activeOffer(102);
		$old = $this->fixedVersion(101, 1);
		$current = $this->fixedVersion(102, 2);
		$this->offers->method('findById')->willReturn($offer);
		$this->versions->method('findById')->willReturnMap([[101, $old], [102, $current]]);

		$resolved = $this->resolver->resolve(PurchaseIntent::forInitiation(null, null, 101, null, null));

		$this->assertSame($current, $resolved->version);
	}

	public function testUnknownIdentifiersAreNotFound(): void {
		$this->offers->method('findById')->willReturn(null);
		$this->offers->method('findByCode')->willReturn(null);
		$this->versions->method('findById')->willReturn(null);

		foreach ([
			PurchaseIntent::forInitiation(99, null, null, null, null),
			PurchaseIntent::forInitiation(null, 'NOPE', null, null, null),
			PurchaseIntent::forInitiation(null, null, 999, null, null),
		] as $intent) {
			try {
				$this->resolver->resolve($intent);
				$this->fail('should not resolve');
			} catch (OfferNotFoundException) {
				$this->addToAssertionCount(1);
			}
		}
	}

	public function testIdentifiersForDifferentOffersAreRejected(): void {
		$other = $this->activeOffer();
		$other->setId(8);
		$this->offers->method('findById')->willReturn($this->activeOffer());
		$this->offers->method('findByCode')->willReturn($other);

		$this->expectException(InvalidPurchaseIntentException::class);
		$this->resolver->resolve(PurchaseIntent::forInitiation(7, 'OTHER', null, null, null));
	}

	public function testConflictingProductCodeIsRejected(): void {
		$this->offers->method('findById')->willReturn($this->activeOffer());

		$this->expectException(InvalidPurchaseIntentException::class);
		$this->resolver->resolve(PurchaseIntent::forInitiation(7, null, null, 'SIGN_DOCUMENT', null));
	}

	#[DataProvider('unavailable')]
	public function testUnavailableOffers(callable $mutate): void {
		$offer = $this->activeOffer();
		$mutate($offer);
		$this->offers->method('findById')->willReturn($offer);
		$this->versions->method('findById')->willReturn($this->fixedVersion());

		$this->expectException(OfferUnavailableException::class);
		$this->resolver->resolve(PurchaseIntent::forInitiation(7, null, null, null, null));
	}

	public static function unavailable(): array {
		$at = static fn (int $t) => (new \DateTime())->setTimestamp($t);
		return [
			'draft' => [static fn ($o) => $o->setStatusEnum(OfferStatus::DRAFT)],
			'retired' => [static fn ($o) => $o->setStatusEnum(OfferStatus::RETIRED)],
			'not published' => [static fn ($o) => $o->setCurrentVersionId(null)],
			'not started' => [static fn ($o) => $o->setStartsAt($at(self::NOW + 1))],
			'ended' => [static fn ($o) => $o->setEndsAt($at(self::NOW))],
		];
	}

	public function testInsideItsWindowIsAvailable(): void {
		$offer = $this->activeOffer();
		$offer->setStartsAt((new \DateTime())->setTimestamp(self::NOW));
		$offer->setEndsAt((new \DateTime())->setTimestamp(self::NOW + 1));
		$this->offers->method('findById')->willReturn($offer);
		$this->versions->method('findById')->willReturn($this->fixedVersion());

		$this->assertSame($offer, $this->resolver->resolve(PurchaseIntent::forInitiation(7, null, null, null, null))->offer);
	}

	public function testAVersionOfAnotherOfferIsUnavailable(): void {
		$foreign = $this->fixedVersion();
		$foreign->setOfferId(8);
		$this->offers->method('findById')->willReturn($this->activeOffer());
		$this->versions->method('findById')->willReturn($foreign);

		$this->expectException(OfferUnavailableException::class);
		$this->resolver->resolve(PurchaseIntent::forInitiation(7, null, null, null, null));
	}
}
