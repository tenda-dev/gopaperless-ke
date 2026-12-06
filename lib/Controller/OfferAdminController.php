<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Controller;

use OCA\Libresign\AppInfo\Application;
use OCA\Libresign\Db\Offer;
use OCA\Libresign\Db\OfferMapper;
use OCA\Libresign\Db\OfferVersion;
use OCA\Libresign\Db\OfferVersionMapper;
use OCA\Libresign\Enum\Offer\OfferClassification;
use OCA\Libresign\Enum\Offer\OfferStatus;
use OCA\Libresign\Enum\Offer\OfferType;
use OCA\Libresign\Enum\ProductCode;
use OCA\Libresign\Exception\Offer\InvalidOfferTermsException;
use OCA\Libresign\Exception\Offer\OfferNotPublishableException;
use OCA\Libresign\Exception\Offer\StaleOfferVersionException;
use OCA\Libresign\Service\Offer\OfferPublicationService;
use OCA\Libresign\Service\Offer\OfferService;
use OCA\Libresign\Service\Offer\OfferVersionTerms;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

/**
 * Administrator surface over the Offer catalogue: draft, publish a new
 * version, retire, inspect. It only translates HTTP to the Offer services;
 * every commercial rule lives there.
 *
 * Deliberately not #[NoAdminRequired]: the framework's admin gate is the
 * authorisation, so a request from a non-admin never reaches these methods.
 */
