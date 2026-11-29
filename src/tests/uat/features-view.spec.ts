/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { flushPromises, mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import UatFeatures from '../../uat/views/UatFeatures.vue'

import { routes } from '../../uat/router'

async function mountFeatures() {
	const router = createRouter({ history: createMemoryHistory(), routes })
	router.push('/features')
	await router.isReady()
	const wrapper = mount(UatFeatures, { global: { plugins: [router] }, attachTo: document.body })
	await flushPromises()
	return wrapper
}

describe('Teams & Features view — compact labels', () => {
	it('shows short names in the team filter, full names on the cards', async () => {
		const wrapper = await mountFeatures()
		const seg = wrapper.find('.seg').text()
		expect(seg).toContain('All teams')
		expect(seg).toContain('Core')
		expect(seg).toContain('Integrations')
		// the compact control must not carry the long names
		expect(seg).not.toContain('GoPaperless Core UX & Billing')
		expect(seg).not.toContain('GoPaperless SSO & Signing Integrations')
		// but the team cards still show the full names
		const cards = wrapper.find('.teams').text()
		expect(cards).toContain('GoPaperless Core UX & Billing')
		expect(cards).toContain('GoPaperless SSO & Signing Integrations')
		wrapper.unmount()
	})
})
