<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Tests\Unit\Enum;

use OCA\Libresign\Enum\Campaign\CampaignPurpose;
use OCA\Libresign\Enum\Campaign\CanonicalCampaign;

final class CanonicalCampaignTest extends \OCA\Libresign\Tests\Unit\TestCase {
	public function testTheCanonicalCodesAreStable(): void {
		$this->assertSame(['INVITE_USER_CAMPAIGN', 'FEATURED_OFFERS_CAMPAIGN'], CanonicalCampaign::codes());
		foreach (CanonicalCampaign::cases() as $case) {
			$this->assertSame($case->name, $case->value, 'case name equals code');
		}
	}

	public function testPurposeIsDerivedFromTheCode(): void {
		$this->assertSame(CampaignPurpose::REFERRAL, CanonicalCampaign::INVITE_USER_CAMPAIGN->purpose());
		$this->assertSame(CampaignPurpose::MERCHANDISING, CanonicalCampaign::FEATURED_OFFERS_CAMPAIGN->purpose());
		$this->assertSame(CampaignPurpose::REFERRAL, CanonicalCampaign::purposeOf('INVITE_USER_CAMPAIGN'));
		$this->assertSame(CampaignPurpose::MERCHANDISING, CanonicalCampaign::purposeOf('FEATURED_OFFERS_CAMPAIGN'));
		$this->assertSame(CampaignPurpose::CUSTOM, CanonicalCampaign::purposeOf('LAUNCH'));
	}

	public function testOnlyTheExactCodeIsCanonical(): void {
		$this->assertSame(CanonicalCampaign::INVITE_USER_CAMPAIGN, CanonicalCampaign::fromCode('INVITE_USER_CAMPAIGN'));
		$this->assertNull(CanonicalCampaign::fromCode('invite_user_campaign'));
		$this->assertNull(CanonicalCampaign::fromCode('INVITE_USER_CAMPAIGN_2'));
		$this->assertSame(CampaignPurpose::CUSTOM, CanonicalCampaign::purposeOf('invite_user_campaign'));
	}

	/**
	 * @dataProvider imitations
	 */
	public function testImitationsAreRecognisedCaseInsensitively(string $code, bool $imitates): void {
		$this->assertSame($imitates, CanonicalCampaign::imitates($code));
	}

	public static function imitations(): array {
		return [
			'exact is canonical, not an imitation' => ['FEATURED_OFFERS_CAMPAIGN', false],
			'lower' => ['featured_offers_campaign', true],
			'mixed' => ['Invite_User_Campaign', true],
			'unrelated' => ['LAUNCH', false],
			'prefix only' => ['FEATURED_OFFERS', false],
			'suffix is a different code' => ['FEATURED_OFFERS_CAMPAIGN_2', false],
		];
	}

	public function testEveryCanonicalCampaignHasANameToOffer(): void {
		foreach (CanonicalCampaign::cases() as $case) {
			$this->assertNotSame('', $case->defaultName());
		}
	}
}
