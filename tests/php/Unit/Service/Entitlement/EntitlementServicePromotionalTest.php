<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Tests\Unit\Service\Entitlement;

use OCA\Libresign\Db\Entitlement;
use OCA\Libresign\Db\EntitlementMapper;
use OCA\Libresign\Db\SignRequestMapper;
use OCA\Libresign\Enum\EntitlementType;
use OCA\Libresign\Service\Entitlement\EntitlementService;
use OCA\Libresign\Service\Product\ProductService;
use OCP\IDBConnection;
use Psr\Log\LoggerInterface;

final class EntitlementServicePromotionalTest extends \OCA\Libresign\Tests\Unit\TestCase {
	public function testCreatePromotionalInsertsAPromotionalEntitlementInTheCallersTransaction(): void {
		$mapper = $this->createMock(EntitlementMapper::class);
		$db = $this->createMock(IDBConnection::class);
		$db->expects($this->never())->method('beginTransaction');
		$mapper->expects($this->once())->method('insert')->willReturnCallback(function (Entitlement $entitlement) {
			$this->assertSame('inviter', $entitlement->getUserId());
			$this->assertSame('SIGN_DOCUMENT', $entitlement->getProductCode());
			$this->assertSame(3, $entitlement->getRemainingUses());
			$this->assertSame(EntitlementType::PROMOTIONAL, $entitlement->getEntitlementType());

			return $entitlement;
		});
		$service = new EntitlementService(
			$mapper,
			$this->createMock(SignRequestMapper::class),
			$db,
			$this->createMock(ProductService::class),
			$this->createMock(LoggerInterface::class),
		);

		$service->createPromotional('inviter', 'SIGN_DOCUMENT', 3);
	}
}
