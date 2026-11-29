/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

export interface GuideSection {
	id: string
	/** Set for the sequential steps ("1. Choose a journey"); absent for reference sections. */
	number?: string
	title: string
	body: string
}

/** Splits the authored guide at its level-two headings. The text itself is not changed. */
export function guideSections(markdown: string): GuideSection[] {
	return markdown.split(/^## +/m).slice(1).map((chunk) => {
		const [heading, ...rest] = chunk.split('\n')
		const [, number, title] = heading.trim().match(/^(?:(\d+)\.\s+)?(.*)$/)!
		return {
			id: heading.trim().toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, ''),
			number,
			title,
			body: rest.join('\n').trim(),
		}
	})
}
