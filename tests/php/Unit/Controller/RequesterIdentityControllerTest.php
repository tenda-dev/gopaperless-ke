<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Tests\Unit\Controller;

use OCA\Libresign\AppInfo\Application;
use OCA\Libresign\Controller\RequesterIdentityController;
use OCA\Libresign\Db\RequesterEmailIdentity;
use OCA\Libresign\Service\RequesterIdentityService;
use OCA\Libresign\Service\SecurySignService;
use OCP\IConfig;
use OCP\IRequest;
use OCP\ISession;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/** In-memory ISession so the one-shot semantics of the pending switch are real. */
final class ArraySession implements ISession {
	/** @var array<string, mixed> */
	private array $data = [];

	public function set(string $key, $value) {
		$this->data[$key] = $value;
	}

	public function get(string $key) {
		return $this->data[$key] ?? null;
	}

	public function exists(string $key): bool {
		return array_key_exists($key, $this->data);
	}

	public function remove(string $key) {
		unset($this->data[$key]);
	}

	public function clear() {
		$this->data = [];
	}

	public function reopen(): bool {
		return true;
	}

	public function close() {
	}

	public function regenerateId(bool $deleteOldSession = true, bool $updateToken = false) {
	}

	public function getId(): string {
		return 'test-session';
	}
}

final class RequesterIdentityControllerTest extends TestCase {
	private const UID = 'neo';
	private const EMAIL = 'work@example.com';
	private const PENDING_SWITCH = 'libresign.profile_switch';

	private IUserSession&MockObject $userSession;
	private RequesterIdentityService&MockObject $identities;
	private SecurySignService&MockObject $securySign;
	private ArraySession $session;
	private IConfig&MockObject $config;
	private IURLGenerator&MockObject $urls;

	protected function setUp(): void {
		$this->userSession = $this->createMock(IUserSession::class);
		$this->identities = $this->createMock(RequesterIdentityService::class);
		$this->securySign = $this->createMock(SecurySignService::class);
		$this->session = new ArraySession();
		$this->config = $this->createMock(IConfig::class);
		$this->urls = $this->createMock(IURLGenerator::class);
	}

	private function controller(): RequesterIdentityController {
		return new RequesterIdentityController(
			$this->createMock(IRequest::class),
			$this->userSession,
			$this->identities,
			$this->securySign,
			$this->session,
			$this->config,
			$this->urls,
			$this->createMock(LoggerInterface::class),
		);
	}

	private function signIn(): IUser {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn(self::UID);
		$this->userSession->method('getUser')->willReturn($user);
		return $user;
	}

	private function identity(string $email, string $type = 'ASSOCIATED'): RequesterEmailIdentity {
		$identity = new RequesterEmailIdentity();
		$identity->setId(7);
		$identity->setUserId(self::UID);
		$identity->setEmail($email);
		$identity->setNormalizedEmail(strtolower($email));
		$identity->setIdentityType($type);
		$identity->setSource('Securysign');
		return $identity;
	}

	private function pendingSwitch(int $at): void {
		$this->session->set(self::PENDING_SWITCH, ['id' => 'chk-1', 'sub' => 'sub-1', 'email' => self::EMAIL, 'at' => $at]);
	}

	// --- index ---------------------------------------------------------------

	public function testIndexWithoutASessionUserReturnsAnEmptyList(): void {
		$this->userSession->method('getUser')->willReturn(null);
		$this->identities->expects($this->never())->method('synchronizeForUser');
		$this->identities->expects($this->never())->method('getForUser');

		$response = $this->controller()->index();

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(['identities' => [], 'active' => null], $response->getData());
	}

