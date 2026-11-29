/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/**
 * Triggers the celebration confetti using the same js-confetti package as the
 * signing celebration in src/views/Validation.vue. The package is loaded lazily
 * so it remains outside the UAT chunk until needed. Any loading or rendering
 * errors are swallowed because confetti is purely cosmetic and must never
 * interfere with journey completion or result in an unhandled rejection.
 */
export async function fireConfetti(): Promise<void> {
	try {
		const { default: JSConfetti } = await import('js-confetti')
		new JSConfetti().addConfetti()
	} catch {
		// Confetti is cosmetic; ignore load/render failures.
	}
}
