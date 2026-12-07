<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Tests\Unit\Controller;

use OCA\Libresign\Exception\Offer\InvalidOfferTermsException;
use OCA\Libresign\Controller\CreditPurchaseOfferController;
use OCA\Libresign\Exception\Quote\OfferNotFoundException;
use OCA\Libresign\Exception\Quote\OfferUnavailableException;
use OCA\Libresign\Service\Pricing\CreditPurchaseOfferSettings;
use OCA\Libresign\Tests\Unit\TestCase;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\PasswordConfirmationRequired;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\LoggerInterface;

final class CreditPurchaseOfferControllerTest extends TestCase {
	private CreditPurchaseOfferSettings&MockObject $settings;
	private LoggerInterface&MockObject $logger;
	private CreditPurchaseOfferController $controller;

	public function setUp(): void {
		parent::setUp();
		$this->settings = $this->createMock(CreditPurchaseOfferSettings::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('admin');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		$this->controller = new CreditPurchaseOfferController(
			$this->createMock(IRequest::class),
			$this->settings,
			$l10n,
			$session,
			$this->logger,
		);
	}

	public function testItIsAdminOnlyAndNeedsAServerCheckedPasswordConfirmation(): void {
		$method = new \ReflectionMethod(CreditPurchaseOfferController::class, 'select');

		$this->assertCount(0, $method->getAttributes(NoAdminRequired::class));
		$this->assertCount(1, $method->getAttributes(PasswordConfirmationRequired::class));
	}

	public function testASelectionIsSavedAndAudited(): void {
		$this->settings->expects($this->once())->method('select')->with('SIGN_DOCUMENT_DISCOUNTED');
		$this->logger->expects($this->once())->method('warning')
			->with('[Pricing] credit_purchase_offer_code changed', [
				'offerCode' => 'SIGN_DOCUMENT_DISCOUNTED',
				'user' => 'admin',
			]);

		$response = $this->controller->select('SIGN_DOCUMENT_DISCOUNTED');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame('SIGN_DOCUMENT_DISCOUNTED', $response->getData()['offerCode']);
	}

	public function testAMissingCodeIsRejectedWithoutTouchingTheSetting(): void {
		$this->settings->expects($this->never())->method('select');

		foreach ([null, ''] as $missing) {
			$this->assertSame(Http::STATUS_BAD_REQUEST, $this->controller->select($missing)->getStatus());
		}
	}

	public function testANonCanonicalCodeIsABadRequestAndNeverReachesTheSettingsService(): void {
		$this->settings->expects($this->never())->method('select');
		$this->logger->expects($this->never())->method('warning');

		$this->assertSame(Http::STATUS_BAD_REQUEST, $this->controller->select('PROMO')->getStatus());
	}

	public function testAProvisioningFailureIsAServerErrorNotABadRequest(): void {
		// Offer domain validation errors are InvalidArgumentExceptions too.
		$this->settings->method('select')->willThrowException(new InvalidOfferTermsException('terms rejected'));
		$this->logger->expects($this->once())->method('error');
		$this->logger->expects($this->never())->method('warning');

		$this->assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $this->controller->select('SIGN_DOCUMENT_STANDARD')->getStatus());
	}

	/**
	 * @dataProvider unsellable
	 */
	public function testAnOfferThatCannotBeSoldIsAConflictAndNotAudited(\Throwable $failure): void {
		$this->settings->method('select')->willThrowException($failure);
		$this->logger->expects($this->never())->method('warning');

		$this->assertSame(Http::STATUS_CONFLICT, $this->controller->select('SIGN_DOCUMENT_STANDARD')->getStatus());
	}

	public static function unsellable(): array {
		return [
			'missing' => [new OfferNotFoundException('x')],
			'unavailable' => [new OfferUnavailableException('x')],
		];
	}
}
