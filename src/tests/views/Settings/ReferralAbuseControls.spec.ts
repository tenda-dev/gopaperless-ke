/*
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { beforeAll, beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'

const axiosGetMock = vi.fn()
const axiosPostMock = vi.fn()
const confirmPasswordMock = vi.fn()
const showErrorMock = vi.fn()
const showSuccessMock = vi.fn()

vi.mock('@nextcloud/axios', () => ({
	default: {
		get: (...args: unknown[]) => axiosGetMock(...args),
		post: (...args: unknown[]) => axiosPostMock(...args),
	},
}))
vi.mock('@nextcloud/router', () => ({ generateOcsUrl: (path: string) => path }))
vi.mock('@nextcloud/password-confirmation', () => ({ confirmPassword: () => confirmPasswordMock() }))
vi.mock('@nextcloud/dialogs', () => ({
	showError: (...args: unknown[]) => showErrorMock(...args),
	showSuccess: (...args: unknown[]) => showSuccessMock(...args),
}))
vi.mock('@nextcloud/l10n', () => globalThis.mockNextcloudL10n())

const ENDPOINT = 'apps/libresign/api/v1/admin/referral-policy'
const UNLIMITED = { dailyInvitationAttempts: null, dailyHandoffs: null, dailyRewardableInvitations: null, campaignRewardBudget: null }
let Component: unknown

beforeAll(async () => {
	;({ default: Component } = await import('../../../views/Settings/ReferralAbuseControls.vue'))
})

function reply(policy: Record<string, number | null>) {
	return { data: { ocs: { data: { policy } } } }
}

async function mountWith(policy: Record<string, number | null> = UNLIMITED) {
	axiosGetMock.mockResolvedValue(reply(policy))
	const wrapper = mount(Component as never, {
		global: {
			stubs: {
				NcSettingsSection: { template: '<section><slot /></section>' },
				NcCheckboxRadioSwitch: { template: '<div class="switch-stub"><slot /></div>' },
			},
		},
	})
	await flushPromises()
	return wrapper
}

describe('ReferralAbuseControls', () => {
	beforeEach(() => {
		axiosGetMock.mockReset()
		axiosPostMock.mockReset()
		confirmPasswordMock.mockReset()
		confirmPasswordMock.mockResolvedValue(undefined)
		showErrorMock.mockReset()
		showSuccessMock.mockReset()
	})

	it('loads the stored policy from the admin endpoint and shows every control as "No limit" by default', async () => {
		const wrapper = await mountWith()
		expect(axiosGetMock).toHaveBeenCalledWith(ENDPOINT)
		expect(wrapper.findAll('[data-test^="row-"]')).toHaveLength(4)
		expect(wrapper.text()).toContain('No limit')
		expect(wrapper.find('input[type="number"]').exists()).toBe(false)
		expect((wrapper.vm as never as { changes: string[] }).changes).toEqual([])
	})

	it('labels each setting and explains what it counts and what happens at the limit', async () => {
		const text = (await mountWith()).text()
		for (const label of ['Daily invitation attempts per inviter', 'Daily email hand-offs per inviter', 'Daily rewardable invitations per inviter', 'Campaign reward budget']) {
			expect(text).toContain(label)
		}
		expect(text).toContain('including ones whose email then fails')
		expect(text).toContain('No limit means the control is not enforced'.replace('No limit', '"No limit"'))
		expect(text).toContain('0 is a real limit')
	})

	it('shows stored values and starts a new limit empty rather than inventing a number', async () => {
		const wrapper = await mountWith({ ...UNLIMITED, dailyHandoffs: 5 })
		const vm = wrapper.vm as never as { draft: Record<string, { limited: boolean, value: number | null }>, toggleLimited: (k: string, v: boolean) => void, hasErrors: boolean }
		expect(vm.draft.dailyHandoffs).toEqual({ limited: true, value: 5 })
		vm.toggleLimited('dailyInvitationAttempts', true)
		expect(vm.draft.dailyInvitationAttempts.value).toBeNull()
		expect(vm.hasErrors).toBe(true)
	})

	it('summarises pending changes and Discard restores the stored values', async () => {
		const wrapper = await mountWith({ ...UNLIMITED, dailyHandoffs: 5 })
		const vm = wrapper.vm as never as { setValue: (k: string, v: number) => void, toggleLimited: (k: string, v: boolean) => void, changes: string[], discard: () => void, draft: Record<string, { limited: boolean, value: number | null }> }
		vm.setValue('dailyHandoffs', 8)
		vm.toggleLimited('campaignRewardBudget', true)
		vm.setValue('campaignRewardBudget', 100)
		expect(vm.changes).toEqual([
			'Daily email hand-offs per inviter: 5 → 8',
			'Campaign reward budget: No limit → 100',
		])
		await flushPromises()
		expect(wrapper.find('.gp-unsaved').exists()).toBe(true)
		vm.discard()
		expect(vm.changes).toEqual([])
		expect(vm.draft.dailyHandoffs.value).toBe(5)
		expect(vm.draft.campaignRewardBudget.limited).toBe(false)
	})

	it.each([[-1], [1.5], [1000001]])('refuses to save the invalid value %s', async bad => {
		const wrapper = await mountWith()
		const vm = wrapper.vm as never as { toggleLimited: (k: string, v: boolean) => void, setValue: (k: string, v: number) => void, hasErrors: boolean, save: () => Promise<void> }
		vm.toggleLimited('dailyHandoffs', true)
		vm.setValue('dailyHandoffs', bad)
		expect(vm.hasErrors).toBe(true)
		await vm.save()
		expect(axiosPostMock).not.toHaveBeenCalled()
	})

	it('accepts 0 as a real limit', async () => {
		const wrapper = await mountWith()
		const vm = wrapper.vm as never as { toggleLimited: (k: string, v: boolean) => void, setValue: (k: string, v: number) => void, hasErrors: boolean }
		vm.toggleLimited('dailyRewardableInvitations', true)
		vm.setValue('dailyRewardableInvitations', 0)
		expect(vm.hasErrors).toBe(false)
	})

	it('saves the whole policy after a password confirmation, sending null for "No limit", and shows what the server stored', async () => {
		const wrapper = await mountWith()
		const vm = wrapper.vm as never as { toggleLimited: (k: string, v: boolean) => void, setValue: (k: string, v: number) => void, save: () => Promise<void>, saved: Record<string, number | null> }
		vm.toggleLimited('dailyInvitationAttempts', true)
		vm.setValue('dailyInvitationAttempts', 20)
		axiosPostMock.mockResolvedValue(reply({ ...UNLIMITED, dailyInvitationAttempts: 20 }))

		await vm.save()

		expect(confirmPasswordMock).toHaveBeenCalledOnce()
		expect(axiosPostMock).toHaveBeenCalledWith(ENDPOINT, { policy: { dailyInvitationAttempts: 20, dailyHandoffs: null, dailyRewardableInvitations: null, campaignRewardBudget: null } })
		expect(vm.saved.dailyInvitationAttempts).toBe(20)
		expect(showSuccessMock).toHaveBeenCalled()
	})

	it('keeps the draft and reports the server message when saving is refused, and does nothing if the password prompt is cancelled', async () => {
		const wrapper = await mountWith()
		const vm = wrapper.vm as never as { toggleLimited: (k: string, v: boolean) => void, setValue: (k: string, v: number) => void, save: () => Promise<void>, draft: Record<string, { value: number | null }>, saved: Record<string, number | null> }
		vm.toggleLimited('dailyHandoffs', true)
		vm.setValue('dailyHandoffs', 3)

		confirmPasswordMock.mockRejectedValueOnce(new Error('cancelled'))
		await vm.save()
		expect(axiosPostMock).not.toHaveBeenCalled()

		axiosPostMock.mockRejectedValueOnce({ response: { data: { ocs: { data: { message: 'dailyHandoffs must be ...' } } } } })
		await vm.save()
		expect(showErrorMock).toHaveBeenLastCalledWith('dailyHandoffs must be ...')
		expect(vm.draft.dailyHandoffs.value).toBe(3)
		expect(vm.saved.dailyHandoffs).toBeNull()
	})

	it('disables saving when the stored limits could not be loaded', async () => {
		axiosGetMock.mockRejectedValue(new Error('network'))
		const wrapper = mount(Component as never, { global: { stubs: { NcSettingsSection: { template: '<section><slot /></section>' }, NcCheckboxRadioSwitch: { template: '<div><slot /></div>' } } } })
		await flushPromises()
		const vm = wrapper.vm as never as { loadFailed: boolean, save: () => Promise<void> }
		expect(vm.loadFailed).toBe(true)
		expect(wrapper.find('[data-test="load-failed"]').exists()).toBe(true)
		await vm.save()
		expect(axiosPostMock).not.toHaveBeenCalled()
	})
})
