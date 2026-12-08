<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Service\Offer;

use OCA\Libresign\Enum\Offer\TierStrategy;
use OCA\Libresign\Exception\Offer\InvalidOfferTermsException;

/**
 * The discount definition stored in offer_versions.pricing_rule, and the only
 * implementation of its arithmetic.
 *
 * Parsing is strict: unknown keys and non-integer numbers are rejected so that
 * a typo can never silently change what is charged. Amounts are integer minor
 * units and percentages are basis points.
 *
 * @psalm-type Tier = array{minQty: int, maxQty: ?int, percentBps: ?int, flatAmount: ?int}
 */
final class PricingRule {
	private const TYPE_NONE = 'none';
	private const TYPE_FLAT = 'flat';
	private const TYPE_PERCENT = 'percent';
	private const TYPE_TIERED = 'tiered';

	private const BPS_SCALE = 10000;

	/**
	 * @param list<Tier> $tiers
	 */
	private function __construct(
		private string $type,
		private ?int $flatAmount = null,
		private ?int $percentBps = null,
		private ?TierStrategy $strategy = null,
		private array $tiers = [],
	) {
	}

	/**
	 * Parse a rule being authored for publication. A tiered rule must name its
	 * strategy: GRADUATED and WHOLE_ORDER price the same tiers very differently,
	 * so an omission is refused rather than published under an implicit default.
	 * toJson() writes the strategy out explicitly.
	 *
	 * @throws InvalidOfferTermsException
	 */
	public static function fromInput(string $json): self {
		return self::parse($json);
	}

	/**
	 * Parse a rule read from a published version. The strategy must be present,
	 * which publication guarantees by writing it out explicitly, so that no
	 * default can ever reprice existing terms.
	 */
	public static function fromPublished(string $json): self {
		return self::parse($json);
	}

	public function toJson(): string {
		$data = ['type' => $this->type];
		if ($this->type === self::TYPE_FLAT) {
			$data['flatAmount'] = $this->flatAmount;
		} elseif ($this->type === self::TYPE_PERCENT) {
			$data['percentBps'] = $this->percentBps;
		} elseif ($this->type === self::TYPE_TIERED) {
			$data['strategy'] = $this->strategy?->value;
			$data['tiers'] = array_map(static function (array $tier): array {
				$out = ['minQty' => $tier['minQty'], 'maxQty' => $tier['maxQty']];
				if ($tier['percentBps'] !== null) {
					$out['percentBps'] = $tier['percentBps'];
				} else {
					$out['flatAmount'] = $tier['flatAmount'];
				}
				return $out;
			}, $this->tiers);
		}

		return json_encode($data, JSON_THROW_ON_ERROR);
	}

	/**
	 * Order-level discount, rounded down to the minor unit.
	 *
	 * The result is not capped: publication rejects any rule that could reach
	 * the order's base amount, so clamping here would only hide a bad row.
	 * Callers must pass a quantity and unit amount the version permits, which
	 * keeps the intermediate product within integer range.
	 */
	public function discountFor(int $quantity, int $unitAmount): int {
		$base = $unitAmount * $quantity;

		return match ($this->type) {
			self::TYPE_FLAT => (int)$this->flatAmount,
			self::TYPE_PERCENT => intdiv($base * (int)$this->percentBps, self::BPS_SCALE),
			self::TYPE_TIERED => $this->strategy === TierStrategy::GRADUATED
				? $this->graduatedDiscount($quantity, $unitAmount)
				: $this->wholeOrderDiscount($quantity, $base),
			default => 0,
		};
	}

	/**
	 * The permitted quantities at which the payable amount is at its worst:
	 * the minimum, and the first permitted quantity inside each tier. If the
	 * discount stays below the base at these, it does at every permitted
	 * quantity, without iterating a large range.
	 *
	 * @return list<int>
	 */
	public function criticalQuantities(int $minQuantity, int $maxQuantity, int $step): array {
		$quantities = [$minQuantity];

		foreach ($this->tiers as $tier) {
			$from = max($tier['minQty'], $minQuantity);
			if ($from > $maxQuantity) {
				continue;
			}
			$first = $minQuantity + intdiv($from - $minQuantity + $step - 1, $step) * $step;
			if ($first <= min($tier['maxQty'] ?? $maxQuantity, $maxQuantity)) {
				$quantities[] = $first;
			}
		}

		return array_values(array_unique($quantities));
	}

	/**
	 * Units are numbered from 1 regardless of the version's minimum quantity.
	 * Floored once on the total rather than per tier.
	 */
	private function graduatedDiscount(int $quantity, int $unitAmount): int {
		$scaled = 0;
		foreach ($this->tiers as $tier) {
			$units = min($quantity, $tier['maxQty'] ?? $quantity) - $tier['minQty'] + 1;
			if ($units > 0) {
				$scaled += $units * $unitAmount * (int)$tier['percentBps'];
			}
		}

		return intdiv($scaled, self::BPS_SCALE);
	}

	private function wholeOrderDiscount(int $quantity, int $base): int {
		foreach ($this->tiers as $tier) {
			if ($quantity >= $tier['minQty'] && ($tier['maxQty'] === null || $quantity <= $tier['maxQty'])) {
				return $tier['percentBps'] !== null
					? intdiv($base * $tier['percentBps'], self::BPS_SCALE)
					: (int)$tier['flatAmount'];
			}
		}

		return 0;
	}

