/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Journey } from '../../uat/types'

import { crc32 as nodeCrc32 } from 'node:zlib'
import { describe, expect, it } from 'vitest'

import { flattenSteps, journeys } from '../../uat/content'
import { buildChecklist, checklistFileName, checklistRows, plainText, SETUP_SHEET_NAME } from '../../uat/lib/checklist'
import { buildXlsx, columnName, escapeXml } from '../../uat/lib/xlsx'
import { readyCopy } from './fixtures'

/** Reads the package back through its central directory, checking every CRC with Node's own CRC-32. */
function unzip(bytes: Uint8Array): Record<string, string> {
	const view = new DataView(bytes.buffer, bytes.byteOffset, bytes.byteLength)
	const decoder = new TextDecoder()
	const end = bytes.length - 22
	expect(view.getUint32(end, true)).toBe(0x06054B50)
	const files: Record<string, string> = {}
	let at = view.getUint32(end + 16, true)
	for (let i = 0; i < view.getUint16(end + 10, true); i++) {
		expect(view.getUint32(at, true)).toBe(0x02014B50)
		const crc = view.getUint32(at + 16, true)
		const size = view.getUint32(at + 24, true)
		const nameLength = view.getUint16(at + 28, true)
		const local = view.getUint32(at + 42, true)
		const name = decoder.decode(bytes.subarray(at + 46, at + 46 + nameLength))
		expect(view.getUint32(local, true)).toBe(0x04034B50)
		const start = local + 30 + view.getUint16(local + 26, true) + view.getUint16(local + 28, true)
		const data = bytes.slice(start, start + size)
		expect(nodeCrc32(data)).toBe(crc)
		files[name] = decoder.decode(data)
		at += 46 + nameLength
	}
	return files
}

const sheetOf = (journey: Journey) => unzip(buildChecklist(journey))['xl/worksheets/sheet1.xml']
const unescape = (text: string) => text.replace(/&lt;/g, '<').replace(/&gt;/g, '>').replace(/&quot;/g, '"').replace(/&amp;/g, '&')
function cells(sheet: string, row: number): string[] {
	const xml = sheet.match(new RegExp(`<row r="${row}">(.*?)</row>`, 's'))?.[1] ?? ''
	return [...xml.matchAll(/<c [^>]*?(?:\/>|>(.*?)<\/c>)/gs)].map((match) => unescape(match[1]?.replace(/<[^>]+>/g, '') ?? ''))
}

