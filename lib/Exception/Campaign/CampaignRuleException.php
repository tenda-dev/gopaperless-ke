<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Exception\Campaign;

/**
 * A Campaign rule that the administrator can act on, carrying the stable error
 * code and HTTP status the management API reports it with. It is still an
 * InvalidCampaignException, so callers that only care that the change was
 * refused keep working.
 */
final class CampaignRuleException extends InvalidCampaignException {
	public const USE_CANONICAL_TYPE = 'USE_CANONICAL_TYPE';
	public const TYPE_UNAVAILABLE = 'TYPE_UNAVAILABLE';
	public const CAMPAIGN_NOT_DRAFT = 'CAMPAIGN_NOT_DRAFT';
	public const CAMPAIGN_RETIRED = 'CAMPAIGN_RETIRED';
	public const PURPOSE_MISMATCH = 'PURPOSE_MISMATCH';
	public const ACTIVATION_BLOCKED = 'ACTIVATION_BLOCKED';

	/**
	 * @param array<string, mixed> $context extra fields for the response body
	 */
	private function __construct(
		string $message,
		public readonly string $errorCode,
		public readonly int $httpStatus,
		public readonly array $context = [],
	) {
		parent::__construct($message);
	}

	public static function useCanonicalType(string $code): self {
		return new self(
			'The code "' . $code . '" is reserved for a canonical campaign type; choose that type instead.',
			self::USE_CANONICAL_TYPE,
			422,
		);
	}

	public static function typeUnavailable(string $message): self {
		return new self($message, self::TYPE_UNAVAILABLE, 422);
	}

	public static function notDraft(string $message): self {
		return new self($message, self::CAMPAIGN_NOT_DRAFT, 409);
	}

	public static function retired(string $message): self {
		return new self($message, self::CAMPAIGN_RETIRED, 409);
	}

	public static function purposeMismatch(string $message): self {
		return new self($message, self::PURPOSE_MISMATCH, 409);
	}

	/**
	 * @param list<array{code: string, message: string}> $blockers
	 */
	public static function activationBlocked(array $blockers): self {
		return new self(
			implode(' ', array_map(static fn (array $blocker): string => $blocker['message'], $blockers)),
			self::ACTIVATION_BLOCKED,
			422,
			['blockers' => $blockers],
		);
	}
}
