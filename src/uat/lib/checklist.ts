/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Journey, Scenario, Step, StepExtra, TestStatus } from '../types'
import type { SheetSpec } from './xlsx'

import { featureById, flattenSteps, ownerForFeature } from '../content'
import { TEST_STATUSES } from '../types'
import { canDownload } from './gating'
import { stepNotes } from './stepNotes'
import { buildXlsx, XLSX_MIME } from './xlsx'

export const CHECKLIST_COLUMNS: SheetSpec['columns'] = [
	{ header: 'Test ID', width: 18 },
	{ header: 'Scenario', width: 24 },
	{ header: 'Test Step', width: 48 },
	{ header: 'Expected Result', width: 48 },
	{ header: 'Actual Result', width: 32 },
	{ header: 'Status', width: 16 },
	{ header: 'Tester Notes', width: 32 },
	{ header: 'Feature ID', width: 12 },
	{ header: 'Feature Owner', width: 22 },
]

const INITIAL_STATUS: TestStatus = 'Not Started'

export function testId(step: Step): string {
	return `GP-UAT-${step.id}`
}

/** The Markdown used in step text (bold, code, links), flattened for a cell. */
export function plainText(markdown: string): string {
	return markdown
		.replace(/\[([^\]]+)\]\(([^)]+)\)/g, '$1 ($2)')
		.replace(/\*\*([^*]+)\*\*/g, '$1')
		.replace(/`([^`]+)`/g, '$1')
}

export const SETUP_SHEET_NAME = 'Before you start'

export const SETUP_COLUMNS: SheetSpec['columns'] = [
	{ header: 'Section', width: 18 },
	{ header: 'Details', width: 110 },
]

const SETUP_POINTER = `Before this scenario, read the “${SETUP_SHEET_NAME}” tab.`

const labelled = (label: string, notes: Extract<StepExtra, { text: string }>[]) =>
	notes.map((note) => `${label}: ${plainText(note.text)}`)

/** Journey-level setup, one row per item, for the workbook's second tab. */
export function setupRows(journey: Journey): string[][] {
	const section = (name: string, items: string[]) => items.map((item) => [name, plainText(item)])
	return [
		...section('What you need', journey.prerequisites),
		...section('How to prepare', journey.preparation),
		...section('Test data', journey.testData ?? []),
	]
}

/** Warnings and preconditions come first, so they are read before the action. */
function stepCell(step: Step, scenario: Scenario, hasSetup: boolean): string {
	const notes = stepNotes(step)
	return [
		...(hasSetup && scenario.steps[0].id === step.id ? [SETUP_POINTER] : []),
		...labelled('WARNING', notes.warnings),
		...labelled('Before you act', notes.preconditions),
		plainText(step.instruction),
		...labelled('Tip', notes.tips),
		...notes.links.map((link) => `${link.label}: ${link.href}`),
	].join('\n\n')
}

function expectedCell(step: Step): string {
	const notes = stepNotes(step)
	return [
		plainText(step.expected),
		...labelled('Also check', notes.checks),
		...labelled('If something else happens', notes.troubleshooting),
	].join('\n\n')
}

/** Exactly one row per step; the scenario comes from where the step is nested. */
export function checklistRows(journey: Journey): string[][] {
	const hasSetup = setupRows(journey).length > 0
	return flattenSteps(journey).map(({ step, scenario }) => [
		testId(step),
		scenario.name,
		stepCell(step, scenario, hasSetup),
		expectedCell(step),
		'',
		INITIAL_STATUS,
		'',
		featureById(step.featureId ?? '')?.id ?? '',
		(step.featureId && ownerForFeature(step.featureId)?.team) || '',
	])
}

export function checklistFileName(journey: Journey): string {
	const slug = journey.name.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '')
	return `${slug}.uat-checklist.xlsx`
}

export function buildChecklist(journey: Journey): Uint8Array<ArrayBuffer> {
	if (!canDownload(journey)) {
		throw new Error(`${journey.id} is not Ready, so it has no checklist`)
	}
	const setup = setupRows(journey)
	return buildXlsx({
		...(setup.length ? { reference: { sheetName: SETUP_SHEET_NAME, columns: SETUP_COLUMNS, rows: setup } } : {}),
		sheetName: 'UAT Checklist',
		columns: CHECKLIST_COLUMNS,
		rows: checklistRows(journey),
		dropdown: {
			column: CHECKLIST_COLUMNS.findIndex((column) => column.header === 'Status'),
			options: TEST_STATUSES,
			highlights: { Pass: 'pass', Fail: 'fail', Blocked: 'blocked', 'Out of Scope': 'muted' },
		},
	})
}

/** Built in the browser and saved straight to the tester's device. Nothing is uploaded. */
export function downloadChecklist(journey: Journey): void {
	const url = URL.createObjectURL(new Blob([buildChecklist(journey)], { type: XLSX_MIME }))
	const link = document.createElement('a')
	link.href = url
	link.download = checklistFileName(journey)
	document.body.appendChild(link)
	link.click()
	link.remove()
	setTimeout(() => URL.revokeObjectURL(url), 0)
}
