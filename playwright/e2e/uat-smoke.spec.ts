/**
 * SPDX-FileCopyrightText: 2026 Tenda World
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { expect, test } from '@playwright/test'
import { login } from '../support/nc-login'

// Assumes the shipped content, where no journey is Ready yet. When a journey is
// promoted, extend this with start, finish and download checks for it.
test('UAT Hub serves its own app and keeps Draft journeys closed', async ({ page }) => {
	const adminUser = process.env.NEXTCLOUD_ADMIN_USER ?? 'admin'
	const adminPassword = process.env.NEXTCLOUD_ADMIN_PASSWORD ?? 'admin'
	await login(page.request, adminUser, adminPassword)

	await page.goto('./index.php/apps/libresign/uat')
	await expect(page.getByRole('heading', { name: 'Welcome to the GoPaperless UAT Hub' })).toBeVisible()

	// A deep link is served by the server and resolved by the UAT router.
	await page.goto('./index.php/apps/libresign/uat/journeys/J-01')
	await expect(page.getByRole('heading', { name: 'Create a document and request signatures' })).toBeVisible()
	await expect(page.getByText('Draft — not yet verified.')).toBeVisible()
	await expect(page.getByRole('link', { name: 'Start testing' })).toHaveCount(0)
	await expect(page.getByRole('button', { name: /download/i })).toHaveCount(0)

	await page.goto('./index.php/apps/libresign/uat/journeys/J-01/run/2')
	await expect(page).toHaveURL(/\/uat\/journeys\/J-01$/)

	await page.goto('./index.php/apps/libresign/uat/downloads')
	await expect(page.getByText('No checklists are available yet.')).toBeVisible()
	await expect(page.getByRole('button', { name: /download/i })).toHaveCount(0)

	// The main app and its /f/* routes are still served by PageController.
	await page.goto('./index.php/apps/libresign/f/filelist/sign')
	await expect(page).toHaveURL(/\/apps\/libresign\/f\/filelist\/sign/)
	await expect(page.getByRole('link', { name: 'Request Signature' }).first()).toBeVisible()
})

test('UAT Hub requires a session', async ({ page }) => {
	await page.goto('./index.php/apps/libresign/uat/journeys/J-01')
	// Anonymous visitors are sent to the login page, not the hub: the bundled
	// content names staff, feature flags and internal workflows.
	await expect(page).toHaveURL(/\/login/)
})
