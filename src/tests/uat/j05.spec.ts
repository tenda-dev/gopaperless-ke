/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { flushPromises, mount, RouterLinkStub } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'

import StepRenderer from '../../uat/components/StepRenderer.vue'
import UatJourneyOverview from '../../uat/views/UatJourneyOverview.vue'

import { featuresForJourney, flattenSteps, journeyById, journeys, ownerForFeature } from '../../uat/content'
import { buildChecklist, checklistRows, plainText, setupRows } from '../../uat/lib/checklist'
import { filterJourneys } from '../../uat/lib/filter'
import { canDownload, canStart, canViewSteps } from '../../uat/lib/gating'
import { readyCopy } from './fixtures'

// The shared test setup stubs NcRichText; these tests need the real renderer.
vi.unmock('@nextcloud/vue/components/NcRichText')
// It also pulls in NcSelect, which reads the props of the (stubbed) vue-select.
vi.mock('vue-select', () => ({ default: { name: 'VueSelect', props: {}, mixins: [], render: () => null } }))

const j05 = journeyById('J-05')!
const steps = flattenSteps(j05)
const id = (n: number) => `J05-${String(n).padStart(2, '0')}`
const range = (from: number, to: number) => Array.from({ length: to - from + 1 }, (_, i) => id(from + i))
const squash = (text: string) => text.replace(/\s+/g, ' ').trim()

const MOBILE_MONEY = new Set(['J05-02', 'J05-03', 'J05-07', 'J05-08', 'J05-11', 'J05-27', 'J05-28', 'J05-30', 'J05-34'])

