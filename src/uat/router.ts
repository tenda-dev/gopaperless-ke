/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { RouteRecordRaw } from 'vue-router'

import { createRouter, createWebHistory } from 'vue-router'

import { getRootUrl, generateUrl } from '@nextcloud/router'

import UatDownloads from './views/UatDownloads.vue'
import UatFeatures from './views/UatFeatures.vue'
import UatGuide from './views/UatGuide.vue'
import UatHome from './views/UatHome.vue'
import UatJourneyOverview from './views/UatJourneyOverview.vue'
import UatJourneys from './views/UatJourneys.vue'
import UatRoadmap from './views/UatRoadmap.vue'

/** Same index.php handling as the main app router, based at /apps/libresign/uat. */
function generateUatBasePath(): string {
	const doesURLContainIndexPHP = window.location.pathname.startsWith(getRootUrl() + '/index.php')
	return generateUrl('/apps/libresign/uat', {}, {
		noRewrite: doesURLContainIndexPHP,
	})
}

export const routes: RouteRecordRaw[] = [
	{ path: '/', name: 'uatHome', component: UatHome },
	{ path: '/journeys', name: 'uatJourneys', component: UatJourneys },
	{ path: '/journeys/:journeyId', name: 'uatJourney', component: UatJourneyOverview, props: true },
	{
		path: '/journeys/:journeyId/run/:stepIndex?',
		name: 'uatRun',
		component: () => import('./views/UatActiveJourney.vue'),
		props: true,
	},
	{
		// Reading only: Draft steps, with no run state and no finish.
		path: '/journeys/:journeyId/steps/:stepIndex?',
		name: 'uatSteps',
		component: () => import('./views/UatActiveJourney.vue'),
		props: true,
	},
	{ path: '/features', name: 'uatFeatures', component: UatFeatures },
	{ path: '/teams', name: 'uatTeams', redirect: { name: 'uatFeatures' } },
	// Shareable team URL: resolves the team by slug and opens its details on the Features page. Refresh-safe.
	{ path: '/teams/:teamSlug', name: 'uatTeam', component: UatFeatures, props: true },
	{ path: '/downloads', name: 'uatDownloads', component: UatDownloads },
	{ path: '/guide', name: 'uatGuide', component: UatGuide },
	{ path: '/roadmap', name: 'uatRoadmap', component: UatRoadmap },
	{ path: '/:pathMatch(.*)*', redirect: { name: 'uatHome' } },
]

const router = createRouter({
	history: createWebHistory(generateUatBasePath()),
	routes,
})

export default router
