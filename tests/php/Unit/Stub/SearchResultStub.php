<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OC\Collaboration\Collaborators;

use OCP\Collaboration\Collaborators\ISearchResult;
use OCP\Collaboration\Collaborators\SearchResultType;

// The server's OC\Collaboration\Collaborators\SearchResult is not autoloadable
// outside a full Nextcloud checkout; this mirrors the behaviour the tests rely on.
if (!class_exists(SearchResult::class)) {
	class SearchResult implements ISearchResult {
		/** @var array<string, array> */
		private array $results = [];
		/** @var array<string, bool> */
		private array $exactIdMatches = [];

		public function addResultSet(SearchResultType $type, array $matches, ?array $exactMatches = null) {
			$label = $type->getLabel();
			$this->results[$label] = array_merge($this->results[$label] ?? [], $matches);
			if ($exactMatches !== null) {
				$this->results['exact'][$label] = array_merge($this->results['exact'][$label] ?? [], $exactMatches);
			}
		}

		public function hasResult(SearchResultType $type, $collaboratorId) {
			foreach ($this->results[$type->getLabel()] ?? [] as $match) {
				if (($match['value']['shareWith'] ?? null) === $collaboratorId) {
					return true;
				}
			}
			return false;
		}

		public function removeCollaboratorResult(SearchResultType $type, string $collaboratorId): bool {
			$label = $type->getLabel();
			foreach ($this->results[$label] ?? [] as $i => $match) {
				if (($match['value']['shareWith'] ?? null) === $collaboratorId) {
					unset($this->results[$label][$i], $this->results['exact'][$label][$i]);
					return true;
				}
			}
			return false;
		}

		public function unsetResult(SearchResultType $type) {
			unset($this->results[$type->getLabel()]);
		}

		public function markExactIdMatch(SearchResultType $type) {
			$this->exactIdMatches[$type->getLabel()] = true;
		}

		public function hasExactIdMatch(SearchResultType $type) {
			return $this->exactIdMatches[$type->getLabel()] ?? false;
		}

		public function asArray() {
			return $this->results;
		}
	}
}
