<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Tests\Unit\Service\Offer;

use OCA\Libresign\Db\Offer;
use OCA\Libresign\Db\OfferMapper;
use OCA\Libresign\Db\OfferVersionMapper;
use OCA\Libresign\Enum\Offer\OfferClassification;
use OCA\Libresign\Enum\Offer\OfferType;
use OCA\Libresign\Enum\ProductCode;
use OCA\Libresign\Exception\Offer\StaleOfferVersionException;
use OCA\Libresign\Service\Offer\OfferPublicationService;
use OCA\Libresign\Service\Offer\OfferService;
use OCA\Libresign\Service\Offer\OfferVersionTerms;
use OCA\Libresign\Service\Product\ProductService;
use OCP\IDBConnection;
use OCP\Server;

/**
 * @group DB
 */
final class OfferPublicationDbTest extends \OCA\Libresign\Tests\Unit\TestCase {
	private const CODE = 'OFFERPUBDBTEST';

	public function setUp(): void {
		parent::setUp();
		Server::get(ProductService::class)->getDefaultByCode(ProductCode::SIGN_DOCUMENT->value);
		$this->deleteTestRows();
	}

	public function tearDown(): void {
		$this->deleteTestRows();
		parent::tearDown();
	}

	public function testStalePublicationLeavesTheStoredStateUntouched(): void {
		$offer = Server::get(OfferService::class)
			->createDraft(self::CODE, OfferClassification::CREDIT_PACK, ProductCode::SIGN_DOCUMENT);
		$publisher = Server::get(OfferPublicationService::class);
		$terms = new OfferVersionTerms(OfferType::FIXED, 50, 50, 8000, '{"type":"none"}');

		$first = $publisher->publish($offer->getId(), null, $terms);
		try {
			$publisher->publish($offer->getId(), null, $terms);
			$this->fail('Expected a stale publication');
		} catch (StaleOfferVersionException) {
		}

		$stored = Server::get(OfferMapper::class)->findById($offer->getId());
		$this->assertSame($first->getId(), $stored?->getCurrentVersionId());
		$this->assertSame(1, Server::get(OfferVersionMapper::class)->maxVersionForOffer($offer->getId()));
	}

	private function deleteTestRows(): void {
		$offer = Server::get(OfferMapper::class)->findByCode(self::CODE);
		if (!$offer instanceof Offer) {
			return;
		}
		$db = Server::get(IDBConnection::class);
		foreach (['gopaperless_offer_versions' => 'offer_id', 'gopaperless_offers' => 'id'] as $table => $column) {
			$qb = $db->getQueryBuilder();
			$qb->delete($table)->where($qb->expr()->eq($column, $qb->createNamedParameter($offer->getId())));
			$qb->executeStatement();
		}
	}
}
