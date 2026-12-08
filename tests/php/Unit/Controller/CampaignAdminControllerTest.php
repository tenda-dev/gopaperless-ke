<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Tests\Unit\Controller;

use OCA\Libresign\Controller\CampaignAdminController;
use OCA\Libresign\Db\Campaign;
use OCA\Libresign\Db\CampaignMapper;
use OCA\Libresign\Enum\Campaign\CampaignStatus;
use OCA\Libresign\Exception\Campaign\CampaignExistsException;
use OCA\Libresign\Exception\Campaign\CampaignRuleException;
use OCA\Libresign\Exception\LibresignException;
use OCA\Libresign\Service\Campaign\CampaignAccessService;
use OCA\Libresign\Service\Campaign\CampaignOfferService;
use OCA\Libresign\Service\Campaign\CampaignReferralConfigService;
use OCA\Libresign\Service\Campaign\CampaignService;
use OCA\Libresign\Service\Campaign\CampaignTypeCatalogue;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\LoggerInterface;

/**
 * How the management API reports Campaign rules: stable codes and statuses the
 * interface can act on, behind the access gate.
 */
final class CampaignAdminControllerTest extends \OCA\Libresign\Tests\Unit\TestCase {
	private CampaignAccessService&MockObject $access;
	private CampaignService&MockObject $campaigns;
	private CampaignTypeCatalogue&MockObject $catalogue;
	private CampaignMapper&MockObject $mapper;
	private CampaignAdminController $controller;

	public function setUp(): void {
		parent::setUp();
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('admin');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$this->access = $this->createMock(CampaignAccessService::class);
		$this->campaigns = $this->createMock(CampaignService::class);
		$this->catalogue = $this->createMock(CampaignTypeCatalogue::class);
		$this->mapper = $this->createMock(CampaignMapper::class);
		$this->campaigns->method('activationBlockers')->willReturn([]);

		$this->controller = new CampaignAdminController(
			$this->createMock(IRequest::class),
			$session,
			$this->access,
			$this->createMock(LoggerInterface::class),
			$this->campaigns,
			$this->mapper,
			$this->createMock(CampaignOfferService::class),
			$this->createMock(CampaignReferralConfigService::class),
			$this->catalogue,
		);
	}

	private function campaign(string $code = 'FEATURED_OFFERS_CAMPAIGN', CampaignStatus $status = CampaignStatus::DRAFT, int $id = 8): Campaign {
		$campaign = new Campaign();
		$campaign->setId($id);
		$campaign->setUuid('22222222-2222-4222-8222-222222222222');
		$campaign->setCode($code);
		$campaign->setName('Name');
		$campaign->setCreatedBy('admin');
		$campaign->setStatusEnum($status);

		return $campaign;
	}

	public function testAnUnauthorizedCallerSeesOnlyForbiddenAndNothingRuns(): void {
		$this->access->method('assertManage')->willThrowException(new LibresignException('no'));
		$this->catalogue->expects($this->never())->method('types');
		$this->campaigns->expects($this->never())->method('rename');

		$this->assertSame(403, $this->controller->types()->getStatus());
		$this->assertSame(403, $this->controller->rename(8, 'x')->getStatus());
		$this->assertSame(403, $this->controller->create('FEATURED_OFFERS_CAMPAIGN', 'x')->getStatus());
	}

	public function testTheTypesEndpointReturnsTheBackendCatalogue(): void {
		$types = [['code' => 'FEATURED_OFFERS_CAMPAIGN', 'state' => 'none', 'available' => true]];
		$this->catalogue->method('types')->willReturn($types);

		$response = $this->controller->types();

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(['success' => true, 'types' => $types], $response->getData());
	}

	public function testCampaignsCarryPurposeCanonicalityAndActivationMetadata(): void {
		$this->campaigns = $this->createMock(CampaignService::class);
		$this->campaigns->method('activationBlockers')->willReturn([['code' => 'REFERRAL_CONFIG_REQUIRED', 'message' => 'm']]);
		$this->campaigns->method('createDraft')->willReturn($this->campaign('INVITE_USER_CAMPAIGN'));
		$controller = $this->rebuildWith($this->campaigns);

		$data = $controller->create('INVITE_USER_CAMPAIGN', 'Invite')->getData()['campaign'];

		$this->assertSame('REFERRAL', $data['purpose']);
		$this->assertTrue($data['canonical']);
		$this->assertSame('INVITE_USER_CAMPAIGN', $data['code']);
		$this->assertFalse($data['activation']['ready']);
		$this->assertSame('REFERRAL_CONFIG_REQUIRED', $data['activation']['blockers'][0]['code']);
		$this->assertArrayNotHasKey('codeUniqueKey', $data, 'the uniqueness key is storage detail');
	}

