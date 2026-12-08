<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Tests\Unit\Migration;

use OCA\Libresign\Db\ReferralAttribution;
use OCA\Libresign\Db\ReferralInvitation;

/**
 * The saved migration, the entities and the mapper queries must describe the
 * same tables. Reads the sources only: it never runs the migration or touches a
 * database.
 */
final class ReferralInvitationRecipientSchemaTest extends \OCA\Libresign\Tests\Unit\TestCase {
	private const MIGRATION = 'lib/Migration/Version36000Date20261208130342.php';
	private const INVITATIONS_MIGRATION = 'lib/Migration/Version36000Date20261206082337.php';
	private const MAPPER = 'lib/Db/ReferralInvitationMapper.php';

	private function source(string $relative): string {
		$source = file_get_contents(dirname(__DIR__, 4) . '/' . $relative);
		$this->assertNotFalse($source);

		return $source;
	}

	/** @return list<string> */
	private function columnsIn(string $source): array {
		preg_match_all("/addColumn\(\s*'([a-z_]+)'/", $source, $matches);

		return $matches[1];
	}

	/** The part of the migration that extends the invitations table. */
	private function invitationsPart(): string {
		$source = $this->source(self::MIGRATION);
		$end = strpos($source, '$attributionTableName');
		$this->assertNotFalse($end);

		return substr($source, 0, $end);
	}

	private function attributionsPart(): string {
		$source = $this->source(self::MIGRATION);
		$start = strpos($source, '$attributionTableName');
		$this->assertNotFalse($start);

		return substr($source, $start);
	}

	public function testTheInvitationEntityMapsTheOriginalColumnsPlusExactlyTheThreeNewOnes(): void {
		$entity = new ReferralInvitation();
		$columns = array_map(fn (string $p): string => $entity->propertyToColumn($p), array_keys($entity->getFieldTypes()));
		$expected = array_merge($this->columnsIn($this->source(self::INVITATIONS_MIGRATION)), $this->columnsIn($this->invitationsPart()));
		sort($columns);
		sort($expected);

		$this->assertSame($expected, $columns);
		$this->assertSame(['recipient_email', 'mail_send_claimed_at', 'token_ciphertext'], $this->columnsIn($this->invitationsPart()));
	}

	public function testTheAttributionEntityMapsExactlyTheColumnsTheMigrationCreates(): void {
		$entity = new ReferralAttribution();
		$columns = array_map(fn (string $p): string => $entity->propertyToColumn($p), array_keys($entity->getFieldTypes()));
		$migration = $this->columnsIn($this->attributionsPart());
		sort($columns);
		sort($migration);

		$this->assertSame($migration, $columns);
		$this->assertSame(['id', 'campaign_id', 'invitation_id', 'invited_user_id', 'interaction_id', 'created_at'], $this->columnsIn($this->attributionsPart()));
	}

	public function testTheNewInvitationColumnsAreNullableWithTheAgreedLengths(): void {
		$part = $this->invitationsPart();

		$this->assertMatchesRegularExpression("/'recipient_email', Types::STRING, \[\s*'notnull' => false,\s*'length' => 255,/", $part);
		$this->assertMatchesRegularExpression("/'mail_send_claimed_at', Types::DATETIME, \[\s*'notnull' => false,\s*\]/", $part);
		$this->assertMatchesRegularExpression("/'token_ciphertext', Types::STRING, \[\s*'notnull' => false,\s*'length' => 512,/", $part);
	}

	public function testTheUniqueIndexesAreTheAgreedOnesAndNothingElseIsIndexed(): void {
		$source = $this->source(self::MIGRATION);

		$this->assertMatchesRegularExpression("/addUniqueIndex\(\s*\['recipient_email', 'campaign_id'\],\s*'gp_referral_invitation_recipient_unique'/", $source);
		$this->assertMatchesRegularExpression("/addUniqueIndex\(\s*\['campaign_id', 'invited_user_id'\],\s*'gp_referral_attribution_user_unique'/", $source);
		$this->assertSame(2, substr_count($source, 'addUniqueIndex('));
		$this->assertSame(0, substr_count($source, '->addIndex('), 'no additional indexes');
		$this->assertStringContainsString("setPrimaryKey(['id'])", $source);
	}

	public function testTheMigrationIsGuardedSoARerunIsANoOp(): void {
		$source = $this->source(self::MIGRATION);

		foreach (['recipient_email', 'mail_send_claimed_at', 'token_ciphertext'] as $column) {
			$this->assertStringContainsString("hasColumn('$column')", $source);
		}
		$this->assertStringContainsString("hasIndex('gp_referral_invitation_recipient_unique')", $source);
		$this->assertStringContainsString("hasIndex('gp_referral_attribution_user_unique')", $source);
		$this->assertStringContainsString('hasTable($attributionTableName)', $source);
	}