class OfferAdminController extends AEnvironmentAwareController {
	public function __construct(
		IRequest $request,
		private OfferService $offers,
		private OfferPublicationService $publication,
		private OfferMapper $offerMapper,
		private OfferVersionMapper $versionMapper,
		private LoggerInterface $logger,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/**
	 * Every offer, newest first, each with the terms currently on sale.
	 */
	#[NoCSRFRequired]
	#[ApiRoute(verb: 'GET', url: '/api/{apiVersion}/admin/offers', requirements: ['apiVersion' => '(v1)'])]
	public function list(): DataResponse {
		try {
			$offers = [];
			foreach (OfferStatus::cases() as $status) {
				array_push($offers, ...$this->offerMapper->listByStatus($status));
			}
			usort($offers, static fn (Offer $a, Offer $b): int => $b->getId() <=> $a->getId());

			return new DataResponse([
				'success' => true,
				'offers' => array_map(fn (Offer $offer): array => $this->serializeOffer($offer, $this->currentVersionOf($offer)), $offers),
			]);
		} catch (\Throwable $e) {
			return $this->failure($e, 'Offers could not be listed.');
		}
	}

	/**
	 * One offer with its full version history. Published versions are
	 * immutable, so the history is exactly what customers were quoted.
	 */
	#[NoCSRFRequired]
	#[ApiRoute(verb: 'GET', url: '/api/{apiVersion}/admin/offers/{id}', requirements: ['apiVersion' => '(v1)', 'id' => '\d+'])]
	public function show(int $id): DataResponse {
		try {
			$offer = $this->offerMapper->findById($id);
			if ($offer === null) {
				return $this->notFound();
			}

			$versions = [];
			for ($number = $this->versionMapper->maxVersionForOffer($id); $number >= 1; $number--) {
				$version = $this->versionMapper->findByOfferAndVersion($id, $number);
				if ($version !== null) {
					$versions[] = $this->serializeVersion($version);
				}
			}

			return new DataResponse([
				'success' => true,
				'offer' => $this->serializeOffer($offer, $this->currentVersionOf($offer)),
				'versions' => $versions,
			]);
		} catch (\Throwable $e) {
			return $this->failure($e, 'The offer could not be loaded.');
		}
	}

	/**
	 * Create an unpublished draft. It is not purchasable until a version is
	 * published.
	 */
	#[ApiRoute(verb: 'POST', url: '/api/{apiVersion}/admin/offers', requirements: ['apiVersion' => '(v1)'])]
	public function create(
		string $code,
		string $classification,
		string $productCode,
		?string $startsAt = null,
		?string $endsAt = null,
	): DataResponse {
		$classificationEnum = OfferClassification::tryFrom(strtoupper(trim($classification)));
		$productEnum = ProductCode::tryFrom(strtoupper(trim($productCode)));
		if ($classificationEnum === null || $productEnum === null) {
			return $this->invalid('Unknown offer classification or product code.');
		}

		try {
			$start = $this->parseDate($startsAt);
			$end = $this->parseDate($endsAt);
		} catch (\InvalidArgumentException $e) {
			return $this->invalid($e->getMessage());
		}

		try {
			$offer = $this->offers->createDraft(trim($code), $classificationEnum, $productEnum, $start, $end);

			return new DataResponse(['success' => true, 'offer' => $this->serializeOffer($offer, null)]);
		} catch (InvalidOfferTermsException $e) {
			return $this->invalid($e->getMessage());
		} catch (\Throwable $e) {
			return $this->failure($e, 'The offer could not be created.');
		}
	}

	/**
	 * Publish new terms as the offer's next immutable version and make them
	 * current. `expectedCurrentVersionId` is the version the admin was looking
	 * at (null for a first publication), so a concurrent publication is
	 * reported instead of being silently overwritten.
	 */
	#[ApiRoute(verb: 'POST', url: '/api/{apiVersion}/admin/offers/{id}/publish', requirements: ['apiVersion' => '(v1)', 'id' => '\d+'])]
	public function publish(
		int $id,
		?int $expectedCurrentVersionId,
		string $quantityModel,
		int $minQuantity,
		int $maxQuantity,
		int $unitAmount,
		string $pricingRule,
		string $currency = 'KES',
		int $quantityStep = 1,
	): DataResponse {
		$model = OfferType::tryFrom(strtoupper(trim($quantityModel)));
		if ($model === null) {
			return $this->invalid('Unknown quantity model.');
		}

		try {
			if ($this->offerMapper->findById($id) === null) {
				return $this->notFound();
			}

			$version = $this->publication->publish($id, $expectedCurrentVersionId, new OfferVersionTerms(
				quantityModel: $model,
				minQuantity: $minQuantity,
				maxQuantity: $maxQuantity,
				unitAmount: $unitAmount,
				pricingRule: $pricingRule,
				currency: strtoupper(trim($currency)),
				quantityStep: $quantityStep,
			));
			$offer = $this->offerMapper->findById($id);

			return new DataResponse([
				'success' => true,
				'offer' => $offer === null ? null : $this->serializeOffer($offer, $version),
				'version' => $this->serializeVersion($version),
			]);
		} catch (StaleOfferVersionException $e) {
			return new DataResponse([
				'success' => false,
				'code' => 'STALE_OFFER_VERSION',
				'error' => 'This offer was changed by someone else. Review the latest terms before publishing.',
				'currentVersionId' => $e->getActualVersionId(),
			], Http::STATUS_CONFLICT);
		} catch (OfferNotPublishableException $e) {
			return new DataResponse([
				'success' => false,
				'code' => 'OFFER_NOT_PUBLISHABLE',
				'error' => $e->getMessage(),
			], Http::STATUS_CONFLICT);
		} catch (InvalidOfferTermsException $e) {
			return $this->invalid($e->getMessage());
		} catch (\Throwable $e) {
			return $this->failure($e, 'The offer could not be published.');
		}
	}

	/**
	 * Take the offer off sale. Its versions stay readable so past payments
	 * keep a reconstructable price.
	 */
	#[ApiRoute(verb: 'POST', url: '/api/{apiVersion}/admin/offers/{id}/retire', requirements: ['apiVersion' => '(v1)', 'id' => '\d+'])]
	public function retire(int $id): DataResponse {
		try {
			if ($this->offerMapper->findById($id) === null) {
				return $this->notFound();
			}
			$offer = $this->offers->retire($id);

			return new DataResponse(['success' => true, 'offer' => $this->serializeOffer($offer, $this->currentVersionOf($offer))]);
		} catch (\Throwable $e) {
			return $this->failure($e, 'The offer could not be retired.');
		}
	}

	private function currentVersionOf(Offer $offer): ?OfferVersion {
		$id = $offer->getCurrentVersionId();

		return $id === null ? null : $this->versionMapper->findById($id);
	}

	private function parseDate(?string $value): ?\DateTimeImmutable {
		if ($value === null || trim($value) === '') {
			return null;
		}
		try {
			return new \DateTimeImmutable($value);
		} catch (\Exception) {
			throw new \InvalidArgumentException('Invalid date: ' . $value);
		}
	}

	private function serializeOffer(Offer $offer, ?OfferVersion $current): array {
		return [
			'id' => $offer->getId(),
			'code' => $offer->getCode(),
			'classification' => $offer->getClassificationEnum()->value,
			'productCode' => $offer->getProductCode(),
			'status' => $offer->getStatusEnum()->value,
			'currentVersionId' => $offer->getCurrentVersionId(),
			'startsAt' => $offer->getStartsAt()?->format(DATE_ATOM),
			'endsAt' => $offer->getEndsAt()?->format(DATE_ATOM),
			'createdAt' => $offer->getCreatedAt()->format(DATE_ATOM),
			'updatedAt' => $offer->getUpdatedAt()->format(DATE_ATOM),
			'currentVersion' => $current === null ? null : $this->serializeVersion($current),
		];
	}

	private function serializeVersion(OfferVersion $version): array {
		return [
			'id' => $version->getId(),
			'offerId' => $version->getOfferId(),
			'version' => $version->getVersion(),
			'quantityModel' => $version->getQuantityModelEnum()->value,
			'minQuantity' => $version->getMinQuantity(),
			'maxQuantity' => $version->getMaxQuantity(),
			'quantityStep' => $version->getQuantityStep(),
			'unitAmount' => $version->getUnitAmount(),
			'currency' => $version->getCurrency(),
			'pricingRule' => json_decode($version->getPricingRule(), true),
			'productUsesPerUnit' => $version->getProductUsesPerUnit(),
			'baseAmount' => $version->getBaseAmount(),
			'discountAmount' => $version->getDiscountAmount(),
			'publishedAt' => $version->getPublishedAt()->format(DATE_ATOM),
		];
	}

	private function invalid(string $message): DataResponse {
		return new DataResponse([
			'success' => false,
			'code' => 'INVALID_OFFER_TERMS',
			'error' => $message,
		], Http::STATUS_BAD_REQUEST);
	}

	private function notFound(): DataResponse {
		return new DataResponse([
			'success' => false,
			'code' => 'OFFER_NOT_FOUND',
			'error' => 'Offer not found',
		], Http::STATUS_NOT_FOUND);
	}

	private function failure(\Throwable $e, string $message): DataResponse {
		$this->logger->error('Offer administration failed', ['exception' => $e]);

		return new DataResponse(['success' => false, 'error' => $message], Http::STATUS_INTERNAL_SERVER_ERROR);
	}
}