	public function testIndexSyncsOncePerSessionAndListsActiveIdentities(): void {
		$this->signIn();
		$this->session->set('libresign.identities_synced', true);
		$this->identities->expects($this->never())->method('synchronizeForUser');
		$this->identities->method('getForUser')->with(self::UID)
			->willReturn([$this->identity(self::EMAIL)]);
		$this->config->method('getUserValue')->with(self::UID, Application::APP_ID, RequesterIdentityController::ACTIVE_PROFILE)
			->willReturn(self::EMAIL);
		$this->identities->method('ownsActiveIdentity')->with(self::UID, self::EMAIL)->willReturn(true);

		$response = $this->controller()->index();

		$this->assertSame(200, $response->getStatus());
		$data = $response->getData();
		$this->assertSame(self::EMAIL, $data['active']);
		$this->assertCount(1, $data['identities']);
		$this->assertSame(self::EMAIL, $data['identities'][0]['email']);
		$this->assertSame('ASSOCIATED', $data['identities'][0]['type']);
	}

	public function testIndexSurvivesAFailedSyncAndStillLists(): void {
		$this->signIn();
		$this->identities->method('synchronizeForUser')->willThrowException(new \RuntimeException('Securysign down'));
		$this->identities->method('getForUser')->willReturn([]);
		$this->config->method('getUserValue')->willReturn('');

		$response = $this->controller()->index();

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(['identities' => [], 'active' => null], $response->getData());
	}

	// --- startSwitch ---------------------------------------------------------

	public function testSwitchWithoutASessionUserIsNotFound(): void {
		$this->userSession->method('getUser')->willReturn(null);
		$this->securySign->expects($this->never())->method('startIdentityCheck');

		$response = $this->controller()->startSwitch(self::EMAIL);

		$this->assertSame(404, $response->getStatus());
		$this->assertSame('not_yours', $response->getData()['error']);
	}

	public function testSwitchToAnIdentityTheUserDoesNotOwnIsNotFound(): void {
		$this->signIn();
		$this->identities->method('ownsActiveIdentity')->with(self::UID, 'victim@example.com')->willReturn(false);
		$this->securySign->expects($this->never())->method('startIdentityCheck');

		$response = $this->controller()->startSwitch('victim@example.com');

		$this->assertSame(404, $response->getStatus());
		$this->assertSame('not_yours', $response->getData()['error']);
		$this->assertFalse($this->session->exists(self::PENDING_SWITCH));
	}

	public function testSwitchStoresAPendingCheckAndReturnsTheFrameUrl(): void {
		$this->signIn();
		$this->identities->method('ownsActiveIdentity')->with(self::UID, self::EMAIL)->willReturn(true);
		$this->urls->method('linkToRouteAbsolute')->with('user_oidc.login.code')->willReturn('https://nc.test/apps/user_oidc/code');
		$this->securySign->expects($this->once())->method('startIdentityCheck')
			->with('https://nc.test/apps/user_oidc/code', $this->matchesRegularExpression('/^[0-9a-f]{16}$/'))
			->willReturn(['id' => 'chk-1', 'frameUrl' => 'https://sign.test/frame#/sidv', 'sub' => 'sub-1']);

		$response = $this->controller()->startSwitch(self::EMAIL);

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(['frameUrl' => 'https://sign.test/frame#/sidv'], $response->getData());
		$pending = $this->session->get(self::PENDING_SWITCH);
		$this->assertSame('chk-1', $pending['id']);
		$this->assertSame('sub-1', $pending['sub']);
		$this->assertSame(self::EMAIL, $pending['email']);
		$this->assertEqualsWithDelta(time(), $pending['at'], 5);
	}

	public function testSwitchWhileSecurySignIsDownIsUnavailable(): void {
		$this->signIn();
		$this->identities->method('ownsActiveIdentity')->willReturn(true);
		$this->securySign->method('startIdentityCheck')->willThrowException(new \RuntimeException('down', 503));

		$response = $this->controller()->startSwitch(self::EMAIL);

		$this->assertSame(503, $response->getStatus());
		$this->assertSame('unavailable', $response->getData()['error']);
		$this->assertFalse($this->session->exists(self::PENDING_SWITCH));
	}

	// --- confirmSwitch -------------------------------------------------------

	public function testConfirmWithoutAPendingSwitchIsGone(): void {
		$this->signIn();
		$this->securySign->expects($this->never())->method('identityCheckPassed');

		$response = $this->controller()->confirmSwitch();

		$this->assertSame(410, $response->getStatus());
		$this->assertSame('expired', $response->getData()['error']);
	}

