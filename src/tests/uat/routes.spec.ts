/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { resolveJourney, teamBySlug } from '../../uat/content'
import { routes } from '../../uat/router'

// A fresh router per navigation = no in-memory/previous-page state. This is the
// "direct URL + refresh" guarantee the team and journey share links must meet.
async function at(path: string) {
	const router = createRouter({ history: createMemoryHistory(), routes })
	router.push(path)
	await router.isReady()
	return router.currentRoute.value
}

describe('Shareable team routes', () => {
	it('resolves a team slug directly to the Features view with the team param', async () => {
		const route = await at('/teams/gopaperless-core-ux-billing')
		expect(route.name).toBe('uatTeam')
		expect(route.params.teamSlug).toBe('gopaperless-core-ux-billing')
		expect(teamBySlug(route.params.teamSlug as string)?.id).toBe('core-ux-billing')
	})

	it('still routes an invalid team slug (the view shows a not-found state)', async () => {
		const route = await at('/teams/not-a-team')
		expect(route.name).toBe('uatTeam')
		expect(teamBySlug(route.params.teamSlug as string)).toBeUndefined()
	})

	it('redirects the bare /teams path to the Features view', async () => {
		expect((await at('/teams')).name).toBe('uatFeatures')
	})
})

describe('Shareable journey routes', () => {
	it('resolves a journey slug directly to the journey overview', async () => {
		const route = await at('/journeys/receive-and-sign-a-document')
		expect(route.name).toBe('uatJourney')
		expect(resolveJourney(route.params.journeyId as string)?.id).toBe('J-02')
	})

	it('still resolves a journey by its id', async () => {
		const route = await at('/journeys/J-11')
		expect(resolveJourney(route.params.journeyId as string)?.id).toBe('J-11')
	})

	it('resolves an invalid journey slug to nothing (the view shows not-found)', async () => {
		const route = await at('/journeys/not-a-journey')
		expect(route.name).toBe('uatJourney')
		expect(resolveJourney(route.params.journeyId as string)).toBeUndefined()
	})
})
