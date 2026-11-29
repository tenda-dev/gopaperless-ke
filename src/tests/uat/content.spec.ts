/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest'

import { coreJourneys, featureById, features, featuresForJourney, flattenSteps, journeys, journeysForFeature, ownerForFeature, owners } from '../../uat/content'
import { CATEGORIES } from '../../uat/types'
import { canDownload, canStart, canViewSteps } from '../../uat/lib/gating'

const unique = (values: string[]) => new Set(values).size === values.length
const allSteps = journeys.flatMap((journey) => flattenSteps(journey).map(({ step }) => ({ journey, step })))
const CANONICAL_IDS = Array.from({ length: 20 }, (_, i) => `J-${String(i + 1).padStart(2, '0')}`)

describe('UAT content integrity', () => {
	it('is the canonical J-01…J-20 catalogue, in order', () => {
		expect(journeys.map((j) => j.id)).toEqual(CANONICAL_IDS)
	})

	it('surfaces the four core customer journeys first, in canonical order', () => {
		expect(coreJourneys().map((j) => j.id)).toEqual(['J-11', 'J-08', 'J-01', 'J-02'])
		for (const journey of coreJourneys()) {
			expect(journey.scenarios.length, journey.id).toBeGreaterThan(0)
		}
	})

	it('has unique ids', () => {
		expect(unique(journeys.map((j) => j.id))).toBe(true)
		expect(unique(features.map((f) => f.id))).toBe(true)
		expect(unique(owners.map((o) => o.id))).toBe(true)
		expect(unique(allSteps.map(({ step }) => step.id))).toBe(true)
		for (const journey of journeys) {
			expect(unique(journey.scenarios.map((s) => s.id))).toBe(true)
		}
	})

	it('reconciles the feature registry to the canonical set (F-15 removed, F-22 added)', () => {
		const expected = Array.from({ length: 22 }, (_, i) => `F-${String(i + 1).padStart(2, '0')}`).filter((id) => id !== 'F-15')
		expect(features.map((f) => f.id)).toEqual(expected)
	})

	it('registers F-22 (signer discovery) owned by Bruno / Core UX & Billing, qualified by J-19', () => {
		const f22 = featureById('F-22')!
		expect(f22.ownerId).toBe('bruno')
		expect(f22.teamId).toBe('core-ux-billing')
		expect(f22.category).toBe('Signing')
		const j19 = journeys.find((j) => j.id === 'J-19')!
		expect(j19.featureIds).toEqual(['F-22'])
		expect(j19.status).toBe('ready')
		// F-22 is cross-referenced by the add-signer journeys and qualified by J-19.
		expect(journeysForFeature('F-22').map((j) => j.id)).toEqual(expect.arrayContaining(['J-01', 'J-07', 'J-13', 'J-19']))
	})

	it('assigns Document validation (F-12) to Nelson / SSO & Signing Integrations, qualified within J-02', () => {
		const f12 = featureById('F-12')!
		expect(f12.ownerId).toBe('nelson')
		expect(f12.teamId).toBe('sso-signing')
		expect(journeysForFeature('F-12').map((j) => j.id)).toContain('J-02')
	})

	it('promotes Documents list (J-20) to Ready, qualifying F-16', () => {
		const j20 = journeys.find((j) => j.id === 'J-20')!
		expect(j20.status).toBe('ready')
		expect(j20.category).toBe('Documents')
		expect(j20.featureIds).toEqual(['F-16'])
		expect(featureById('F-16')!.ownerId).toBe('bruno')
		expect(featureById('F-16')!.teamId).toBe('core-ux-billing')
		expect(journeysForFeature('F-16').map((j) => j.id)).toEqual(expect.arrayContaining(['J-01', 'J-02', 'J-20']))
	})

	it('resolves every feature, owner and category reference', () => {
		for (const feature of features) {
			expect(ownerForFeature(feature.id), feature.id).toBeDefined()
			expect(CATEGORIES).toContain(feature.category)
		}
		for (const journey of journeys) {
			expect(CATEGORIES).toContain(journey.category)
			for (const id of [...(journey.featureIds ?? []), ...flattenSteps(journey).flatMap(({ step }) => step.featureId ?? [])]) {
				expect(featureById(id), `${journey.id} -> ${id}`).toBeDefined()
			}
		}
	})

	it('gives each step an id that belongs to its journey, plus instruction and expected result', () => {
		for (const { journey, step } of allSteps) {
			expect(step.id).toMatch(new RegExp(`^${journey.id.replace('-', '')}-\\d{2}$`))
			expect(step.instruction.trim()).not.toBe('')
			expect(step.expected.trim()).not.toBe('')
		}
	})

	it('has the agreed Ready, Draft and Planned sets', () => {
		const withStatus = (status: string) => journeys.filter((j) => j.status === status).map((j) => j.id)
		expect(withStatus('ready')).toEqual(['J-01', 'J-02', 'J-03', 'J-04', 'J-05', 'J-06', 'J-07', 'J-08', 'J-09', 'J-10', 'J-11', 'J-12', 'J-13', 'J-16', 'J-19', 'J-20'])
		expect(withStatus('draft')).toEqual([])
		expect(withStatus('planned')).toEqual(['J-14', 'J-15', 'J-17', 'J-18'])
	})

	it('keeps Planned journeys non-executable and gives each a reason', () => {
		// Planned journeys may carry staged (unexposed) content, but gating must keep
		// them non-startable, non-viewable and non-downloadable.
		for (const journey of journeys.filter((j) => j.status === 'planned')) {
			expect(canStart(journey), journey.id).toBe(false)
			expect(canViewSteps(journey), journey.id).toBe(false)
			expect(canDownload(journey), journey.id).toBe(false)
			expect(journey.readinessNote, journey.id).toBeTruthy()
		}
	})

	it('keeps future and unresolved journeys explicit and non-executable', () => {
		for (const id of ['J-17', 'J-18']) {
			const journey = journeys.find((j) => j.id === id)!
			expect(journey.scenarios).toEqual([])
			expect(journey.readinessNote).toMatch(/Future/)
		}
		const j15 = journeys.find((j) => j.id === 'J-15')!
		expect(j15.scenarios).toEqual([])
		expect(`${j15.scope} ${j15.readinessNote}`).toMatch(/[Uu]nresolved/)
	})

	it('recommends exactly one journey', () => {
		expect(journeys.filter((j) => j.recommended).map((j) => j.id)).toEqual(['J-01'])
	})

	it('represents both mobile-money providers and never calls DPO card-only', () => {
		const text = JSON.stringify([journeys, features]).toLowerCase()
		expect(text).not.toMatch(/other kenyan numbers pay by card/)
		expect(text).toContain('m-pesa')
		expect(text).toContain('airtel money')
		expect(text).toContain('daraja stk push')
	})
})

describe('derived feature and journey links', () => {
	it('derives a journey’s features from its steps and optional extras, without duplicates', () => {
		for (const journey of journeys) {
			const ids = featuresForJourney(journey).map((f) => f.id)
			expect(unique(ids)).toBe(true)
			for (const { step } of flattenSteps(journey)) {
				expect(ids).toContain(step.featureId)
			}
		}
	})

	it('is the exact inverse in both directions', () => {
		for (const feature of features) {
			for (const journey of journeys) {
				expect(journeysForFeature(feature.id).includes(journey))
					.toBe(featuresForJourney(journey).some((f) => f.id === feature.id))
			}
		}
	})

	it('leaves F-14 without an MVP journey', () => {
		expect(journeysForFeature('F-14')).toEqual([])
	})
})
