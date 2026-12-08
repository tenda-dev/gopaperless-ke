<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Tests\Unit\Db;

use OCA\Libresign\Db\Campaign;
use OCA\Libresign\Enum\Campaign\CampaignPurpose;
use OCA\Libresign\Enum\Campaign\CampaignStatus;

final class CampaignTest extends \OCA\Libresign\Tests\Unit\TestCase {
	private function valid(): Campaign {
		$campaign = new Campaign();
		$campaign->setUuid('u');
		$campaign->setCode('SPRING_2026');
		$campaign->setName('Spring');
		$campaign->setCreatedBy('admin');

		return $campaign;
	}

	public function testNewCampaignIsADraft(): void {
		$this->assertSame(CampaignStatus::DRAFT, (new Campaign())->getStatusEnum());
	}

	public function testValidCampaignPasses(): void {
		$this->valid()->validate();
		$this->addToAssertionCount(1);
	}

	/**
	 * @dataProvider invalidCodes
	 */
	public function testRejectsMalformedCodes(string $code): void {
		$campaign = $this->valid();
		$campaign->setCode($code);
		$this->expectException(\InvalidArgumentException::class);
		$campaign->validate();
	}

	public static function invalidCodes(): array {
		return ['empty' => [''], 'space' => ['A B'], 'leading hyphen' => ['-A'], 'too long' => [str_repeat('A', 65)]];
	}

	public function testRejectsBlankName(): void {
		$campaign = $this->valid();
		$campaign->setName('   ');
		$this->expectException(\InvalidArgumentException::class);
		$campaign->validate();
	}

	public function testRejectsWindowEndingBeforeItStarts(): void {
		$campaign = $this->valid();
		$campaign->setStartsAt(new \DateTime('2026-02-01'));
		$campaign->setEndsAt(new \DateTime('2026-01-01'));
		$this->expectException(\InvalidArgumentException::class);
		$campaign->validate();
	}

	public function testAcceptsActivityOnlyWhenActiveAndInsideItsWindow(): void {
		$campaign = $this->valid();
		$campaign->setStartsAt(new \DateTime('2026-01-10'));
		$campaign->setEndsAt(new \DateTime('2026-01-20'));

		$campaign->setStatusEnum(CampaignStatus::DRAFT);
		$this->assertFalse($campaign->acceptsActivityAt(new \DateTime('2026-01-15')));

		$campaign->setStatusEnum(CampaignStatus::ACTIVE);
		$this->assertFalse($campaign->acceptsActivityAt(new \DateTime('2026-01-09')));
		$this->assertTrue($campaign->acceptsActivityAt(new \DateTime('2026-01-15')));
		$this->assertFalse($campaign->acceptsActivityAt(new \DateTime('2026-01-20')));

		$campaign->setStatusEnum(CampaignStatus::RETIRED);
		$this->assertFalse($campaign->acceptsActivityAt(new \DateTime('2026-01-15')));
	}
	public function testPurposeIsDerivedFromTheCodeAndNeverStored(): void {
		$campaign = $this->valid();
		$this->assertSame(CampaignPurpose::CUSTOM, $campaign->getPurpose());
		$this->assertNull($campaign->getCanonical());

		$campaign->setCode('FEATURED_OFFERS_CAMPAIGN');
		$this->assertSame(CampaignPurpose::MERCHANDISING, $campaign->getPurpose());
		$campaign->setCode('INVITE_USER_CAMPAIGN');
		$this->assertSame(CampaignPurpose::REFERRAL, $campaign->getPurpose());
		$this->assertNotContains('purpose', array_keys($campaign->getFieldTypes()));
	}

	public function testTheUniquenessKeyMapsToTheMigrationColumn(): void {
		$this->assertSame('code_unique_key', $this->valid()->propertyToColumn('codeUniqueKey'));
		$this->assertSame('codeUniqueKey', $this->valid()->columnToProperty('code_unique_key'));
		$this->assertNull($this->valid()->getCodeUniqueKey(), 'unset until the service assigns it');
	}

	/**
	 * @dataProvider keyRules
	 */
	public function testTheUniquenessKeyFollowsTheLifecycle(string $code, CampaignStatus $status, ?string $expected): void {
		$campaign = $this->valid();
		$campaign->setCode($code);
		$campaign->setStatusEnum($status);

		$campaign->syncCodeUniqueKey();

		$this->assertSame($expected, $campaign->getCodeUniqueKey());
	}

	public static function keyRules(): array {
		return [
			'custom draft keeps it' => ['LAUNCH', CampaignStatus::DRAFT, 'LAUNCH'],
			'custom active keeps it' => ['LAUNCH', CampaignStatus::ACTIVE, 'LAUNCH'],
			'custom retired keeps it' => ['LAUNCH', CampaignStatus::RETIRED, 'LAUNCH'],
			'canonical draft keeps it' => ['FEATURED_OFFERS_CAMPAIGN', CampaignStatus::DRAFT, 'FEATURED_OFFERS_CAMPAIGN'],
			'canonical active keeps it' => ['INVITE_USER_CAMPAIGN', CampaignStatus::ACTIVE, 'INVITE_USER_CAMPAIGN'],
			'canonical retired releases it' => ['FEATURED_OFFERS_CAMPAIGN', CampaignStatus::RETIRED, null],
			'a lookalike is custom and keeps it' => ['featured_offers_campaign', CampaignStatus::RETIRED, 'featured_offers_campaign'],
		];
	}
}