	private static function parse(string $json): self {
		try {
			// Decoded as objects so that a JSON array cannot pass for an object.
			$data = json_decode($json, false, 16, JSON_THROW_ON_ERROR);
		} catch (\JsonException $e) {
			throw new InvalidOfferTermsException('Pricing rule is not valid JSON', 0, $e);
		}
		$data = self::object($data, 'Pricing rule');

		switch ($data['type'] ?? null) {
			case self::TYPE_NONE:
				self::assertKeys($data, ['type'], 'Pricing rule');
				return new self(self::TYPE_NONE);

			case self::TYPE_FLAT:
				self::assertKeys($data, ['type', 'flatAmount'], 'Flat rule');
				return new self(self::TYPE_FLAT, flatAmount: self::flatAmount($data['flatAmount'] ?? null));

			case self::TYPE_PERCENT:
				self::assertKeys($data, ['type', 'percentBps'], 'Percent rule');
				return new self(self::TYPE_PERCENT, percentBps: self::percentBps($data['percentBps'] ?? null));

			case self::TYPE_TIERED:
				self::assertKeys($data, ['type', 'strategy', 'tiers'], 'Tiered rule');
				$strategy = self::strategy($data);
				return new self(
					self::TYPE_TIERED,
					strategy: $strategy,
					tiers: self::tiers($data['tiers'] ?? null, $strategy),
				);

			default:
				throw new InvalidOfferTermsException('Pricing rule type must be none, flat, percent or tiered');
		}
	}

	private static function strategy(array $data): TierStrategy {
		$value = $data['strategy'] ?? null;
		$strategy = is_string($value) ? TierStrategy::tryFrom($value) : null;
		if ($strategy === null) {
			throw new InvalidOfferTermsException('Tiered pricing requires an explicit strategy: GRADUATED or WHOLE_ORDER');
		}

		return $strategy;
	}

	/**
	 * @return list<Tier>
	 */
	private static function tiers(mixed $value, TierStrategy $strategy): array {
		if (!is_array($value) || $value === []) {
			throw new InvalidOfferTermsException('Tiered rule needs a non-empty list of tiers');
		}

		$tiers = [];
		$previousMax = 0;
		foreach (array_values($value) as $index => $raw) {
			$label = sprintf('Tier %d', $index + 1);
			$tier = self::object($raw, $label);
			self::assertKeys($tier, ['minQty', 'maxQty', 'percentBps', 'flatAmount'], $label);

			if ($previousMax === null) {
				throw new InvalidOfferTermsException('Only the last tier may have a null maxQty');
			}
			$min = $tier['minQty'] ?? null;
			if (!is_int($min) || $min < 1) {
				throw new InvalidOfferTermsException($label . ' minQty must be a positive integer');
			}
			if (!array_key_exists('maxQty', $tier) || ($tier['maxQty'] !== null && (!is_int($tier['maxQty']) || $tier['maxQty'] < $min))) {
				throw new InvalidOfferTermsException($label . ' maxQty must be null or an integer not below minQty');
			}
			if ($min <= $previousMax) {
				throw new InvalidOfferTermsException('Tiers must be ascending and must not overlap');
			}

			$isPercent = array_key_exists('percentBps', $tier);
			if ($isPercent === array_key_exists('flatAmount', $tier)) {
				throw new InvalidOfferTermsException($label . ' needs exactly one of percentBps or flatAmount');
			}
			if (!$isPercent && $strategy === TierStrategy::GRADUATED) {
				throw new InvalidOfferTermsException(
					$label . ' uses flatAmount, which GRADUATED does not support; use percentBps or the WHOLE_ORDER strategy',
				);
			}

			$tiers[] = [
				'minQty' => $min,
				'maxQty' => $tier['maxQty'],
				'percentBps' => $isPercent ? self::percentBps($tier['percentBps']) : null,
				'flatAmount' => $isPercent ? null : self::flatAmount($tier['flatAmount']),
			];
			$previousMax = $tier['maxQty'];
		}

		return $tiers;
	}

	private static function object(mixed $value, string $label): array {
		if (!$value instanceof \stdClass) {
			throw new InvalidOfferTermsException($label . ' must be a JSON object');
		}

		return (array)$value;
	}

	private static function assertKeys(array $data, array $allowed, string $label): void {
		$unknown = array_diff(array_keys($data), $allowed);
		if ($unknown !== []) {
			throw new InvalidOfferTermsException(sprintf('%s has unknown key(s): %s', $label, implode(', ', $unknown)));
		}
	}

	private static function percentBps(mixed $value): int {
		if (!is_int($value) || $value < 0 || $value > self::BPS_SCALE) {
			throw new InvalidOfferTermsException('percentBps must be an integer from 0 to 10000');
		}

		return $value;
	}

	private static function flatAmount(mixed $value): int {
		if (!is_int($value) || $value < 1) {
			throw new InvalidOfferTermsException('flatAmount must be a positive integer in minor units');
		}

		return $value;
	}
}
