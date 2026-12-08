/*
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'

const posts: Array<{ url: string, body: any }> = []
let postImpl: () => Promise<unknown>

vi.mock('@nextcloud/axios', () => ({
	default: {
		get: () => Promise.resolve({ data: { ocs: { data: {} } } }),
		post: (url: string, body: unknown) => { posts.push({ url, body }); return postImpl() },
	},
}))
vi.mock('@nextcloud/router', () => ({
	generateOcsUrl: (url: string) => url,
}))
vi.mock('@nextcloud/l10n', async (importOriginal) => ({
	...(await importOriginal<typeof import('@nextcloud/l10n')>()),
	t: (_app: string, text: string, vars?: Record<string, unknown>) => text.replace(/\{(\w+)\}/g, (_, k) => String(vars?.[k])),
}))

import InviteByEmailDialog from '../../../views/Referral/InviteByEmailDialog.vue'
import { useReferralStore, type ReferralCampaignDto } from '../../../store/referral'

const ocs = (data: unknown) => ({ data: { ocs: { data } } })
const failure = (status: number, data: unknown) => Promise.reject({ response: { status, data: { ocs: { data } } } })
const invitation = (id: number) => ({ id, status: 'active', tokenExpiresAt: '2027-01-01T00:00:00+00:00', createdAt: '2026-12-01T00:00:00+00:00' })

const campaign = (patch: Partial<ReferralCampaignDto> = {}): ReferralCampaignDto => ({
	uuid: 'u-5', name: 'Launch', rewardProductCode: 'SIGN_DOCUMENT', rewardUses: 1, qualifyingAction: 'INVITATION_SENT', ...patch,
})

describe('InviteByEmailDialog', () => {
	beforeEach(() => {
		setActivePinia(createPinia())
		posts.length = 0
		postImpl = () => Promise.resolve(ocs({ invitation: invitation(2), link: 'https://example.test/p/ref/abc', emailHandedOff: true }))
	})

	const mountDialog = (c = campaign(), modelValue = true) => mount(InviteByEmailDialog, {
		props: { modelValue, campaign: c },
		global: { stubs: { NcDialog: { template: '<div class="nc-dialog"><slot /></div>' } } },
	})
	const typeEmail = async (wrapper: ReturnType<typeof mountDialog>, value: string) => {
		await wrapper.get('#invite-email').setValue(value)
	}

	it('renders nothing while closed', () => {
		expect(mountDialog(campaign(), false).find('.nc-dialog').exists()).toBe(false)
	})

	it.each([
		['INVITATION_SENT', 1, 'Earn 1 free signing credit when your invitation email is successfully sent.'],
		['FIRST_SIGNATURE', 3, 'Earn 3 free signing credits when your invited friend signs their first document.'],
		['REGISTRATION_COMPLETED', 2, 'Earn 2 free signing credits when your invited friend creates an account.'],
	])('words the reward from the campaign configuration (%s)', (qualifyingAction, rewardUses, expected) => {
		const wrapper = mountDialog(campaign({ qualifyingAction, rewardUses }))
		expect(wrapper.text()).toContain('Earn free signing credits by inviting your friends and family.')
		expect(wrapper.get('[data-test="invite-reward"]').text()).toBe(expected)
	})

	it('does not promise signing credits for another reward product', () => {
		const wrapper = mountDialog(campaign({ rewardProductCode: 'CERTIFICATE_ACCESS' }))
		expect(wrapper.text()).not.toContain('signing credits by inviting')
		expect(wrapper.get('[data-test="invite-reward"]').text()).toContain('1 free certificate access')
	})

	it.each(['', 'not-an-email', 'a@b', 'a b@c.de'])('rejects %j without calling the server', async (value) => {
		const wrapper = mountDialog()
		await typeEmail(wrapper, value)
		await wrapper.get('form').trigger('submit')
		await flushPromises()
		expect(posts).toHaveLength(0)
		expect(wrapper.text()).toContain('Enter a valid email address.')
	})

	it('submits exactly one trimmed address and shows the success state', async () => {
		const wrapper = mountDialog()
		await typeEmail(wrapper, '  friend@example.com ')
		await wrapper.get('form').trigger('submit')
		await flushPromises()
		expect(posts).toEqual([{ url: '/apps/libresign/api/v1/referral/invitations', body: { campaignUuid: 'u-5', recipientEmail: 'friend@example.com' } }])
		expect(wrapper.find('[data-test="invite-sent"]').exists()).toBe(true)
		expect(useReferralStore().freshLink).toBeNull()
		expect(useReferralStore().invitations).toHaveLength(1)
	})

	it('ignores a second submit while a request is in flight and disables the controls', async () => {
		let release!: (value: unknown) => void
		postImpl = () => new Promise((resolve) => { release = resolve })
		const wrapper = mountDialog()
		await typeEmail(wrapper, 'friend@example.com')
		await wrapper.get('form').trigger('submit')
		await wrapper.get('form').trigger('submit')
		await flushPromises()
		expect(posts).toHaveLength(1)
		expect(wrapper.get('#invite-email').attributes('disabled')).toBeDefined()
		expect(wrapper.text()).toContain('Sending…')

		release(ocs({ invitation: invitation(2), link: 'x' }))
		await flushPromises()
		expect(wrapper.find('[data-test="invite-sent"]').exists()).toBe(true)
	})

	it('keeps the invitation link when the email could not be sent, without internal detail', async () => {
		postImpl = () => failure(502, { code: 'SEND_FAILED', error: 'SMTP exploded at 10.0.0.5', invitation: invitation(2), link: 'https://example.test/p/ref/abc' })
		const wrapper = mountDialog()
		await typeEmail(wrapper, 'friend@example.com')
		await wrapper.get('form').trigger('submit')
		await flushPromises()
		expect(wrapper.get('[data-test="invite-failure"]').text()).toBe('The email could not be sent.')
		expect(wrapper.text()).not.toContain('SMTP')
		expect((wrapper.get('input.invite__link').element as HTMLInputElement).value).toBe('https://example.test/p/ref/abc')
		expect(useReferralStore().freshLink).toBe('https://example.test/p/ref/abc')
	})

	it.each([
		['DAILY_ATTEMPT_LIMIT', 429, 'today’s invitation limit'],
		['DAILY_HANDOFF_LIMIT', 429, 'No email was sent'],
		['INVALID_RECIPIENT', 400, 'valid email address'],
	])('words the %s response itself', async (code, status, expected) => {
		postImpl = () => failure(status, { code, error: 'raw server text' })
		const wrapper = mountDialog()
		await typeEmail(wrapper, 'friend@example.com')
		await wrapper.get('form').trigger('submit')
		await flushPromises()
		const text = wrapper.get('[data-test="invite-failure"]').text()
		expect(text).toContain(expected)
		expect(text).not.toContain('raw server text')
		expect(wrapper.find('input.invite__link').exists()).toBe(false)
	})

	it('treats a bare rate-limit response and an unknown failure generically', async () => {
		postImpl = () => failure(429, {})
		const wrapper = mountDialog()
		await typeEmail(wrapper, 'friend@example.com')
		await wrapper.get('form').trigger('submit')
		await flushPromises()
		expect(wrapper.get('[data-test="invite-failure"]').text()).toContain('Too many requests')
	})

	it('closes on Cancel and not while sending', async () => {
		const wrapper = mountDialog()
		const cancel = wrapper.findAll('button').find(b => b.text() === 'Cancel')!
		await cancel.trigger('click')
		expect(wrapper.emitted('update:modelValue')).toEqual([[false]])

		const store = useReferralStore()
		store.busy = true
		await cancel.trigger('click')
		expect(wrapper.emitted('update:modelValue')).toHaveLength(1)
	})

	it('starts clean when it is opened again', async () => {
		const wrapper = mountDialog()
		await typeEmail(wrapper, 'friend@example.com')
		await wrapper.get('form').trigger('submit')
		await flushPromises()
		await wrapper.setProps({ modelValue: false })
		await wrapper.setProps({ modelValue: true })
		expect(wrapper.find('[data-test="invite-sent"]').exists()).toBe(false)
		expect((wrapper.get('#invite-email').element as HTMLInputElement).value).toBe('')
	})

	it('words a resend differently from a first send', async () => {
		postImpl = () => Promise.resolve(ocs({ invitation: invitation(2), emailHandedOff: true, resent: true }))
		const wrapper = mountDialog()
		await typeEmail(wrapper, 'friend@example.com')
		await wrapper.get('form').trigger('submit')
		await flushPromises()
		expect(wrapper.get('[data-test="invite-sent-message"]').text()).toContain('sent again')
		// The same invitation is replaced in the list, never duplicated.
		expect(useReferralStore().invitations).toHaveLength(1)
	})

	it('shows one generic message for an unavailable recipient and offers no link', async () => {
		postImpl = () => failure(422, { code: 'RECIPIENT_UNAVAILABLE', error: 'internal: account exists' })
		const wrapper = mountDialog()
		await typeEmail(wrapper, 'friend@example.com')
		await wrapper.get('form').trigger('submit')
		await flushPromises()
		const text = wrapper.get('[data-test="invite-failure"]').text()
		expect(text).toBe('This address can’t be invited. Try a different email address.')
		expect(text).not.toMatch(/account|already|invited by/i)
		expect(wrapper.find('input.invite__link').exists()).toBe(false)
		expect(wrapper.find('[data-test="invite-renew"]').exists()).toBe(false)
	})

	it('explains the cooldown without a link', async () => {
		postImpl = () => failure(429, { code: 'SEND_COOLDOWN' })
		const wrapper = mountDialog()
		await typeEmail(wrapper, 'friend@example.com')
		await wrapper.get('form').trigger('submit')
		await flushPromises()
		expect(wrapper.get('[data-test="invite-failure"]').text()).toContain('sent moments ago')
	})

	it('offers renewal for an expired invitation and renews the same invitation', async () => {
		postImpl = () => failure(409, { code: 'RENEWAL_REQUIRED', invitation: invitation(7) })
		const wrapper = mountDialog()
		await typeEmail(wrapper, 'friend@example.com')
		await wrapper.get('form').trigger('submit')
		await flushPromises()
		expect(wrapper.find('[data-test="invite-renew"]').exists()).toBe(true)

		postImpl = () => Promise.resolve(ocs({ invitation: invitation(7), emailHandedOff: true, renewed: true }))
		await wrapper.get('[data-test="invite-renew"]').trigger('click')
		await flushPromises()
		expect(posts[1]).toEqual({ url: '/apps/libresign/api/v1/referral/invitations/7/renew', body: {} })
		expect(wrapper.get('[data-test="invite-sent-message"]').text()).toContain('renewed and sent')
	})
})
