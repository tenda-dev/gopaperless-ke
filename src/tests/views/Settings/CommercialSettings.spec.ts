/*
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { beforeAll, beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'

const axiosPostMock = vi.fn()
const confirmPasswordMock = vi.fn()
const loadStateMock = vi.fn()
const showErrorMock = vi.fn()
const showSuccessMock = vi.fn()

vi.mock('@nextcloud/axios', () => ({ default: { post: (...args: unknown[]) => axiosPostMock(...args) } }))
vi.mock('@nextcloud/router', () => ({ generateOcsUrl: (path: string) => path }))
vi.mock('@nextcloud/password-confirmation', () => ({ confirmPassword: () => confirmPasswordMock() }))
vi.mock('@nextcloud/dialogs', () => ({
	showError: (...args: unknown[]) => showErrorMock(...args),
	showSuccess: (...args: unknown[]) => showSuccessMock(...args),
}))
vi.mock('@nextcloud/initial-state', () => ({
	loadState: (...args: unknown[]) => loadStateMock(...args),
}))
vi.mock('@nextcloud/l10n', () => globalThis.mockNextcloudL10n())

const ENDPOINT = 'apps/libresign/api/v1/admin/campaigns/config'
const PRICING_ENDPOINT = 'apps/libresign/api/v1/admin/pricing/authority'
const CREDIT_OFFER_ENDPOINT = 'apps/libresign/api/v1/admin/pricing/credit-offer'
let Component: unknown

beforeAll(async () => {
	;({ default: Component } = await import('../../../views/Settings/CommercialSettings.vue'))
})

function mountWith(state: Record<string, unknown>) {
	loadStateMock.mockImplementation((_app: string, key: string, fallback: unknown) => key in state ? state[key] : fallback)
	return mount(Component as never, {
		global: {
			stubs: {
				NcSettingsSection: { template: '<section><slot /></section>' },
				NcCheckboxRadioSwitch: { template: '<div class="switch-stub"><slot /></div>' },
				NcDialog: { props: ['name'], template: '<div role="dialog"><slot /></div>' },
				NcButton: { template: '<button><slot /></button>' },
			},
		},
	})
}

describe('CommercialSettings', () => {
	beforeEach(() => {
		axiosPostMock.mockReset()
		axiosPostMock.mockResolvedValue({ data: { ocs: { data: {} } } })
		confirmPasswordMock.mockReset()
		confirmPasswordMock.mockResolvedValue(undefined)
		showErrorMock.mockReset()
		showSuccessMock.mockReset()
	})

	describe('initial state', () => {
		it('defaults both to off', () => {
			const vm = mountWith({}).vm as any
			expect(vm.campaignsEnabled).toBe(false)
			expect(vm.pricingEngineAuthoritative).toBe(false)
		})

		it('reads the raw administrator switch, not effective access', () => {
			// `campaigns_enabled` is what the main app gets (switch AND manager);
			// this page must never read it as the administrator setting.
			const vm = mountWith({ campaigns_enabled: true }).vm as any
			expect(vm.campaignsEnabled).toBe(false)
			expect((mountWith({ campaigns_admin_enabled: true }).vm as any).campaignsEnabled).toBe(true)
		})

		it('shows the real persisted pricing authority', () => {
			const on = mountWith({ pricing_engine_authoritative: true })
			expect((on.vm as any).pricingEngineAuthoritative).toBe(true)
			expect(on.text()).toContain('Offer pricing')
			expect(mountWith({ pricing_engine_authoritative: false }).text()).toContain('Product pricing')
		})

		it('offers two switches (Campaigns, pricing authority) and the two credit pricing radios', () => {
			const w = mountWith({})
			expect(w.findAll('.switch-stub')).toHaveLength(4)
			expect(w.findAll('[data-test="pricing-authority-switch"]')).toHaveLength(1)
			expect(w.findAll('[data-test^="credit-offer-SIGN_DOCUMENT"]')).toHaveLength(2)
		})
	})

	describe('saving Campaigns', () => {
		it('confirms the password first, then posts the explicit value', async () => {
			const order: string[] = []
			confirmPasswordMock.mockImplementation(async () => { order.push('confirm') })
			axiosPostMock.mockImplementation(async () => { order.push('post') })
			const vm = mountWith({}).vm as any

			await vm.saveCampaigns(true)

			expect(order).toEqual(['confirm', 'post'])
			expect(axiosPostMock).toHaveBeenCalledWith(ENDPOINT, { enabled: true })
			expect(vm.campaignsEnabled).toBe(true)
			expect(showSuccessMock).toHaveBeenCalled()
		})

		it('can switch Campaigns back off', async () => {
			const vm = mountWith({ campaigns_admin_enabled: true }).vm as any

			await vm.saveCampaigns(false)

			expect(axiosPostMock).toHaveBeenCalledWith(ENDPOINT, { enabled: false })
			expect(vm.campaignsEnabled).toBe(false)
		})

		it('a cancelled password prompt sends nothing and changes nothing', async () => {
			confirmPasswordMock.mockRejectedValue(new Error('cancelled'))
			const vm = mountWith({}).vm as any

			await vm.saveCampaigns(true)

			expect(axiosPostMock).not.toHaveBeenCalled()
			expect(vm.campaignsEnabled).toBe(false)
		})

		it('a server refusal leaves the switch where it was and says why', async () => {
			axiosPostMock.mockRejectedValue({ response: { data: { ocs: { data: { message: 'Specify whether Campaigns are enabled.' } } } } })
			const vm = mountWith({}).vm as any

			await vm.saveCampaigns(true)

			expect(vm.campaignsEnabled).toBe(false)
			expect(showErrorMock).toHaveBeenCalledWith('Specify whether Campaigns are enabled.')
			expect(vm.saving).toBe(false)
		})

		it('ignores a second change while one is saving', async () => {
			let release!: () => void
			axiosPostMock.mockImplementation(() => new Promise<void>((resolve) => { release = resolve }))
			const vm = mountWith({}).vm as any

			const first = vm.saveCampaigns(true)
			await flushPromises()
			await vm.saveCampaigns(false)
			release()
			await first

			expect(axiosPostMock).toHaveBeenCalledTimes(1)
		})

		it('saving Campaigns never writes the pricing authority flag', async () => {
			const vm = mountWith({}).vm as any

			await vm.saveCampaigns(true)

			for (const call of axiosPostMock.mock.calls) {
				expect(JSON.stringify(call)).not.toContain('pricing')
			}
		})
	})
	describe('pricing authority', () => {
		it('asks first and sends nothing until confirmed', async () => {
			const wrapper = mountWith({})
			const vm = wrapper.vm as any

			vm.requestPricingAuthority(true)
			await flushPromises()

			expect(vm.confirmingPricing).toBe(true)
			expect(wrapper.get('[role="dialog"]').text()).toContain('payment initiation')
			expect(confirmPasswordMock).not.toHaveBeenCalled()
			expect(axiosPostMock).not.toHaveBeenCalled()
			expect(vm.pricingEngineAuthoritative).toBe(false)
		})

		it('on confirmation: password first, then the explicit value, then the state changes', async () => {
			const order: string[] = []
			confirmPasswordMock.mockImplementation(async () => { order.push('confirm') })
			axiosPostMock.mockImplementation(async () => { order.push('post') })
			const vm = mountWith({}).vm as any

			vm.requestPricingAuthority(true)
			await vm.savePricingAuthority()

			expect(order).toEqual(['confirm', 'post'])
			expect(axiosPostMock).toHaveBeenCalledWith(PRICING_ENDPOINT, { authoritative: true })
			expect(vm.pricingEngineAuthoritative).toBe(true)
			expect(vm.confirmingPricing).toBe(false)
			expect(showSuccessMock).toHaveBeenCalled()
		})

		it('can be switched back off', async () => {
			const vm = mountWith({ pricing_engine_authoritative: true }).vm as any

			vm.requestPricingAuthority(false)
			await vm.savePricingAuthority()

			expect(axiosPostMock).toHaveBeenCalledWith(PRICING_ENDPOINT, { authoritative: false })
			expect(vm.pricingEngineAuthoritative).toBe(false)
		})

		it('a cancelled password prompt sends nothing and changes nothing', async () => {
			confirmPasswordMock.mockRejectedValue(new Error('cancelled'))
			const vm = mountWith({}).vm as any

			vm.requestPricingAuthority(true)
			await vm.savePricingAuthority()

			expect(axiosPostMock).not.toHaveBeenCalled()
			expect(vm.pricingEngineAuthoritative).toBe(false)
			expect(vm.confirmingPricing).toBe(false)
		})

		it('a server refusal leaves the displayed state unchanged and says why', async () => {
			axiosPostMock.mockRejectedValue({ response: { data: { ocs: { data: { message: 'Password confirmation required' } } } } })
			const vm = mountWith({}).vm as any

			vm.requestPricingAuthority(true)
			await vm.savePricingAuthority()

			expect(vm.pricingEngineAuthoritative).toBe(false)
			expect(showErrorMock).toHaveBeenCalledWith('Password confirmation required')
			expect(showSuccessMock).not.toHaveBeenCalled()
			expect(vm.saving).toBe(false)
		})

		it('does nothing when asked for the state it already has', async () => {
			const vm = mountWith({ pricing_engine_authoritative: true }).vm as any

			vm.requestPricingAuthority(true)

			expect(vm.confirmingPricing).toBe(false)
			expect(axiosPostMock).not.toHaveBeenCalled()
		})

		it('only ever writes through the dedicated endpoint, never the Campaigns one', async () => {
			const vm = mountWith({}).vm as any

			vm.requestPricingAuthority(true)
			await vm.savePricingAuthority()

			expect(axiosPostMock.mock.calls.map(call => call[0])).toEqual([PRICING_ENDPOINT])
		})
	})

	describe('credit purchase pricing', () => {
		it('offers exactly the two canonical pricing models, labelled for administrators', () => {
			const w = mountWith({})
			expect(w.text()).toContain('Credit purchase pricing')
			expect(w.text()).toContain('Standard pricing')
			expect(w.text()).toContain('Volume-discounted pricing')
			expect(w.findAll('[data-test^="credit-offer-SIGN_DOCUMENT"]')).toHaveLength(2)
		})

		it('shows the persisted selection', () => {
			expect((mountWith({ credit_purchase_offer_code: 'SIGN_DOCUMENT_DISCOUNTED' }).vm as any).creditOfferCode).toBe('SIGN_DOCUMENT_DISCOUNTED')
		})

		it('saves a selection through its own endpoint after a password confirmation', async () => {
			const vm = mountWith({ credit_purchase_offer_code: 'SIGN_DOCUMENT_STANDARD' }).vm as any

			await vm.selectCreditOffer('SIGN_DOCUMENT_DISCOUNTED')

			expect(confirmPasswordMock).toHaveBeenCalledTimes(1)
			expect(axiosPostMock.mock.calls).toEqual([[CREDIT_OFFER_ENDPOINT, { offerCode: 'SIGN_DOCUMENT_DISCOUNTED' }]])
			expect(vm.creditOfferCode).toBe('SIGN_DOCUMENT_DISCOUNTED')
		})

		it('never changes the pricing authority switch', async () => {
			const vm = mountWith({ pricing_engine_authoritative: false }).vm as any

			await vm.selectCreditOffer('SIGN_DOCUMENT_DISCOUNTED')

			expect(vm.pricingEngineAuthoritative).toBe(false)
			expect(axiosPostMock.mock.calls.map(call => call[0])).not.toContain(PRICING_ENDPOINT)
		})

		it('keeps the previous selection when the server refuses it, and says why', async () => {
			axiosPostMock.mockRejectedValue({ response: { data: { ocs: { data: { message: 'That Offer cannot be selected right now.' } } } } })
			const vm = mountWith({ credit_purchase_offer_code: 'SIGN_DOCUMENT_STANDARD' }).vm as any

			await vm.selectCreditOffer('SIGN_DOCUMENT_DISCOUNTED')

			expect(vm.creditOfferCode).toBe('SIGN_DOCUMENT_STANDARD')
			expect(showErrorMock).toHaveBeenCalledWith('That Offer cannot be selected right now.')
			expect(showSuccessMock).not.toHaveBeenCalled()
		})

		it('a cancelled password prompt sends nothing', async () => {
			confirmPasswordMock.mockRejectedValue(new Error('cancelled'))
			const vm = mountWith({ credit_purchase_offer_code: 'SIGN_DOCUMENT_STANDARD' }).vm as any

			await vm.selectCreditOffer('SIGN_DOCUMENT_DISCOUNTED')

			expect(axiosPostMock).not.toHaveBeenCalled()
			expect(vm.creditOfferCode).toBe('SIGN_DOCUMENT_STANDARD')
		})

		it('does nothing when the current selection is chosen again', async () => {
			const vm = mountWith({ credit_purchase_offer_code: 'SIGN_DOCUMENT_STANDARD' }).vm as any

			await vm.selectCreditOffer('SIGN_DOCUMENT_STANDARD')

			expect(confirmPasswordMock).not.toHaveBeenCalled()
			expect(axiosPostMock).not.toHaveBeenCalled()
		})

		it('says so when the stored value is not a canonical Offer, instead of pretending one is selected', () => {
			const w = mountWith({ credit_purchase_offer_code: 'junk' })
			expect((w.vm as any).creditOfferIsCanonical).toBe(false)
			expect(w.find('[data-test="credit-offer-invalid"]').exists()).toBe(true)
			expect(mountWith({ credit_purchase_offer_code: 'SIGN_DOCUMENT_STANDARD' }).find('[data-test="credit-offer-invalid"]').exists()).toBe(false)
		})
	})
})
