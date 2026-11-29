/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Journey } from '../../uat/types'

import { flushPromises, mount } from '@vue/test-utils'
import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import UatActiveJourney from '../../uat/views/UatActiveJourney.vue'

import { useJourneyRun } from '../../uat/composables/useJourneyRun'
import { flattenSteps, journeys } from '../../uat/content'
import { routes } from '../../uat/router'
import { notify } from '../../services/toast'
import { fireConfetti } from '../../uat/composables/useConfetti'

// The completion celebration is cosmetic; mock it so the finish paths stay
// deterministic (no real js-confetti canvas / toast rendering under jsdom).
vi.mock('../../uat/composables/useConfetti', () => ({ fireConfetti: vi.fn(() => Promise.resolve()) }))
vi.mock('../../services/toast', () => ({ notify: vi.fn(), showError: vi.fn(), showSuccess: vi.fn() }))

// No shipped journey is Ready, so guided testing is exercised by raising one in memory for a test.
const original = new Map(journeys.map((journey) => [journey.id, journey.status]))
function makeReady(id: string): Journey {
	const journey = journeys.find((j) => j.id === id)!
	journey.status = 'ready'
	return journey
}
// Every shipped journey is Ready now, so Draft behaviour is tested on one forced to Draft (restored in afterEach).
function makeDraft(id: string): Journey {
	const journey = journeys.find((j) => j.id === id)!
	journey.status = 'draft'
	return journey
}
afterEach(() => {
	for (const journey of journeys) {
		journey.status = original.get(journey.id)!
	}
})

async function open(path: string) {
	const router = createRouter({ history: createMemoryHistory(), routes })
	router.push(path)
	await router.isReady()
	const params = router.currentRoute.value.params as { journeyId: string, stepIndex?: string }
	const wrapper = mount(UatActiveJourney, {
		props: { journeyId: params.journeyId, stepIndex: params.stepIndex || undefined },
		global: { plugins: [router] },
		attachTo: document.body,
	})
	await flushPromises()
	// The app passes route params as props through RouterView; do the same here.
	router.afterEach((to) => {
		wrapper.setProps({ stepIndex: (to.params.stepIndex as string) || undefined })
	})
	return { wrapper, router }
}

const button = (wrapper: Awaited<ReturnType<typeof open>>['wrapper'], label: string) => wrapper.findAll('button').find((b) => b.text() === label)

describe('guided testing and reading', () => {
	it('keeps a Draft out of /run, whatever URL is typed', async () => {
		makeDraft('J-02')
		const { wrapper, router } = await open('/journeys/J-02/run/2')
		expect(router.currentRoute.value.name).toBe('uatJourney')
		expect(wrapper.find('.ws').exists()).toBe(false)
		wrapper.unmount()
	})

	it('never starts a Planned journey on either route', async () => {
		for (const path of ['/journeys/J-17/run', '/journeys/J-17/steps']) {
			const { wrapper, router } = await open(path)
			expect(router.currentRoute.value.name, path).toBe('uatJourney')
			wrapper.unmount()
		}
	})

	it('reads a Draft with no progress marks and no finish', async () => {
		makeDraft('J-02')
		const total = flattenSteps(journeys.find((j) => j.id === 'J-02')!).length
		const { wrapper } = await open(`/journeys/J-02/steps/${total}`)
		expect(wrapper.text()).toContain('Draft — not yet verified.')
		expect(wrapper.text()).not.toContain('viewed')
		expect(button(wrapper, 'Finish')).toBeUndefined()
		expect(wrapper.find('[role="progressbar"]').attributes('aria-label')).toBe('Reading position')
		expect(wrapper.text()).toContain('Done reading')
		wrapper.unmount()
	})

	it('finishes from the whole-scenario view when the last scenario has several steps', async () => {
		const journey = makeReady('J-05')
		expect(journey.scenarios.at(-1)!.steps.length).toBeGreaterThan(1)
		const total = flattenSteps(journey).length
		const lastScenarioStart = total - journey.scenarios.at(-1)!.steps.length
		useJourneyRun(journey).restart()
		const { wrapper } = await open(`/journeys/J-05/run/${lastScenarioStart + 1}`)
		expect(wrapper.find('[role="progressbar"]').attributes('aria-label')).toBe('Position in journey')
		await wrapper.find('input[type="radio"][value="scenario"]').setValue()
		await flushPromises()
		await button(wrapper, 'Finish')!.trigger('click')
		await flushPromises()
		expect(wrapper.text()).toContain('You have reached the end of this journey')
		expect(wrapper.text()).toContain('This is not a passing test. Nothing was saved or submitted.')
		await button(wrapper, 'Start again')!.trigger('click')
		await wrapper.find('input[type="radio"][value="step"]').setValue()
		wrapper.unmount()
	})

	it('celebrates once on explicit completion, and not on open or navigation', async () => {
		vi.mocked(fireConfetti).mockClear()
		vi.mocked(notify).mockClear()
		const journey = makeReady('J-05')
		const total = flattenSteps(journey).length
		const lastScenarioStart = total - journey.scenarios.at(-1)!.steps.length
		useJourneyRun(journey).restart()
		const { wrapper } = await open(`/journeys/J-05/run/${lastScenarioStart + 1}`)
		await wrapper.find('input[type="radio"][value="scenario"]').setValue()
		await flushPromises()
		// Opening and reaching the final scenario must not celebrate.
		expect(fireConfetti).not.toHaveBeenCalled()
		expect(notify).not.toHaveBeenCalled()
		await button(wrapper, 'Finish')!.trigger('click')
		await flushPromises()
		expect(fireConfetti).toHaveBeenCalledTimes(1)
		expect(notify).toHaveBeenCalledTimes(1)
		// Restore the module-level layout ref (shared across instances) for later tests.
		await button(wrapper, 'Start again')!.trigger('click')
		await wrapper.find('input[type="radio"][value="step"]').setValue()
		wrapper.unmount()
	})

	it('moves with the arrow keys but never finishes with them', async () => {
		const journey = makeReady('J-01')
		useJourneyRun(journey).restart()
		const total = flattenSteps(journey).length
		const { wrapper, router } = await open(`/journeys/J-01/run/${total - 1}`)
		const press = async (key: string) => {
			window.dispatchEvent(new KeyboardEvent('keydown', { key }))
			await flushPromises()
		}
		await press('ArrowRight')
		expect(router.currentRoute.value.params.stepIndex).toBe(String(total))
		await press('ArrowRight')
		expect(wrapper.text()).not.toContain('You have reached the end of this journey')
		await press('ArrowLeft')
		expect(router.currentRoute.value.params.stepIndex).toBe(String(total - 1))
		wrapper.unmount()
	})
})

