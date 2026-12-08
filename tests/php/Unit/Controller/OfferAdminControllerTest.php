<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Tests\Unit\Controller;

use OCA\Libresign\Controller\OfferAdminController;
use OCA\Libresign\Db\Offer;
use OCA\Libresign\Db\OfferMapper;
use OCA\Libresign\Db\OfferVersionMapper;
use OCA\Libresign\Enum\Offer\OfferClassification;
use OCA\Libresign\Enum\Offer\OfferStatus;
use OCA\Libresign\Enum\Offer\OfferType;
use OCA\Libresign\Enum\ProductCode;
use OCA\Libresign\Exception\Offer\InvalidOfferTermsException;
use OCA\Libresign\Exception\Offer\OfferNotPublishableException;
use OCA\Libresign\Exception\Offer\StaleOfferVersionException;
use OCA\Libresign\Service\Offer\OfferPublicationService;
use OCA\Libresign\Service\Offer\OfferService;
use OCA\Libresign\Service\Offer\OfferVersionTerms;
use OCA\Libresign\Tests\Unit\Service\Pricing\OfferFixtures;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\IRequest;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\LoggerInterface;

final class OfferAdminControllerTest extends \OCA\Libresign\Tests\Unit\TestCase {
	use OfferFixtures {
		activeOffer as private baseActiveOffer;
	}

	private OfferService&MockObject $offers;
	private OfferPublicationService&MockObject $publication;
	private OfferMapper&MockObject $offerMapper;
	private OfferVersionMapper&MockObject $versionMapper;
	private OfferAdminController $controller;

	private function activeOffer(int $currentVersionId = 101): Offer {
		$offer = $this->baseActiveOffer($currentVersionId);
		$offer->setClassificationEnum(OfferClassification::CREDIT_PACK);

		return $offer;
	}

	public function setUp(): void {
		parent::setUp();
		$this->offers = $this->createMock(OfferService::class);
		$this->publication = $this->createMock(OfferPublicationService::class);
		$this->offerMapper = $this->createMock(OfferMapper::class);
		$this->versionMapper = $this->createMock(OfferVersionMapper::class);
		$this->controller = new OfferAdminController(
			$this->createMock(IRequest::class),
			$this->offers,
			$this->publication,
			$this->offerMapper,
			$this->versionMapper,
			$this->createMock(LoggerInterface::class),
		);
	}

	public function testEveryEndpointIsBehindTheFrameworkAdminGate(): void {
		$routed = 0;
		foreach ((new \ReflectionClass(OfferAdminController::class))->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
			if ($method->getAttributes(ApiRoute::class) === []) {
				continue;
			}
			$routed++;
			$this->assertSame([], $method->getAttributes(NoAdminRequired::class), $method->getName() . ' must stay admin-only');
		}
		$this->assertSame(5, $routed);
	}

	public function testListMergesEveryStatusNewestFirstWithTheCurrentTerms(): void {
		$draft = $this->activeOffer();
		$draft->setId(3);
		$draft->setStatusEnum(OfferStatus::DRAFT);
		$draft->setCurrentVersionId(null);
		$live = $this->activeOffer(101);
		$retired = $this->activeOffer(101);
		$retired->setId(1);
		$retired->setStatusEnum(OfferStatus::RETIRED);

		$this->offerMapper->method('listByStatus')->willReturnCallback(fn (OfferStatus $s) => match ($s) {
			OfferStatus::DRAFT => [$draft],
			OfferStatus::ACTIVE => [$live],
			OfferStatus::RETIRED => [$retired],
		});
		$this->versionMapper->method('findById')->with(101)->willReturn($this->fixedVersion());

		$data = $this->controller->list()->getData();

		$this->assertSame([7, 3, 1], array_column($data['offers'], 'id'));
		$this->assertNull($data['offers'][1]['currentVersion']);
		$this->assertSame(8000, $data['offers'][0]['currentVersion']['unitAmount']);
		$this->assertSame(['type' => 'percent', 'percentBps' => 1000], $data['offers'][0]['currentVersion']['pricingRule']);
	}

	public function testShowReturnsTheWholeHistoryNewestFirst(): void {
		$this->offerMapper->method('findById')->with(7)->willReturn($this->activeOffer(102));
		$this->versionMapper->method('maxVersionForOffer')->willReturn(2);
		$v1 = $this->fixedVersion(101, 1);
		$v2 = $this->fixedVersion(102, 2);
		$this->versionMapper->method('findByOfferAndVersion')->willReturnMap([[7, 1, $v1], [7, 2, $v2]]);
		$this->versionMapper->method('findById')->willReturn($v2);

		$data = $this->controller->show(7)->getData();

		$this->assertSame([2, 1], array_column($data['versions'], 'version'));
		$this->assertSame(102, $data['offer']['currentVersion']['id']);
	}

	public function testShowOfAnUnknownOfferIs404(): void {
		$this->offerMapper->method('findById')->willReturn(null);

		$this->assertSame(Http::STATUS_NOT_FOUND, $this->controller->show(99)->getStatus());
	}

	public function testCreateDelegatesToTheServiceAndReturnsTheDraft(): void {
		$draft = $this->activeOffer();
		$draft->setStatusEnum(OfferStatus::DRAFT);
		$draft->setCurrentVersionId(null);
		$this->offers->expects($this->once())->method('createDraft')
			->with('PACK_50', OfferClassification::CREDIT_PACK, ProductCode::SIGN_DOCUMENT, null, null)
			->willReturn($draft);

		$response = $this->controller->create(' PACK_50 ', 'credit_pack', 'sign_document');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame('draft', $response->getData()['offer']['status']);
	}

