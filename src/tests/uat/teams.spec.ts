/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest'

import {
	featureById, features, featuresForTeam, journeyById, journeyBySlug, journeys,
	journeysForTeam, resolveJourney, teamById, teamBySlug, teamForFeature, teams, teamsForJourney,
} from '../../uat/content'

const slug = (s: string) => /^[a-z0-9]+(?:-[a-z0-9]+)*$/.test(s)

describe('Teams — model and slugs', () => {
	it('has the two initial teams with their canonical slugs and members', () => {
		expect(teams.map((t) => t.id).sort()).toEqual(['core-ux-billing', 'sso-signing'])
		expect(teamById('core-ux-billing')?.slug).toBe('gopaperless-core-ux-billing')
		expect(teamById('sso-signing')?.slug).toBe('gopaperless-sso-signing-integrations')
		expect(teamById('core-ux-billing')?.members).toEqual(['Bruno'])
		expect(teamById('sso-signing')?.members).toEqual(['Nelson'])
	})

	it('gives every team a non-empty, unique shortName without renaming the team', () => {
		const shorts = teams.map((t) => t.shortName)
		expect(new Set(shorts).size).toBe(shorts.length)
		for (const team of teams) {
			expect(team.shortName.length, team.id).toBeGreaterThan(0)
		}
		expect(teamById('core-ux-billing')?.shortName).toBe('Core')
		expect(teamById('sso-signing')?.shortName).toBe('Integrations')
		// canonical full names unchanged
		expect(teamById('core-ux-billing')?.name).toBe('GoPaperless Core UX & Billing')
		expect(teamById('sso-signing')?.name).toBe('GoPaperless SSO & Signing Integrations')
	})

	it('gives every team a unique, well-formed slug, name and description', () => {
		const slugs = teams.map((t) => t.slug)
		expect(new Set(slugs).size).toBe(slugs.length)
		for (const team of teams) {
			expect(slug(team.slug), team.id).toBe(true)
			expect(team.name.length).toBeGreaterThan(0)
			expect(team.description.length).toBeGreaterThan(0)
			expect(team.members.length).toBeGreaterThan(0)
		}
	})

	it('resolves a team by slug and returns undefined for an invalid slug', () => {
		expect(teamBySlug('gopaperless-core-ux-billing')?.id).toBe('core-ux-billing')
		expect(teamBySlug('nope')).toBeUndefined()
		expect(teamBySlug('')).toBeUndefined()
	})
})

describe('Features — team assignment', () => {
	it('assigns every feature to exactly one existing team', () => {
		const ids = new Set(teams.map((t) => t.id))
		for (const feature of features) {
			expect(ids.has(feature.teamId), feature.id).toBe(true)
		}
	})

	it('assigns each feature a single primary team, with no feature currently shared', () => {
		const ids = new Set(teams.map((t) => t.id))
		for (const feature of features) {
			expect(ids.has(feature.teamId), feature.id).toBe(true)
		}
		// Signer-integration ownership: F-08 belongs entirely to SSO & Signing.
		expect(featuresForTeam('sso-signing').some((f) => f.id === 'F-08')).toBe(true)
		expect(featuresForTeam('core-ux-billing').some((f) => f.id === 'F-08')).toBe(false)
		// The shared-team mechanism exists but no feature uses it right now.
		expect(features.filter((f) => f.sharedTeamId)).toEqual([])
	})

	it('resolves a feature to its owning team', () => {
		expect(teamForFeature('F-08')?.id).toBe('sso-signing') // signing integration, Nelson
		expect(teamForFeature('F-11')?.id).toBe('sso-signing') // authentication
		expect(teamForFeature('F-12')?.id).toBe('sso-signing') // document validation, Nelson
		expect(teamForFeature('F-16')?.id).toBe('core-ux-billing') // documents list, Bruno
		expect(teamForFeature('F-04')?.id).toBe('core-ux-billing') // credits
		expect(teamForFeature(featureById('F-01')!.id)?.id).toBe('core-ux-billing')
	})
})

describe('Team ↔ journey relationships', () => {
	it('lets a journey span multiple teams through its features', () => {
		// J-10 covers onboarding-recovery navigation (Core) and auth/signing (SSO).
		const spanning = teamsForJourney(journeyById('J-10')!).map((t) => t.id).sort()
		expect(spanning).toEqual(['core-ux-billing', 'sso-signing'])
	})

	it('attributes the WhatsApp/Tuandikiane journeys (J-19..J-22) to Nelson / SSO & Signing Integrations only', () => {
		for (const id of ['J-19', 'J-20', 'J-21', 'J-22']) {
			expect(teamsForJourney(journeyById(id)!).map((t) => t.id), id).toEqual(['sso-signing'])
		}
	})

	it('is the exact inverse: journeysForTeam ⇔ teamsForJourney', () => {
		for (const team of teams) {
			for (const journey of journeys) {
				expect(journeysForTeam(team.id).includes(journey))
					.toBe(teamsForJourney(journey).some((t) => t.id === team.id))
			}
		}
	})

	it('covers every assigned team-journey link through a real feature', () => {
		for (const team of teams) {
			expect(journeysForTeam(team.id).length).toBeGreaterThan(0)
		}
	})
})

describe('Journeys — slugs and resolution', () => {
	it('gives every journey a unique, well-formed slug', () => {
		const slugs = journeys.map((j) => j.slug)
		expect(new Set(slugs).size).toBe(slugs.length)
		for (const journey of journeys) {
			expect(slug(journey.slug), journey.id).toBe(true)
		}
	})

	it('resolves a journey by slug or by id, and fails closed on an invalid slug', () => {
		expect(journeyBySlug('log-in-to-gopaperless')?.id).toBe('J-11')
		expect(resolveJourney('J-01')?.id).toBe('J-01')
		expect(resolveJourney('receive-and-sign-a-document')?.id).toBe('J-02')
		expect(resolveJourney('does-not-exist')).toBeUndefined()
		// id and slug resolve to the same journey
		for (const journey of journeys) {
			expect(resolveJourney(journey.id)).toBe(resolveJourney(journey.slug))
		}
	})
})
