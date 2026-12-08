<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Tests\Unit\Service\Campaign;

use OCA\Libresign\Exception\LibresignException;
use OCA\Libresign\Service\Campaign\CampaignAccessService;
use OCP\Exceptions\AppConfigTypeConflictException;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IUser;
use PHPUnit\Framework\MockObject\MockObject;

final class CampaignAccessServiceTest extends \OCA\Libresign\Tests\Unit\TestCase {
	private IAppConfig&MockObject $appConfig;
	private IGroupManager&MockObject $groups;
	private CampaignAccessService $service;

	public function setUp(): void {
		parent::setUp();
		$this->appConfig = $this->createMock(IAppConfig::class);
		$this->groups = $this->createMock(IGroupManager::class);
		$this->service = new CampaignAccessService($this->appConfig, $this->groups);
	}

	private function user(string $uid = 'u1'): IUser {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);

		return $user;
	}

	private function enabled(bool $on): void {
		$this->appConfig->method('getValueBool')->with('libresign', 'campaigns_enabled', false)->willReturn($on);
	}

	public function testDisabledByDefault(): void {
		$this->appConfig->expects($this->once())->method('getValueBool')->with('libresign', 'campaigns_enabled', false)->willReturnArgument(2);
		$this->assertFalse($this->service->isEnabled());
	}

	public function testMistypedFlagFailsClosed(): void {
		$this->appConfig->method('getValueBool')->willThrowException(new AppConfigTypeConflictException('x'));
		$this->assertFalse($this->service->isEnabled());
	}

	public function testDisabledFeatureRefusesEvenAnAdmin(): void {
		$this->enabled(false);
		$this->groups->method('isAdmin')->willReturn(true);

		$this->expectException(LibresignException::class);
		$this->service->assertManage($this->user());
	}

	public function testAdminsManage(): void {
		$this->enabled(true);
		$this->groups->method('isAdmin')->willReturn(true);
		$this->service->assertManage($this->user());
		$this->assertTrue($this->service->canManage($this->user()));
	}

	public function testCampaignManagersManage(): void {
		$this->enabled(true);
		$this->groups->method('isAdmin')->willReturn(false);
		$this->groups->method('getUserGroupIds')->willReturn(['staff', 'campaign_managers']);
		$this->assertTrue($this->service->canManage($this->user()));
	}

	public function testOutsidersAreRefusedWithTheSameForbiddenAsADisabledFeature(): void {
		$this->enabled(true);
		$this->groups->method('isAdmin')->willReturn(false);
		$this->groups->method('getUserGroupIds')->willReturn(['staff']);

		try {
			$this->service->assertManage($this->user());
			$this->fail('Expected a refusal');
		} catch (LibresignException $e) {
			$this->assertSame(403, $e->getCode());
			$this->assertSame('Forbidden', $e->getMessage());
		}
	}

	public function testAnonymousVisitorsAreNeverManagers(): void {
		$this->enabled(true);
		$this->assertFalse($this->service->canManage(null));
	}

	public function testManagersGroupIsCreatedLazilyAndOnlyOnce(): void {
		$this->enabled(true);
		$this->groups->method('isAdmin')->willReturn(true);
		$this->groups->method('groupExists')->with('campaign_managers')->willReturn(false);
		$this->groups->expects($this->once())->method('createGroup')->with('campaign_managers');

		$this->service->canManage($this->user());
		$this->service->canManage($this->user());
	}

	public function testAGroupCreationFailureNeverBreaksAuthorization(): void {
		$this->enabled(true);
		$this->groups->method('isAdmin')->willReturn(true);
		$this->groups->method('groupExists')->willThrowException(new \RuntimeException('ldap down'));

		$this->assertTrue($this->service->canManage($this->user()));
	}

	public function testAnyAuthenticatedUserPassesTheEnabledGateAlone(): void {
		$this->enabled(true);
		$this->service->assertEnabled();
		$this->addToAssertionCount(1);
	}

	public function testAnalyticsFollowTheManagementPolicy(): void {
		$this->enabled(true);
		$this->groups->method('isAdmin')->willReturn(false);
		$this->groups->method('getUserGroupIds')->willReturn([]);
		$this->expectException(LibresignException::class);
		$this->service->assertViewAnalytics($this->user());
	}
}
