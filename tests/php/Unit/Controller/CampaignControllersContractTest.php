<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Tests\Unit\Controller;

use OCA\Libresign\Controller\CampaignAdminController;
use OCA\Libresign\Controller\CampaignReferralConfigController;
use OCA\Libresign\Controller\ReferralController;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;

/**
 * Structural guarantees for the new controllers that do not need a database.
 */
final class CampaignControllersContractTest extends \OCA\Libresign\Tests\Unit\TestCase {
	/**
	 * @dataProvider controllers
	 */
	public function testNothingButTheClickEndpointsIsPublic(string $class): void {
		foreach ((new \ReflectionClass($class))->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
			if (str_starts_with($method->getDeclaringClass()->getName(), 'OCP\\')) {
				continue;
			}
			$this->assertSame([], $method->getAttributes(PublicPage::class), $class . '::' . $method->getName());
		}
	}

	public static function controllers(): array {
		return [[CampaignAdminController::class], [CampaignReferralConfigController::class], [ReferralController::class]];
	}

	/**
	 * Admin endpoints open to non-admins at the framework level, so the
	 * campaign_managers group works; the access service is then the only gate.
	 *
	 * @dataProvider adminControllers
	 */
	public function testAdminEndpointsDelegateAuthorizationToTheAccessService(string $class): void {
		$routes = 0;
		foreach ((new \ReflectionClass($class))->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
			if ($method->getDeclaringClass()->getName() !== $class || $method->isConstructor()) {
				continue;
			}
			$routes++;
			$this->assertNotSame([], $method->getAttributes(NoAdminRequired::class), $method->getName());
		}
		$this->assertGreaterThan(0, $routes);
	}

	public static function adminControllers(): array {
		return [[CampaignAdminController::class], [CampaignReferralConfigController::class]];
	}
}
