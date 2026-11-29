/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/**
 * A deliberately small .xlsx writer supporting a single primary sheet with a
 * header row, text rows, column widths, a frozen header, an autofilter,
 * a dropdown column, and value-based highlighting for that column. An optional
 * plain reference sheet is also supported.
 *
 * This is purpose-built for our checklist exports, not a general-purpose
 * spreadsheet library.
 *
 * Excel rejects worksheets whose child elements are out of schema order, so
 * preserve the required ordering in sheetXml().
 */

export const XLSX_MIME = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'

export type HighlightTone = 'pass' | 'fail' | 'blocked' | 'muted'

const TONES: { tone: HighlightTone, text: string, fill: string }[] = [
	{ tone: 'pass', text: 'FF0A6636', fill: 'FFD9F2E0' },
	{ tone: 'fail', text: 'FF9C1C28', fill: 'FFF8D7DA' },
	{ tone: 'blocked', text: 'FF7A5C00', fill: 'FFFFF0C2' },
	{ tone: 'muted', text: 'FF5B6779', fill: 'FFE9ECEF' },
]

export interface SheetSpec {
	sheetName: string
	columns: { header: string, width: number }[]
	rows: string[][]
	dropdown: {
		/** Zero-based column index. */
		column: number
		options: readonly string[]
		highlights?: Record<string, HighlightTone>
	}
	/** A second, read-only-style tab. The main sheet stays first and open. */
	reference?: {
		sheetName: string
		columns: { header: string, width: number }[]
		rows: string[][]
	}
}

const CELL_LIMIT = 32767
const STYLE_HEADER = 1
const STYLE_BODY = 2