describe('Excel checklist', () => {
	const journey = readyCopy()
	const steps = flattenSteps(journey)

	it('is a complete OOXML package', () => {
		expect(Object.keys(unzip(buildChecklist(journey))).sort()).toEqual([
			'[Content_Types].xml',
			'_rels/.rels',
			'xl/_rels/workbook.xml.rels',
			'xl/styles.xml',
			'xl/workbook.xml',
			'xl/worksheets/sheet1.xml',
			'xl/worksheets/sheet2.xml',
		])
	})

	it('puts journey setup on a second tab and leaves the checklist as the first, selected one', () => {
		const files = unzip(buildChecklist(journey))
		const names = [...files['xl/workbook.xml'].matchAll(/<sheet name="([^"]+)"/g)].map((match) => unescape(match[1]))
		expect(names).toEqual(['UAT Checklist', SETUP_SHEET_NAME])
		expect(files['[Content_Types].xml']).toContain('/xl/worksheets/sheet2.xml')
		expect(files['xl/_rels/workbook.xml.rels']).toContain('worksheets/sheet2.xml')
		expect(files['xl/worksheets/sheet1.xml']).toContain('tabSelected="1"')
		expect(files['xl/worksheets/sheet2.xml']).not.toContain('tabSelected="1"')
		expect(cells(files['xl/worksheets/sheet2.xml'], 1)).toEqual(['Section', 'Details'])
	})

	it('omits the second tab, and the pointer to it, when a journey has no setup', () => {
		const bare: Journey = { ...journey, prerequisites: [], preparation: [], testData: undefined }
		const files = unzip(buildChecklist(bare))
		expect(files['xl/worksheets/sheet2.xml']).toBeUndefined()
		expect(files['xl/worksheets/sheet1.xml']).not.toContain(SETUP_SHEET_NAME)
	})

	it('loses no setup item, step note or link, for any journey with steps', () => {
		let covered = 0
		for (const shipped of journeys.filter((j) => j.scenarios.some((s) => s.steps.length))) {
			const copy = readyCopy(shipped.id)
			const files = unzip(buildChecklist(copy))
			const main = unescape(files['xl/worksheets/sheet1.xml'])
			const setup = unescape(files['xl/worksheets/sheet2.xml'] ?? '')
			for (const item of [...copy.prerequisites, ...copy.preparation, ...copy.testData ?? []]) {
				expect(setup, `${copy.id}: ${item}`).toContain(plainText(item))
			}
			const rows = checklistRows(copy)
			for (const [index, { step }] of flattenSteps(copy).entries()) {
				const row = `${rows[index][2]}\n${rows[index][3]}`
				for (const extra of step.extras ?? []) {
					const value = 'text' in extra ? plainText(extra.text) : extra.kind === 'link' ? extra.href : undefined
					if (value !== undefined) {
						expect(row, step.id).toContain(value)
						covered++
					}
				}
				// A cell longer than Excel's limit would be cut off or rejected.
				expect(rows[index][2].length, step.id).toBeLessThanOrEqual(32767)
				expect(rows[index][3].length, step.id).toBeLessThanOrEqual(32767)
			}
			expect(main).toContain('GP-UAT-')
		}
		expect(covered).toBeGreaterThan(0)
	})

	it('puts the J-05 payment stop rules where the tester will read them', () => {
		const copy = readyCopy('J-05')
		const files = unzip(buildChecklist(copy))
		const setup = unescape(files['xl/worksheets/sheet2.xml'])
		for (const rule of ['Do not start another payment', 'Payment confirmed', 'whose owners have agreed to participate', 'real money', 'stop the scenario and tell the coordinator']) {
			expect(setup).toContain(rule)
		}
		const send = checklistRows(copy).find((row) => row[0] === 'GP-UAT-J05-02')!
		expect(send[2].indexOf('WARNING: ')).toBeGreaterThanOrEqual(0)
		expect(send[2].indexOf('Do not start another payment')).toBeLessThan(send[2].indexOf('Select Continue once.'))
	})

	it('has the nine columns in order', () => {
		expect(cells(sheetOf(journey), 1)).toEqual(['Test ID', 'Scenario', 'Test Step', 'Expected Result', 'Actual Result', 'Status', 'Tester Notes', 'Feature ID', 'Feature Owner'])
	})

	it('has exactly one row per step', () => {
		expect(sheetOf(journey).match(/<row /g)).toHaveLength(steps.length + 1)
	})

	it('fills rows from the canonical content and leaves tester columns blank', () => {
		expect(cells(sheetOf(journey), 2)).toEqual([
			'GP-UAT-J01-01',
			steps[0].scenario.name,
			`Before this scenario, read the “${SETUP_SHEET_NAME}” tab.\n\n${plainText(steps[0].step.instruction)}`,
			plainText(steps[0].step.expected),
			'',
			'Not Started',
			'',
			'F-07',
			'Bruno — GoPaperless application (payments, credits, sponsorship, recovery, public workflow, operations)',
		])
	})

	it('offers exactly the five statuses as a dropdown on the Status column', () => {
		const sheet = sheetOf(journey)
		expect(sheet).toContain(`sqref="F2:F${steps.length + 1}"`)
		expect(sheet).toContain('<dataValidation type="list"')
		expect(sheet).toContain('<formula1>"Not Started,Pass,Fail,Blocked,Out of Scope"</formula1>')
	})

	it('freezes the header, filters it and highlights results', () => {
		const sheet = sheetOf(journey)
		expect(sheet).toContain('<pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/>')
		expect(sheet).toContain(`<autoFilter ref="A1:I${steps.length + 1}"/>`)
		expect(sheet.match(/<cfRule /g)).toHaveLength(4)
	})

	it('writes worksheet children in schema order', () => {
		const sheet = sheetOf(journey)
		const order = ['dimension', 'sheetViews', 'sheetFormatPr', 'cols', 'sheetData', 'autoFilter', 'conditionalFormatting', 'dataValidations', 'pageMargins']
		const positions = order.map((tag) => sheet.search(new RegExp(`<${tag}[ >/]`)))
		expect(positions.every((p) => p >= 0)).toBe(true)
		expect(positions).toEqual([...positions].sort((a, b) => a - b))
	})

	it('escapes markup, control characters, escape-lookalikes and formula-like text', () => {
		const hostile = '=1+1 <b>&"x"</b> _x0041_ \u0007end'
		const copy: Journey = { ...journey, scenarios: [{ ...journey.scenarios[0], name: hostile, steps: [journey.scenarios[0].steps[0]] }] }
		const sheet = sheetOf(copy)
		expect(sheet).toContain('=1+1 &lt;b&gt;&amp;&quot;x&quot;&lt;/b&gt; _x005F_x0041_ end')
		expect(sheet).not.toContain('\u0007')
		expect(sheet).not.toContain('<f>')
		expect(escapeXml('line one\nline two')).toBe('line one\nline two')
	})

	it('flattens Markdown for cells', () => {
		expect(plainText('Choose **Send** in `Files` ([help](https://example.org))')).toBe('Choose Send in Files (help (https://example.org))')
	})

	it('refuses Draft, Planned and empty workbooks', () => {
		for (const shipped of journeys.filter((j) => j.status !== 'ready')) {
			expect(() => buildChecklist(shipped)).toThrow(/not Ready/)
		}
		expect(() => buildXlsx({ sheetName: 'x', columns: [{ header: 'a', width: 5 }], rows: [], dropdown: { column: 0, options: ['a'] } })).toThrow(/empty/)
		expect(() => buildChecklist(readyCopy('J-17'))).toThrow()
	})

	it('is deterministic and names the file from the journey', () => {
		expect(buildChecklist(journey)).toEqual(buildChecklist(journey))
		expect(checklistFileName(journey)).toBe('create-a-document-and-request-signatures.uat-checklist.xlsx')
		expect(columnName(0)).toBe('A')
		expect(columnName(26)).toBe('AA')
		expect(checklistRows(journey)).toHaveLength(steps.length)
	})
})
