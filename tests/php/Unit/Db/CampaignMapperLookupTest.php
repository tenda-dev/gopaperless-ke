<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Tests\Unit\Db;

use OCA\Libresign\Db\CampaignMapper;

/**
 * Several retired Campaigns can share a canonical code, so a lookup that
 * returns "the" Campaign for a code is ambiguous. Only unambiguous lookups may
 * exist, and nothing may call the removed one.
 */
final class CampaignMapperLookupTest extends \OCA\Libresign\Tests\Unit\TestCase {
	public function testTheAmbiguousLookupByCodeIsGone(): void {
		$this->assertFalse(method_exists(CampaignMapper::class, 'findByCode'));
		$this->assertTrue(method_exists(CampaignMapper::class, 'findNonRetiredByCode'));
		$this->assertTrue(method_exists(CampaignMapper::class, 'listByCode'));
	}

	public function testNothingStillCallsTheRemovedLookup(): void {
		$root = dirname(__DIR__, 4);
		$offenders = [];
		foreach (['lib', 'tests/php'] as $dir) {
			$files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/' . $dir, \FilesystemIterator::SKIP_DOTS));
			foreach ($files as $file) {
				if (!str_ends_with($file->getPathname(), '.php') || $file->getFilename() === 'CampaignMapperLookupTest.php') {
					continue;
				}
				if (preg_match('/[Cc]ampaign[A-Za-z]*(?:Mapper|Mapper\(\)|s)?->findByCode\(/', (string)file_get_contents($file->getPathname())) === 1) {
					$offenders[] = $file->getPathname();
				}
			}
		}
		$this->assertSame([], $offenders);
	}
}