export function escapeXml(value: string): string {
	return value
		// Characters XML 1.0 cannot carry at all.
		// eslint-disable-next-line no-control-regex
		.replace(/[\u0000-\u0008\u000B\u000C\u000E-\u001F￾￿]/g, '')
		// Excel decodes "_x0041_" inside strings, so a literal one needs escaping.
		.replace(/_(?=x[0-9A-Fa-f]{4}_)/g, '_x005F_')
		.replace(/&/g, '&amp;')
		.replace(/</g, '&lt;')
		.replace(/>/g, '&gt;')
		.replace(/"/g, '&quot;')
}

export function columnName(index: number): string {
	let name = ''
	for (let n = index + 1; n > 0; n = Math.floor((n - 1) / 26)) {
		name = String.fromCharCode(65 + ((n - 1) % 26)) + name
	}
	return name
}

/** Cells are inline strings, so text starting with "=" is never run as a formula. */
function cell(column: number, row: number, value: string, style: number): string {
	const ref = `${columnName(column)}${row}`
	if (value === '') {
		return `<c r="${ref}" s="${style}"/>`
	}
	if (value.length > CELL_LIMIT) {
		throw new Error(`Cell ${ref} is longer than Excel allows`)
	}
	return `<c r="${ref}" s="${style}" t="inlineStr"><is><t xml:space="preserve">${escapeXml(value)}</t></is></c>`
}

function rowXml(values: string[], row: number, style: number): string {
	return `<row r="${row}">${values.map((value, column) => cell(column, row, value, style)).join('')}</row>`
}

const XML_HEAD = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>\n'
const NS_MAIN = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main'
const NS_REL = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships'

function sheetXml({ columns, rows, dropdown }: SheetSpec): string {
	const lastColumn = columnName(columns.length - 1)
	const lastRow = rows.length + 1
	const statusColumn = columnName(dropdown.column)
	const statusRange = `${statusColumn}2:${statusColumn}${lastRow}`

	const rules = Object.entries(dropdown.highlights ?? {})
		.map(([value, tone], i) => `<cfRule type="cellIs" dxfId="${TONES.findIndex((t) => t.tone === tone)}" priority="${i + 1}" operator="equal"><formula>"${escapeXml(value)}"</formula></cfRule>`)
		.join('')

	return XML_HEAD
		+ `<worksheet xmlns="${NS_MAIN}">`
		+ `<dimension ref="A1:${lastColumn}${lastRow}"/>`
		+ frozenHeader(true)
		+ '<sheetFormatPr defaultRowHeight="15"/>'
		+ `<cols>${columns.map((c, i) => `<col min="${i + 1}" max="${i + 1}" width="${c.width}" customWidth="1"/>`).join('')}</cols>`
		+ `<sheetData>${rowXml(columns.map((c) => c.header), 1, STYLE_HEADER)}${rows.map((values, i) => rowXml(values, i + 2, STYLE_BODY)).join('')}</sheetData>`
		+ `<autoFilter ref="A1:${lastColumn}${lastRow}"/>`
		+ (rules ? `<conditionalFormatting sqref="${statusRange}">${rules}</conditionalFormatting>` : '')
		+ '<dataValidations count="1">'
		+ `<dataValidation type="list" allowBlank="1" showInputMessage="1" showErrorMessage="1" errorTitle="Invalid status" error="Choose a status from the list." sqref="${statusRange}">`
		+ `<formula1>"${escapeXml(dropdown.options.join(','))}"</formula1>`
		+ '</dataValidation></dataValidations>'
		+ '<pageMargins left="0.5" right="0.5" top="0.75" bottom="0.75" header="0.3" footer="0.3"/>'
		+ '</worksheet>'
}

function frozenHeader(selected: boolean): string {
	return `<sheetViews><sheetView${selected ? ' tabSelected="1"' : ''} workbookViewId="0">`
		+ '<pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/>'
		+ '<selection pane="bottomLeft" activeCell="A2" sqref="A2"/>'
		+ '</sheetView></sheetViews>'
}

function referenceXml({ columns, rows }: NonNullable<SheetSpec['reference']>): string {
	return XML_HEAD
		+ `<worksheet xmlns="${NS_MAIN}">`
		+ `<dimension ref="A1:${columnName(columns.length - 1)}${rows.length + 1}"/>`
		+ frozenHeader(false)
		+ '<sheetFormatPr defaultRowHeight="15"/>'
		+ `<cols>${columns.map((c, i) => `<col min="${i + 1}" max="${i + 1}" width="${c.width}" customWidth="1"/>`).join('')}</cols>`
		+ `<sheetData>${rowXml(columns.map((c) => c.header), 1, STYLE_HEADER)}${rows.map((values, i) => rowXml(values, i + 2, STYLE_BODY)).join('')}</sheetData>`
		+ '<pageMargins left="0.5" right="0.5" top="0.75" bottom="0.75" header="0.3" footer="0.3"/>'
		+ '</worksheet>'
}

function stylesXml(): string {
	const solid = (argb: string) => `<fill><patternFill patternType="solid"><fgColor rgb="${argb}"/><bgColor indexed="64"/></patternFill></fill>`
	const dxfs = TONES.map(({ text, fill }) => `<dxf><font><color rgb="${text}"/></font><fill><patternFill patternType="solid"><bgColor rgb="${fill}"/></patternFill></fill></dxf>`).join('')
	const align = '<alignment vertical="top" wrapText="1"/>'

	return XML_HEAD
		+ `<styleSheet xmlns="${NS_MAIN}">`
		+ '<fonts count="2">'
		+ '<font><sz val="11"/><name val="Calibri"/><family val="2"/></font>'
		+ '<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/><family val="2"/></font>'
		+ '</fonts>'
		// The first two fills are reserved by Excel.
		+ `<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>${solid('FF0A6636')}</fills>`
		+ '<borders count="2"><border><left/><right/><top/><bottom/><diagonal/></border>'
		+ '<border><left style="thin"><color rgb="FFD6DDE3"/></left><right style="thin"><color rgb="FFD6DDE3"/></right><top style="thin"><color rgb="FFD6DDE3"/></top><bottom style="thin"><color rgb="FFD6DDE3"/></bottom><diagonal/></border>'
		+ '</borders>'
		+ '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
		+ '<cellXfs count="3">'
		+ '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
		+ `<xf numFmtId="49" fontId="1" fillId="2" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1">${align}</xf>`
		+ `<xf numFmtId="49" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyBorder="1" applyAlignment="1">${align}</xf>`
		+ '</cellXfs>'
		+ '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
		+ `<dxfs count="${TONES.length}">${dxfs}</dxfs>`
		+ '</styleSheet>'
}

/** The package parts, by path. */
export function xlsxParts(spec: SheetSpec): Record<string, string> {
	const { reference } = spec
	if ([spec.sheetName, ...(reference ? [reference.sheetName] : [])].some((name) => !/^[^\\/?*[\]:]{1,31}$/.test(name))) {
		throw new Error('Invalid sheet name')
	}
	if (reference && (reference.sheetName.toLowerCase() === spec.sheetName.toLowerCase()
		|| reference.rows.length === 0 || reference.rows.some((row) => row.length !== reference.columns.length))) {
		throw new Error('Invalid reference sheet')
	}
	if (spec.rows.length === 0) {
		throw new Error('Refusing to create an empty workbook')
	}
	if (spec.rows.some((row) => row.length !== spec.columns.length)) {
		throw new Error('Every row needs one value per column')
	}
	// A list typed into the validation itself is comma-separated and capped at 255 characters.
	if (spec.dropdown.options.some((o) => /[,"]/.test(o)) || spec.dropdown.options.join(',').length > 255) {
		throw new Error('Unsupported dropdown options')
	}

	const sheet = escapeXml(spec.sheetName)
	const quotedSheet = escapeXml(`'${spec.sheetName.replace(/'/g, "''")}'`)
	const filterRange = `$A$1:$${columnName(spec.columns.length - 1)}$${spec.rows.length + 1}`
	const type = 'application/vnd.openxmlformats-officedocument.spreadsheetml'

	return {
		'[Content_Types].xml': XML_HEAD
			+ '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
			+ '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
			+ '<Default Extension="xml" ContentType="application/xml"/>'
			+ `<Override PartName="/xl/workbook.xml" ContentType="${type}.sheet.main+xml"/>`
			+ `<Override PartName="/xl/worksheets/sheet1.xml" ContentType="${type}.worksheet+xml"/>`
			+ (reference ? `<Override PartName="/xl/worksheets/sheet2.xml" ContentType="${type}.worksheet+xml"/>` : '')
			+ `<Override PartName="/xl/styles.xml" ContentType="${type}.styles+xml"/>`
			+ '</Types>',
		'_rels/.rels': XML_HEAD
			+ '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
			+ `<Relationship Id="rId1" Type="${NS_REL}/officeDocument" Target="xl/workbook.xml"/>`
			+ '</Relationships>',
		'xl/workbook.xml': XML_HEAD
			+ `<workbook xmlns="${NS_MAIN}" xmlns:r="${NS_REL}">`
			+ '<bookViews><workbookView/></bookViews>'
			+ `<sheets><sheet name="${sheet}" sheetId="1" r:id="rId1"/>`
			+ (reference ? `<sheet name="${escapeXml(reference.sheetName)}" sheetId="2" r:id="rId3"/>` : '')
			+ '</sheets>'
			+ `<definedNames><definedName name="_xlnm._FilterDatabase" localSheetId="0" hidden="1">${quotedSheet}!${filterRange}</definedName></definedNames>`
			+ '</workbook>',
		'xl/_rels/workbook.xml.rels': XML_HEAD
			+ '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
			+ `<Relationship Id="rId1" Type="${NS_REL}/worksheet" Target="worksheets/sheet1.xml"/>`
			+ `<Relationship Id="rId2" Type="${NS_REL}/styles" Target="styles.xml"/>`
			+ (reference ? `<Relationship Id="rId3" Type="${NS_REL}/worksheet" Target="worksheets/sheet2.xml"/>` : '')
			+ '</Relationships>',
		'xl/styles.xml': stylesXml(),
		'xl/worksheets/sheet1.xml': sheetXml(spec),
		...(reference ? { 'xl/worksheets/sheet2.xml': referenceXml(reference) } : {}),
	}
}

const CRC_TABLE = Array.from({ length: 256 }, (_, n) => {
	let c = n
	for (let k = 0; k < 8; k++) {
		c = c & 1 ? 0xEDB88320 ^ (c >>> 1) : c >>> 1
	}
	return c >>> 0
})

export function crc32(bytes: Uint8Array): number {
	let crc = 0xFFFFFFFF
	for (const byte of bytes) {
		crc = CRC_TABLE[(crc ^ byte) & 0xFF] ^ (crc >>> 8)
	}
	return (crc ^ 0xFFFFFFFF) >>> 0
}

/** Little-endian record from [byteLength, value] pairs. */
function record(fields: [2 | 4, number][]): Uint8Array {
	const out = new Uint8Array(fields.reduce((total, [size]) => total + size, 0))
	const view = new DataView(out.buffer)
	let offset = 0
	for (const [size, value] of fields) {
		if (size === 2) {
			view.setUint16(offset, value, true)
		} else {
			view.setUint32(offset, value, true)
		}
		offset += size
	}
	return out
}

function concat(chunks: Uint8Array[]): Uint8Array<ArrayBuffer> {
	const out = new Uint8Array(chunks.reduce((total, chunk) => total + chunk.length, 0))
	let offset = 0
	for (const chunk of chunks) {
		out.set(chunk, offset)
		offset += chunk.length
	}
	return out
}

/** A ZIP with "stored" (uncompressed) entries and a fixed timestamp, so output is deterministic. */
export function zipStored(files: Record<string, string>): Uint8Array<ArrayBuffer> {
	const encoder = new TextEncoder()
	const DOS_TIME = 0
	const DOS_DATE = (1 << 5) | 1 // 1980-01-01
	const UTF8_NAMES = 0x0800
	const local: Uint8Array[] = []
	const central: Uint8Array[] = []
	let offset = 0

	for (const [path, content] of Object.entries(files)) {
		const name = encoder.encode(path)
		const data = encoder.encode(content)
		// version needed, flags, method, time, date, crc, size, size, name length, extra length
		const common: [2 | 4, number][] = [[2, 20], [2, UTF8_NAMES], [2, 0], [2, DOS_TIME], [2, DOS_DATE], [4, crc32(data)], [4, data.length], [4, data.length], [2, name.length], [2, 0]]
		const header = concat([record([[4, 0x04034B50], ...common]), name])
		local.push(header, data)
		central.push(concat([record([[4, 0x02014B50], [2, 20], ...common, [2, 0], [2, 0], [2, 0], [4, 0], [4, offset]]), name]))
		offset += header.length + data.length
	}

	const directory = concat(central)
	const count = central.length
	const end = record([[4, 0x06054B50], [2, 0], [2, 0], [2, count], [2, count], [4, directory.length], [4, offset], [2, 0]])
	return concat([...local, directory, end])
}

export function buildXlsx(spec: SheetSpec): Uint8Array<ArrayBuffer> {
	return zipStored(xlsxParts(spec))
}