describe('Nextcloud core style isolation', () => {
	const sources = import.meta.glob('../../uat/{components,views}/*.vue', { query: '?raw', import: 'default', eager: true }) as Record<string, string>
	const app = import.meta.glob('../../uat/UatApp.vue', { query: '?raw', import: 'default', eager: true }) as Record<string, string>

	it('gives every native button the class that core button rules skip', () => {
		let checked = 0
		// FeatureDrawer is no longer imported by anything.
		for (const [file, source] of Object.entries({ ...sources, ...app }).filter(([file]) => !file.endsWith('FeatureDrawer.vue'))) {
			for (const [tag] of source.matchAll(/<button\b(?:"[^"]*"|'[^']*'|[^>"'])*>/g)) {
				expect(tag, file).toMatch(/class="button-vue[ "]/)
				checked++
			}
		}
		expect(checked).toBeGreaterThan(10)
	})

	it('keeps the forced .button-vue padding in gopaperless.css out of the Hub', () => {
		const css = readFileSync(resolve(process.cwd(), 'custom-assets/gopaperless.css'), 'utf8').replace(/\/\*[\s\S]*?\*\//g, '')
		const selectors = [...css.matchAll(/([^{}]*\.button-vue[^{}]*)\{([^{}]*)\}/g)]
			.filter(([, , body]) => /padding|border-radius/.test(body))
			.flatMap(([, list]) => list.split(',')).map((s) => s.trim()).filter((s) => s.includes('.button-vue'))
		expect(selectors.length).toBeGreaterThan(0)
		for (const selector of selectors) {
			expect(selector).toBe('.button-vue:not(:where(.uat *))')
		}
	})

	it('lets the Hub assign its own fonts', () => {
		const css = readFileSync(resolve(process.cwd(), 'custom-assets/gopaperless.css'), 'utf8').replace(/\/\*[\s\S]*?\*\//g, '')
		const forced = [...css.matchAll(/([^{}]+)\{([^{}]*)\}/g)]
			.filter(([, , body]) => /font-family:[^;]*!important/.test(body))
			.flatMap(([, list]) => list.split(',')).map((s) => s.trim())
			// body is safe to leave: .uat declares its own font.
			.filter((s) => s !== 'body')
		expect(forced.length).toBeGreaterThan(0)
		for (const selector of forced) {
			expect(selector).toMatch(/:not\(:where\(\.uat \*\)\)$/)
		}
	})

	it('uses no <footer>, which core pins on public pages', () => {
		for (const [file, source] of Object.entries(sources)) {
			expect(source.split('<script')[0], file).not.toContain('<footer')
		}
	})
	it('centres the dialog itself, because core resets its margin', () => {
		const drawer = sources['../../uat/components/Drawer.vue']
		expect(drawer).toMatch(/^\.dialog \{[^}]*\bmargin: auto;/m)
	})
})
