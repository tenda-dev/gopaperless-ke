/**
 * SPDX-FileCopyrightText: 2026 Tenda World
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { flushPromises } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

const post = vi.hoisted(() => vi.fn())
vi.mock('@nextcloud/axios', () => ({ default: { post } }))
vi.mock('@nextcloud/router', () => ({ generateUrl: (path: string) => path }))

const SECURYSIGN = 'https://securysign.example'

describe('Identity check after sign-in (SecurySign SIDV)', () => {
	let assign: ReturnType<typeof vi.spyOn>
	let reload: ReturnType<typeof vi.fn>

	const frame = () => document.querySelector<HTMLIFrameElement>('iframe.gp-sidv')
	const from = (data: unknown, origin = SECURYSIGN, source: unknown = frame()?.contentWindow) =>
		window.dispatchEvent(new MessageEvent('message', { data, origin, source: source as Window }))

	beforeEach(() => {
		vi.resetModules()
		post.mockReset()
		post.mockResolvedValue({ data: { verified: true } })
		vi.spyOn(document, 'visibilityState', 'get').mockReturnValue('visible')
		assign = vi.spyOn(window.location, 'assign').mockImplementation(() => {})
		reload = vi.fn()
		vi.spyOn(window, 'location', 'get').mockReturnValue({ ...window.location, assign, reload } as Location)
		document.body.innerHTML = `<div class="gp-passkey" data-return-to="/apps/libresign/" data-logout-url="/logout?requesttoken=t"
			data-frame-url="${SECURYSIGN}/#/id-frame?t=one"></div>`
	})

	afterEach(() => {
		vi.restoreAllMocks()
		document.body.innerHTML = ''
	})

	it('frames the link the server made, with the passkey prompt allowed', async () => {
		await import('./passkey.ts')
		expect(frame()?.getAttribute('src')).toBe(`${SECURYSIGN}/#/id-frame?t=one`)
		expect(frame()?.getAttribute('allow')).toBe('publickey-credentials-get *')
	})

	it('takes its height from the frame', async () => {
		await import('./passkey.ts')
		from({ type: 'SIDV_RESIZE', height: 512.4 })
		expect(frame()?.style.height).toBe('513px')
	})

	it('ignores messages from any other origin or window', async () => {
		await import('./passkey.ts')
		from({ type: 'SIDV_RESULT', signedIn: true }, 'https://evil.example')
		from({ type: 'SIDV_RESULT', signedIn: true }, SECURYSIGN, window)
		from({ type: 'SIDV_CANCEL' }, 'https://evil.example')
		await flushPromises()
		expect(post).not.toHaveBeenCalled()
		expect(assign).not.toHaveBeenCalled()
	})

	it('opens GoPaperless once the server confirms the check', async () => {
		await import('./passkey.ts')
		from({ type: 'SIDV_RESULT', signedIn: true, requestId: 'req_1' })
		await flushPromises()
		expect(post).toHaveBeenCalledWith('/apps/libresign/securysign/passkey/confirm')
		expect(assign).toHaveBeenCalledWith('/apps/libresign/')
	})

	it('starts a new check when the server does not confirm it', async () => {
		post.mockRejectedValue(Object.assign(new Error('403'), { response: { status: 403 } }))
		await import('./passkey.ts')
		from({ type: 'SIDV_RESULT', signedIn: true })
		await flushPromises()
		expect(assign).not.toHaveBeenCalled()
		expect(reload).toHaveBeenCalled()
	})

	it('signs out when the person cancels in the frame', async () => {
		await import('./passkey.ts')
		from({ type: 'SIDV_CANCEL' })
		expect(assign).toHaveBeenCalledWith('/logout?requesttoken=t')
	})

	it('waits until a background tab is seen before framing the check', async () => {
		const visibility = vi.spyOn(document, 'visibilityState', 'get').mockReturnValue('hidden')
		await import('./passkey.ts')
		expect(frame()).toBeNull()
		visibility.mockReturnValue('visible')
		document.dispatchEvent(new Event('visibilitychange'))
		expect(frame()).not.toBeNull()
	})
})