	public function testTheMigrationHasNoForeignKeysBackfillOrDestructiveOperations(): void {
		$source = $this->source(self::MIGRATION);

		foreach (['addForeignKeyConstraint', 'dropColumn', 'dropTable', 'dropIndex', 'renameColumn', 'executeStatement', 'getQueryBuilder', 'postSchemaChange'] as $forbidden) {
			$this->assertStringNotContainsString($forbidden, $source, $forbidden);
		}
	}

	public function testTheAttributionTableUsesTheSameKeyTypesAsTheTablesItReferences(): void {
		$attributions = $this->attributionsPart();
		$interactions = $this->source('lib/Migration/Version36000Date20261206082523.php');

		$this->assertMatchesRegularExpression("/'invited_user_id', Types::STRING, \[\s*'notnull' => true,\s*'length' => 64,/", $attributions);
		$this->assertMatchesRegularExpression("/'interaction_id', Types::STRING, \[\s*'notnull' => false,\s*'length' => 36,/", $attributions);
		$this->assertMatchesRegularExpression("/'interaction_id', 'string', \[\s*'length' => 36,/", $interactions);
		$this->assertMatchesRegularExpression("/'campaign_id', Types::INTEGER/", $attributions);
		$this->assertMatchesRegularExpression("/'invitation_id', Types::INTEGER/", $attributions);
	}

	public function testEveryColumnTheNewMapperQueriesExists(): void {
		$mapper = $this->source(self::MAPPER);
		$start = strpos($mapper, 'function findByRecipientAndCampaign');
		$end = strpos($mapper, 'private function fetchIds');
		$this->assertNotFalse($start);
		$this->assertNotFalse($end);
		$slice = substr($mapper, $start, $end - $start);

		preg_match_all("/(?:->set|isNull|isNotNull)\('(?:i\.)?([a-z_]+)'/", $slice, $named);
		preg_match_all("/'i\.([a-z_]+)'/", $slice, $aliased);
		$queried = array_unique(array_merge($named[1], $aliased[1]));
		$columns = array_merge($this->columnsIn($this->source(self::INVITATIONS_MIGRATION)), $this->columnsIn($this->invitationsPart()), ['*']);

		$this->assertNotEmpty($queried);
		$this->assertSame([], array_values(array_diff($queried, $columns)));
	}

	public function testTheSendClaimUsesTheLeaseBeforeHandoffAndTheCooldownAfter(): void {
		$mapper = $this->source(self::MAPPER);
		$start = strpos($mapper, 'public function claimSend');
		$body = substr($mapper, $start, strpos($mapper, 'public function restoreSendClaim') - $start);

		$this->assertMatchesRegularExpression("/isNull\('mail_handoff_at'\).*?'-' \. \\\$leaseSeconds/s", $body);
		$this->assertMatchesRegularExpression("/isNotNull\('mail_handoff_at'\).*?'-' \. \\\$cooldownSeconds/s", $body);
		$this->assertStringContainsString("eq('status'", $body, 'only an active invitation can be claimed');
		$this->assertStringContainsString("gt('token_expires_at'", $body, 'only an unexpired one');
		$this->assertStringContainsString('executeStatement() === 1', $body, 'one conditional UPDATE decides the winner');
	}

	public function testRestoringTheClaimIsACompareAndSetOnTheClaimedValue(): void {
		$mapper = $this->source(self::MAPPER);
		$start = strpos($mapper, 'public function restoreSendClaim');
		$body = substr($mapper, $start, strpos($mapper, 'public function revokeForInviter') - $start);

		$this->assertStringContainsString("eq('mail_send_claimed_at'", $body);
	}

	public function testRevokingIsTerminalClearsTheCiphertextAndReleasesTheRecipientOnlyBeforeAnyHandoff(): void {
		$mapper = $this->source(self::MAPPER);
		$start = strpos($mapper, 'public function revokeForInviter');
		$body = substr($mapper, $start, strpos($mapper, 'public function renew(') - $start);

		$this->assertStringContainsString("set('token_ciphertext'", $body);
		$this->assertStringContainsString("neq('status'", $body, 'an already revoked row is not touched again');
		$release = substr($body, strpos($body, '$release = '));
		$this->assertStringContainsString("set('recipient_email'", $release);
		$this->assertStringContainsString("isNull('mail_handoff_at')", $release, 'a handed-off recipient is retained');
	}

	public function testRenewalNeverTouchesTheHandoffOrAReactivatedRevokedRow(): void {
		$mapper = $this->source(self::MAPPER);
		$start = strpos($mapper, 'public function renew(');
		$body = substr($mapper, $start, strpos($mapper, 'public function clearExpiredCiphertexts') - $start);

		$this->assertStringNotContainsString("set('mail_handoff_at'", $body);
		$this->assertStringNotContainsString("set('status'", $body);
		$this->assertMatchesRegularExpression("/eq\('status', .*?InvitationStatus::ACTIVE/s", $body);
		$this->assertStringContainsString("eq('token_expires_at'", $body, 'compare-and-set on the observed expiry');
	}
}