	public function testConfirmWithoutASessionUserIsGoneAndConsumesThePendingSwitch(): void {
		$this->userSession->method('getUser')->willReturn(null);
		$this->pendingSwitch(time());
		$this->securySign->expects($this->never())->method('identityCheckPassed');

		$this->assertSame(410, $this->controller()->confirmSwitch()->getStatus());
		$this->assertFalse($this->session->exists(self::PENDING_SWITCH));
	}

	public function testConfirmOutsideTheWindowIsGoneAndAsksSecurySignNothing(): void {
		$this->signIn();
		$this->pendingSwitch(time() - 601);
		$this->securySign->expects($this->never())->method('identityCheckPassed');
		$this->config->expects($this->never())->method('setUserValue');

		$response = $this->controller()->confirmSwitch();

		$this->assertSame(410, $response->getStatus());
		$this->assertSame('expired', $response->getData()['error']);
	}

	public function testConfirmInsideTheWindowSwitchesTheActiveProfile(): void {
		$this->signIn();
		$this->pendingSwitch(time());
		$this->securySign->expects($this->once())->method('identityCheckPassed')->with('chk-1', 'sub-1')->willReturn(true);
		$this->identities->expects($this->once())->method('ownsActiveIdentity')->with(self::UID, self::EMAIL)->willReturn(true);
		$writes = [];
		$this->config->expects($this->exactly(2))->method('setUserValue')
			->with(self::UID, Application::APP_ID, $this->anything(), $this->anything())
			->willReturnCallback(static function (string $uid, string $app, string $key, string $value) use (&$writes): void {
				$writes[$key] = $value;
			});

		$response = $this->controller()->confirmSwitch();

		$this->assertSame(self::EMAIL, $writes[RequesterIdentityController::ACTIVE_PROFILE] ?? null);
		// The verification timestamp is what the work-mode re-verification window checks.
		$this->assertArrayHasKey(\OCA\Libresign\Service\RequesterIdentityService::ACTIVE_PROFILE_VERIFIED_AT, $writes);

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(['active' => self::EMAIL], $response->getData());
	}

	public function testAPendingSwitchIsOneShotTheSecondConfirmIsGone(): void {
		$this->signIn();
		$this->pendingSwitch(time());
		$this->securySign->expects($this->once())->method('identityCheckPassed')->willReturn(true);
		$this->identities->method('ownsActiveIdentity')->willReturn(true);
		$this->config->expects($this->exactly(2))->method('setUserValue');

		$controller = $this->controller();
		$this->assertSame(200, $controller->confirmSwitch()->getStatus());

		$response = $controller->confirmSwitch();
		$this->assertSame(410, $response->getStatus());
		$this->assertSame('expired', $response->getData()['error']);
	}

	public function testConfirmOfAnIdentityTheUserDoesNotOwnIsForbidden(): void {
		$this->signIn();
		$this->pendingSwitch(time());
		$this->securySign->method('identityCheckPassed')->willReturn(true);
		$this->identities->method('ownsActiveIdentity')->with(self::UID, self::EMAIL)->willReturn(false);
		$this->config->expects($this->never())->method('setUserValue');

		$response = $this->controller()->confirmSwitch();

		$this->assertSame(403, $response->getStatus());
		$this->assertSame('not_confirmed', $response->getData()['error']);
	}

	public function testConfirmOfACheckSecurySignDidNotPassIsForbidden(): void {
		$this->signIn();
		$this->pendingSwitch(time());
		$this->securySign->method('identityCheckPassed')->willReturn(false);
		$this->config->expects($this->never())->method('setUserValue');

		$this->assertSame(403, $this->controller()->confirmSwitch()->getStatus());
	}

	public function testConfirmWhileSecurySignIsDownIsUnavailable(): void {
		$this->signIn();
		$this->pendingSwitch(time());
		$this->securySign->method('identityCheckPassed')->willThrowException(new \RuntimeException('down', 503));
		$this->config->expects($this->never())->method('setUserValue');

		$response = $this->controller()->confirmSwitch();

		$this->assertSame(503, $response->getStatus());
		$this->assertSame('unavailable', $response->getData()['error']);
	}
}
