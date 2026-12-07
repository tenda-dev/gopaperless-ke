/**
 * SPDX-FileCopyrightText: 2026 Tenda World
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

// SecurySign's identity check (SIDV) in a frame, per its spec
// (design.tendaworld.com/spec?frame=sidv). The frame opens the passkey prompt by
// itself and sizes itself; the page only listens. SIDV_RESULT only says the check
// finished: the server reads SecurySign's answer before anything happens.

export type IdentityOutcome = 'signedIn' | 'failed' | 'cancelled'

/** Frame `frameUrl` into `holder`; `done` gets the outcome once. Returns a remover. */
export function mountIdentityFrame(holder: HTMLElement, frameUrl: string, done: (outcome: IdentityOutcome) => void, onReady?: () => void): () => void {
	const origin = new URL(frameUrl).origin
	const frame = document.createElement('iframe')
	frame.className = 'gp-sidv'
	frame.title = 'Secure Identity Verification'
	frame.allow = 'publickey-credentials-get *'
	frame.src = frameUrl

	const listen = (event: MessageEvent) => {
		if (event.origin !== origin || event.source !== frame.contentWindow) {
			return
		}
		const message = (event.data ?? {}) as { type?: string, height?: number, signedIn?: boolean }
		if (message.type === 'SIDV_READY') {
			onReady?.()
		} else if (message.type === 'SIDV_RESIZE' && typeof message.height === 'number') {
			frame.style.height = `${Math.ceil(message.height)}px`
		} else if (message.type === 'SIDV_RESULT') {
			done(message.signedIn ? 'signedIn' : 'failed')
		} else if (message.type === 'SIDV_CANCEL') {
			done('cancelled')
		}
	}
	window.addEventListener('message', listen)
	holder.append(frame)
	return () => {
		window.removeEventListener('message', listen)
		frame.remove()
	}
}