	private function rebuildWith(CampaignService $campaigns): CampaignAdminController {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('admin');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		return new CampaignAdminController(
			$this->createMock(IRequest::class),
			$session,
			$this->access,
			$this->createMock(LoggerInterface::class),
			$campaigns,
			$this->mapper,
			$this->createMock(CampaignOfferService::class),
			$this->createMock(CampaignReferralConfigService::class),
			$this->catalogue,
		);
	}

	public function testACustomCampaignIsReportedAsCustomAndNotCanonical(): void {
		$this->campaigns = $this->createMock(CampaignService::class);
		$this->campaigns->method('activationBlockers')->willReturn([]);
		$this->campaigns->method('createDraft')->willReturn($this->campaign('LAUNCH'));

		$data = $this->rebuildWith($this->campaigns)->create('LAUNCH', 'Launch')->getData()['campaign'];

		$this->assertSame('CUSTOM', $data['purpose']);
		$this->assertFalse($data['canonical']);
		$this->assertTrue($data['activation']['ready']);
	}

	public function testADuplicateCanonicalCreateIsAConflictNamingTheLiveCampaign(): void {
		$existing = $this->campaign('FEATURED_OFFERS_CAMPAIGN', CampaignStatus::ACTIVE, 3);
		$this->campaigns->method('createDraft')->willThrowException(new CampaignExistsException($existing));

		$response = $this->controller->create('FEATURED_OFFERS_CAMPAIGN', 'Featured');

		$this->assertSame(409, $response->getStatus());
		$this->assertSame('CAMPAIGN_EXISTS', $response->getData()['code']);
		$this->assertSame(['id' => 3, 'uuid' => '22222222-2222-4222-8222-222222222222', 'status' => 'active'], $response->getData()['existing']);
	}

	public function testALookalikeCodeIsUnprocessable(): void {
		$this->campaigns->method('createDraft')->willThrowException(CampaignRuleException::useCanonicalType('featured_offers_campaign'));

		$response = $this->controller->create('featured_offers_campaign', 'Featured');

		$this->assertSame(422, $response->getStatus());
		$this->assertSame('USE_CANONICAL_TYPE', $response->getData()['code']);
	}

	public function testAnUnavailableTypeIsReportedBeforeAnythingIsCreated(): void {
		$this->catalogue->method('assertFunctionalityAvailable')->willThrowException(CampaignRuleException::typeUnavailable('off'));
		$this->campaigns->expects($this->never())->method('createDraft');

		$response = $this->controller->create('INVITE_USER_CAMPAIGN', 'Invite');

		$this->assertSame(422, $response->getStatus());
		$this->assertSame('TYPE_UNAVAILABLE', $response->getData()['code']);
	}

	public function testBlockedActivationExplainsWhy(): void {
		$blockers = [['code' => 'REFERRAL_CONFIG_REQUIRED', 'message' => 'A referral campaign needs a valid referral configuration before it can go live']];
		$this->campaigns->method('activate')->willThrowException(CampaignRuleException::activationBlocked($blockers));

		$response = $this->controller->activate(8);

		$this->assertSame(422, $response->getStatus());
		$this->assertSame('ACTIVATION_BLOCKED', $response->getData()['code']);
		$this->assertSame($blockers, $response->getData()['blockers']);
	}

	public function testEditingAnActiveCampaignThroughUpdateIsAConflictAndRenameIsTheWayIn(): void {
		$this->campaigns->method('update')->willThrowException(CampaignRuleException::notDraft('An active campaign can only be renamed; its dates cannot be changed'));
		$this->campaigns->method('rename')->willReturn($this->campaign('FEATURED_OFFERS_CAMPAIGN', CampaignStatus::ACTIVE));

		$update = $this->controller->update(8, 'Name', null, '2030-01-01');
		$this->assertSame(409, $update->getStatus());
		$this->assertSame('CAMPAIGN_NOT_DRAFT', $update->getData()['code']);

		$rename = $this->controller->rename(8, 'New name');
		$this->assertSame(200, $rename->getStatus());
		$this->assertSame('active', $rename->getData()['campaign']['status']);
	}

	public function testARetiredCampaignCannotBeRenamed(): void {
		$this->campaigns->method('rename')->willThrowException(CampaignRuleException::retired('A retired campaign cannot be renamed'));

		$response = $this->controller->rename(8, 'x');

		$this->assertSame(409, $response->getStatus());
		$this->assertSame('CAMPAIGN_RETIRED', $response->getData()['code']);
	}
}
