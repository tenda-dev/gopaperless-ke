/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Step, StepExtra } from '../types'

type TextExtra = Extract<StepExtra, { text: string }>

/**
 * Some authored checkpoints are conditions to meet before acting. The content
 * model has no separate kind for them, so they are recognised by their opening
 * words. catalogue.spec.ts pins which steps match, so a rewording cannot move
 * one silently.
 */
export function isPrecondition(text: string): boolean {
	return /^(before starting|administrator only|this scenario is conditional)/i.test(text)
}

/**
 * A step's notes, grouped by when the tester needs them. The guided view and the
 * workbook both use this, so they cannot disagree.
 */
export function stepNotes(step: Step) {
	const extras = step.extras ?? []
	const text = extras.filter((extra): extra is TextExtra => 'text' in extra)
	const of = (kind: TextExtra['kind']) => text.filter((extra) => extra.kind === kind)
	return {
		warnings: of('warning'),
		preconditions: of('checkpoint').filter((extra) => isPrecondition(extra.text)),
		checks: of('checkpoint').filter((extra) => !isPrecondition(extra.text)),
		troubleshooting: of('troubleshooting'),
		tips: of('tip'),
		links: extras.filter((extra): extra is Extract<StepExtra, { kind: 'link' }> => extra.kind === 'link'),
		screenshots: extras.filter((extra): extra is Extract<StepExtra, { kind: 'screenshot' }> => extra.kind === 'screenshot'),
	}
}
