/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'

import RichText from '../../uat/components/RichText.vue'

import guide from '../../uat/content/guide.md?raw'
import { guideSections } from '../../uat/lib/guide'

// The shared test setup stubs NcRichText; these tests need the real renderer.
vi.unmock('@nextcloud/vue/components/NcRichText')
// It also pulls in NcSelect, which reads the props of the (stubbed) vue-select.
vi.mock('vue-select', () => ({ default: { name: 'VueSelect', props: {}, mixins: [], render: () => null } }))

describe('authored Markdown', () => {
	it('is rendered, and keeps test-data tokens as visible text', async () => {
		const wrapper = mount(RichText, { props: { text: '<SAF-A>: a **Safaricom** number, such as <INCOMPLETE>, see `<AIR-A>`' } })
		await vi.waitFor(() => expect(wrapper.find('strong').text()).toBe('Safaricom'))
		for (const token of ['<SAF-A>', '<INCOMPLETE>', '<AIR-A>']) {
			expect(wrapper.text()).toContain(token)
		}
		expect(wrapper.text()).not.toContain('**')
	})

	it('does not turn raw HTML into elements', async () => {
		const wrapper = mount(RichText, { props: { text: 'safe **text** <img src=x onerror=alert(1)> <script>alert(1)</script>' } })
		await vi.waitFor(() => expect(wrapper.find('strong').exists()).toBe(true))
		expect(wrapper.find('img').exists()).toBe(false)
		expect(wrapper.find('script').exists()).toBe(false)
	})
})

describe('guide sections', () => {
	const parts = guideSections(guide)

	it('splits at every level-two heading and keeps the linked anchors', () => {
		expect(parts).toHaveLength(guide.match(/^## /gm)!.length)
		expect(parts.map((part) => part.id)).toEqual(expect.arrayContaining(['6-report-your-findings', 'what-to-include-in-a-useful-finding']))
		expect(new Set(parts.map((part) => part.id)).size).toBe(parts.length)
	})

	it('drops none of the authored text', () => {
		const rebuilt = parts.map((part) => `${part.number ? `${part.number}. ` : ''}${part.title}\n${part.body}`).join('\n')
		const squash = (text: string) => text.replace(/\s+/g, '')
		expect(squash(rebuilt)).toBe(squash(guide.slice(guide.search(/^## /m)).replace(/^## +/gm, '')))
	})
})