	public function testCreateRejectsUnknownEnumsAndBadDatesWithoutCallingTheService(): void {
		$this->offers->expects($this->never())->method('createDraft');

		$this->assertSame(Http::STATUS_BAD_REQUEST, $this->controller->create('X', 'NOPE', 'SIGN_DOCUMENT')->getStatus());
		$this->assertSame(Http::STATUS_BAD_REQUEST, $this->controller->create('X', 'CREDIT_PACK', 'NOPE')->getStatus());
		$this->assertSame(Http::STATUS_BAD_REQUEST, $this->controller->create('X', 'CREDIT_PACK', 'SIGN_DOCUMENT', 'not a date')->getStatus());
	}

	public function testCreateReportsADuplicateCodeAsAValidationError(): void {
		$this->offers->method('createDraft')->willThrowException(new InvalidOfferTermsException('An offer with this code already exists'));

		$response = $this->controller->create('PACK_50', 'CREDIT_PACK', 'SIGN_DOCUMENT');

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame('An offer with this code already exists', $response->getData()['error']);
	}

	public function testPublishPassesTheExpectedVersionAndTermsThroughUnchanged(): void {
		$this->offerMapper->method('findById')->willReturn($this->activeOffer(102));
		$published = $this->fixedVersion(102, 2);
		$this->publication->expects($this->once())->method('publish')
			->with(7, 101, $this->callback(function (OfferVersionTerms $t): bool {
				return $t->quantityModel === OfferType::FLEXIBLE
					&& [$t->minQuantity, $t->maxQuantity, $t->quantityStep, $t->unitAmount] === [5, 100, 5, 8000]
					&& $t->pricingRule === '{"type":"none"}'
					&& $t->currency === 'KES';
			}))
			->willReturn($published);

		$response = $this->controller->publish(7, 101, 'flexible', 5, 100, 8000, '{"type":"none"}', 'kes', 5);

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(2, $response->getData()['version']['version']);
	}

	public function testAFirstPublicationSendsNullAsTheExpectedVersion(): void {
		$this->offerMapper->method('findById')->willReturn($this->activeOffer());
		$this->publication->expects($this->once())->method('publish')->with(7, null, $this->anything())->willReturn($this->fixedVersion());

		$this->controller->publish(7, null, 'FIXED', 50, 50, 8000, '{"type":"none"}');
	}

	public function testAConcurrentPublicationIsAConflictThatNamesTheNewCurrentVersion(): void {
		$this->offerMapper->method('findById')->willReturn($this->activeOffer());
		$this->publication->method('publish')->willThrowException(new StaleOfferVersionException(101, 103));

		$response = $this->controller->publish(7, 101, 'FIXED', 50, 50, 8000, '{"type":"none"}');

		$this->assertSame(Http::STATUS_CONFLICT, $response->getStatus());
		$this->assertSame(['STALE_OFFER_VERSION', 103], [$response->getData()['code'], $response->getData()['currentVersionId']]);
	}

	public function testPublishingARetiredOfferIsAConflict(): void {
		$this->offerMapper->method('findById')->willReturn($this->activeOffer());
		$this->publication->method('publish')->willThrowException(new OfferNotPublishableException('A retired offer cannot be published'));

		$this->assertSame(Http::STATUS_CONFLICT, $this->controller->publish(7, 101, 'FIXED', 50, 50, 8000, '{"type":"none"}')->getStatus());
	}

	public function testInvalidTermsAreReportedAsValidationErrorsNotServerErrors(): void {
		$this->offerMapper->method('findById')->willReturn($this->activeOffer());
		$this->publication->method('publish')->willThrowException(new InvalidOfferTermsException('FIXED offers need min == max'));

		$response = $this->controller->publish(7, 101, 'FIXED', 1, 50, 8000, '{"type":"none"}');

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame('FIXED offers need min == max', $response->getData()['error']);
	}

	public function testPublishChecksTheOfferExistsAndTheQuantityModelIsKnown(): void {
		$this->publication->expects($this->never())->method('publish');
		$this->offerMapper->method('findById')->willReturn(null);

		$this->assertSame(Http::STATUS_BAD_REQUEST, $this->controller->publish(7, null, 'WEIRD', 1, 1, 1, '{}')->getStatus());
		$this->assertSame(Http::STATUS_NOT_FOUND, $this->controller->publish(7, null, 'FIXED', 1, 1, 1, '{}')->getStatus());
	}

	public function testRetireDelegatesAndReturnsTheRetiredOffer(): void {
		$retired = $this->activeOffer();
		$retired->setStatusEnum(OfferStatus::RETIRED);
		$this->offerMapper->method('findById')->willReturn($this->activeOffer());
		$this->offers->expects($this->once())->method('retire')->with(7)->willReturn($retired);
		$this->versionMapper->method('findById')->willReturn($this->fixedVersion());

		$response = $this->controller->retire(7);

		$this->assertSame('retired', $response->getData()['offer']['status']);
	}

	public function testRetiringAnUnknownOfferIs404(): void {
		$this->offerMapper->method('findById')->willReturn(null);
		$this->offers->expects($this->never())->method('retire');

		$this->assertSame(Http::STATUS_NOT_FOUND, $this->controller->retire(9)->getStatus());
	}

	public function testPublishedVersionsAreNeverWrittenByTheAdminSurface(): void {
		$this->offerMapper->method('findById')->willReturn($this->activeOffer());
		$this->publication->method('publish')->willReturn($this->fixedVersion());
		foreach (['update', 'insert', 'delete', 'insertOrUpdate'] as $write) {
			$this->versionMapper->expects($this->never())->method($write);
		}

		$this->controller->publish(7, 101, 'FIXED', 50, 50, 8000, '{"type":"none"}');
		$this->controller->show(7);
	}
}
