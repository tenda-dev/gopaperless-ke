<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Tests\Unit\Service\Campaign;

use OCA\Libresign\Exception\Campaign\InvalidCampaignException;
use OCA\Libresign\Service\Campaign\ReferralConfigInput;

final class ReferralConfigInputTest extends \OCA\Libresign\Tests\Unit\TestCase {
	private function input(
		string $action = 'FIRST_SIGNATURE',
		string $product = 'SIGN_DOCUMENT',
		int $uses = 3,
		int $ttl = 2592000,
		int $window = 2592000,
		?int $perInvitation = null,
		?int $perCampaign = null,
	): ReferralConfigInput {
		return new ReferralConfigInput($action, $product, $uses, $ttl, $window, $perInvitation, $perCampaign);
	}

	/**
	 * @dataProvider observedActions
	 */
	public function testObservedNonClickActionsAreValidWithoutCaps(string $action): void {
		$this->input($action)->validate();
		$this->addToAssertionCount(1);
	}

	public static function observedActions(): array {
		return [['REGISTRATION_COMPLETED'], ['FIRST_LOGIN'], ['FIRST_SIGNATURE']];
	}

	public function testClickCampaignIsValidWithBothCaps(): void {
		$this->input('LINK_CLICKED', perInvitation: 2, perCampaign: 100)->validate();
		$this->addToAssertionCount(1);
	}

	/**
	 * @dataProvider clickWithMissingCap
	 */
	public function testClickCampaignRequiresBothCaps(?int $perInvitation, ?int $perCampaign): void {
		$this->expectException(InvalidCampaignException::class);
		$this->expectExceptionMessage('caps');
		$this->input('LINK_CLICKED', perInvitation: $perInvitation, perCampaign: $perCampaign)->validate();
	}

	public static function clickWithMissingCap(): array {
		return ['neither' => [null, null], 'no per-campaign' => [2, null], 'no per-invitation' => [null, 100]];
	}

	public function testUnknownActionAndProductAreRejected(): void {
		$this->expectException(InvalidCampaignException::class);
		$this->input('FIRST_COFFEE')->validate();
	}

	public function testUnknownProductIsRejected(): void {
		$this->expectException(InvalidCampaignException::class);
		$this->input(product: 'SIGN_CREDIT')->validate();
	}

	public function testAnActionWhoseEventIsNotObservedYetIsRejected(): void {
		$this->expectException(InvalidCampaignException::class);
		$this->expectExceptionMessage('not available');
		$this->input('FIRST_PAID_PURCHASE')->validate();
	}

	/**
	 * @dataProvider outOfBoundsLifetimes
	 */
	public function testLifetimesAreBoundedToOneThroughNinetyDays(int $ttl, int $window): void {
		$this->expectException(InvalidCampaignException::class);
		$this->input(ttl: $ttl, window: $window)->validate();
	}

	public static function outOfBoundsLifetimes(): array {
		return [
			'ttl under a day' => [86399, 2592000],
			'ttl over ninety days' => [7776001, 2592000],
			'window under a day' => [2592000, 0],
			'window over ninety days' => [2592000, 7776001],
		];
	}

	public function testBoundaryLifetimesAreAccepted(): void {
		$this->input(ttl: 86400, window: 7776000)->validate();
		$this->addToAssertionCount(1);
	}

	/**
	 * @dataProvider invalidNumbers
	 */
	public function testRewardUsesAndCapsMustBePositive(int $uses, ?int $perInvitation, ?int $perCampaign): void {
		$this->expectException(InvalidCampaignException::class);
		$this->input(uses: $uses, perInvitation: $perInvitation, perCampaign: $perCampaign)->validate();
	}

	public static function invalidNumbers(): array {
		return ['zero uses' => [0, null, null], 'negative uses' => [-1, null, null], 'zero cap' => [3, 0, null], 'negative cap' => [3, null, -5]];
	}
	public function testAnInvitationSentCampaignIsAccepted(): void {
		$this->input('INVITATION_SENT')->validate();
		$this->addToAssertionCount(1);
	}

	public function testAnInvitationSentCampaignKeepsTheOtherRules(): void {
		$this->expectException(InvalidCampaignException::class);
		$this->input('INVITATION_SENT', uses: 0)->validate();
	}

	public function testAnInvitationSentCampaignNeedsNoCaps(): void {
		$this->input('INVITATION_SENT', perInvitation: null, perCampaign: null)->validate();
		$this->addToAssertionCount(1);
	}

	public function testTheUnobservedActionsAreExactlyTheOnesWithoutAnEmitter(): void {
		$this->assertEqualsCanonicalizing(
			['FIRST_PAID_PURCHASE'],
			array_map(static fn ($action) => $action->value, ReferralConfigInput::UNOBSERVED_ACTIONS),
		);
	}
}