describe('J-05 content', () => {
	it('has S01–S09 with the approved step ids, in order', () => {
		expect(j05.scenarios.map((s) => [s.id, s.steps.map((step) => step.id)])).toEqual([
			['safaricom-mpesa', range(1, 3)],
			['airtel-first', [id(4), id(5), id(7), id(8)]],
			['airtel-repeat', range(9, 11)],
			['second-number', range(12, 13)],
			['invalid-numbers', range(14, 15)],
			['unrecognised-network', range(16, 17)],
			['exception-form', range(18, 23)],
			['ported-to-airtel', range(24, 30)],
			['ported-to-safaricom', range(31, 34)],
		])
		expect(steps).toHaveLength(33)
	})

	it('never uses the retired id or the reserved held ids, and carries no held scenario', () => {
		const text = JSON.stringify(journeys)
		for (const reserved of [id(6), ...range(35, 38)]) {
			expect(text).not.toContain(reserved)
		}
		expect(j05.scenarios.some((s) => /S10|automatic sending/i.test(s.name))).toBe(false)
	})

	it('maps each step to the approved feature, all owned by Bruno', () => {
		for (const { step } of steps) {
			expect(step.featureId, step.id).toBe(MOBILE_MONEY.has(step.id) ? 'F-01' : 'F-03')
			expect(ownerForFeature(step.featureId!)?.id, step.id).toBe('bruno')
		}
		expect(featuresForJourney(j05).map((f) => f.id).sort()).toEqual(['F-01', 'F-03'])
	})

	it('keeps implementation detail out of tester content', () => {
		const text = JSON.stringify(j05)
		expect(text).not.toMatch(/cache|verified|airtelke|safaricomstkv2|dispatch|backend|commit|known defect/i)
	})

	it('keeps Markdown out of the fields the UI prints as plain text', () => {
		const plain = [
			j05.name, j05.purpose, j05.duration,
			...j05.scenarios.flatMap((s) => [s.name, s.summary]),
			...steps.map(({ step }) => step.title),
		]
		for (const value of plain) {
			expect(value).not.toMatch(/\*\*|`/)
		}
	})

	it('puts the stop rules on every step that sends or follows a payment request', () => {
		const rules = ['Do not start another payment', 'mark the step Blocked', 'stop and tell the coordinator', 'do not try it again']
		const withStop = steps
			.filter(({ step }) => step.extras?.some((e) => e.kind === 'warning' && rules.every((rule) => e.text.includes(rule))))
			.map(({ step }) => step.id)
		expect(withStop).toEqual(['J05-02', 'J05-03', 'J05-07', 'J05-08', 'J05-10', 'J05-11', 'J05-27', 'J05-28', 'J05-29', 'J05-30', 'J05-33', 'J05-34'])
	})

	it('gives every scenario its setup on the first step', () => {
		for (const scenario of j05.scenarios) {
			expect(scenario.steps[0].extras?.some((e) => e.kind === 'checkpoint'), scenario.id).toBe(true)
		}
	})
})

describe('J-05 under the existing Hub rules', () => {
	it('is Ready: readable, startable and downloadable', () => {
		expect(j05.status).toBe('ready')
		expect([canViewSteps(j05), canStart(j05), canDownload(j05)]).toEqual([true, true, true])
		expect(() => buildChecklist(j05)).not.toThrow()
	})

	it('is discoverable by category, name and feature', () => {
		expect(filterJourneys(journeys, 'resolve route', 'Payments & Credits')).toContain(j05)
		expect(filterJourneys(journeys, 'network detection', 'All')).toContain(j05)
	})

	const overview = () => mount(UatJourneyOverview, { props: { journeyId: 'J-05' }, global: { stubs: { RouterLink: RouterLinkStub } } })

	it('shows setup and every scenario on the overview, with a way into the steps', async () => {
		const wrapper = overview()
		const expected = [j05.purpose, ...j05.prerequisites, ...j05.preparation, ...j05.testData!, ...j05.scenarios.map((s) => s.name)]
		await vi.waitFor(() => {
			for (const value of expected) {
				expect(squash(wrapper.text())).toContain(squash(plainText(value)))
			}
		})
		const text = wrapper.text()
		expect(text).not.toContain('**')
		// Ready: every scenario opens guided testing at its first step, and the checklist is available.
		const targets = wrapper.findAllComponents(RouterLinkStub).map((link) => link.props('to') as { name: string, params?: { stepIndex: string } })
		expect(targets.filter((to) => to.name === 'uatSteps')).toHaveLength(0)
		const running = new Set(targets.filter((to) => to.name === 'uatRun').map((to) => to.params!.stepIndex))
		for (const scenario of j05.scenarios) {
			const first = steps.findIndex((entry) => entry.scenario.id === scenario.id)
			expect(running, scenario.id).toContain(String(first + 1))
		}
		expect(text).toContain('Download Excel checklist')
		expect(text).toContain('Start testing')
	})

	it('renders every step with its instruction, expected result and extras', async () => {
		for (const { step } of steps) {
			const wrapper = mount(StepRenderer, { props: { step } })
			// NcRichText renders its Markdown asynchronously.
			await flushPromises()
			await vi.waitFor(() => expect(squash(wrapper.text()), step.id).toContain(squash(plainText(step.instruction))))
			const text = squash(wrapper.text())
			expect(text, step.id).toContain(squash(plainText(step.expected)))
			for (const extra of step.extras ?? []) {
				expect(text, step.id).toContain(squash('text' in extra ? plainText(extra.text) : ''))
			}
			expect(text, step.id).not.toContain('**')
			expect(wrapper.findAll('.uat-callout'), step.id).toHaveLength(step.extras?.length ?? 0)
		}
	})

	it('would produce one complete checklist row per step once Ready', () => {
		const copy = readyCopy('J-05')
		const rows = checklistRows(copy)
		expect(rows).toHaveLength(33)
		expect(rows.map((row) => row[0])).toEqual(steps.map(({ step }) => `GP-UAT-${step.id}`))
		for (const [index, row] of rows.entries()) {
			const { step, scenario } = steps[index]
			expect([row[0], row[1], row[4], row[5], row[6], row[7], row[8]]).toEqual([
				`GP-UAT-${step.id}`, scenario.name, '', 'Not Started', '', step.featureId, ownerForFeature(step.featureId!)!.team,
			])
			expect(row, step.id).toHaveLength(9)
			expect(row[2], step.id).toContain(plainText(step.instruction))
			expect(row[3], step.id).toContain(plainText(step.expected))
			// A warning is read before the action it guards.
			for (const extra of step.extras ?? []) {
				if (extra.kind === 'warning') {
					expect(row[2].indexOf(plainText(extra.text)), step.id).toBeGreaterThanOrEqual(0)
					expect(row[2].indexOf(plainText(extra.text)), step.id).toBeLessThan(row[2].indexOf(plainText(step.instruction)))
				}
			}
		}
		// The payment rules held in preparation travel on the second tab.
		expect(setupRows(copy).map((row) => row[1])).toEqual(expect.arrayContaining(copy.preparation.map(plainText)))
		expect(buildChecklist(copy).length).toBeGreaterThan(0)
	})
})
