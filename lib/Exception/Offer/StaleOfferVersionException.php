<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Exception\Offer;

/**
 * Another publication moved the Offer's current version since the publisher
 * read it. Retrying requires reviewing the newer terms first.
 */
class StaleOfferVersionException extends \RuntimeException {
	public function __construct(
		private ?int $expectedVersionId,
		private ?int $actualVersionId,
	) {
		parent::__construct(sprintf(
			'Offer current version changed: expected %s, found %s',
			$expectedVersionId ?? 'none',
			$actualVersionId ?? 'none',
		));
	}

	public function getExpectedVersionId(): ?int {
		return $this->expectedVersionId;
	}

	public function getActualVersionId(): ?int {
		return $this->actualVersionId;
	}
}
