/*
 * SPDX-FileCopyrightText: 2026 LibreSign contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { beforeEach, describe, expect, it, vi } from 'vitest'
import { mount } from '@vue/test-utils'
import LeftSidebar from '../../../components/LeftSidebar/LeftSidebar.vue'

const loadStateMock = vi.fn()
const getCurrentUserMock = vi.fn()
const selectFileMock = vi.fn()

vi.mock('@nextcloud/initial-state', () => ({
	loadState: (...args: unknown[]) => loadStateMock(...args),
}))

vi.mock('@nextcloud/auth', () => ({
	getCurrentUser: () => getCurrentUserMock(),
}))

vi.mock('@nextcloud/l10n', async () => {
	const { createL10nMock } = await import('../../testHelpers/l10n.js')
	return createL10nMock()
})

vi.mock('../../../store/files.js', () => ({
	useFilesStore: () => ({
		selectFile: selectFileMock,
	}),
}))

describe('LeftSidebar', () => {
	beforeEach(() => {
		loadStateMock.mockReset()
		getCurrentUserMock.mockReset()
		selectFileMock.mockReset()
	})

	it('renders sidebar menu icons with valid mdi paths', async () => {
		loadStateMock.mockImplementation((_app: string, key: string, fallback: unknown) => {
			if (key === 'can_request_sign') return true
			if (key === 'config') {
				return {
					identificationDocumentsFlow: false,
					isApprover: false,
				}
			}
			return fallback
		})
		getCurrentUserMock.mockReturnValue({ isAdmin: false })

		const wrapper = mount(LeftSidebar, {
			global: {
				stubs: {
					NcAppNavigation: {
						name: 'NcAppNavigation',
						template: '<nav><slot name="list" /><slot name="footer" /></nav>',
					},
					NcAppNavigationItem: {
						name: 'NcAppNavigationItem',
						template: '<div class="nav-item"><slot name="icon" /><slot /></div>',
					},
					NcAppNavigationSettings: {
						name: 'NcAppNavigationSettings',
						template: '<div class="nav-settings"><slot /></div>',
					},
					NcIconSvgWrapper: {
						name: 'NcIconSvgWrapper',
						props: ['path', 'size'],
						template: '<i class="menu-icon" :data-path="path" />',
					},
					NcButton: true,
					CreditsSummaryCard: true,
					LogoWoodmark: true,
					Settings: true,
				},
			},
		})

		const icons = wrapper.findAll('.menu-icon')
		expect(icons).toHaveLength(4)
		for (const icon of icons) {
			expect(icon.attributes('data-path')).toBeTruthy()
		}
	})

	describe('operations nav entry', () => {
		const mountWith = (operationsEnabled: boolean) => {
			loadStateMock.mockImplementation((_app: string, key: string, fallback: unknown) => {
				if (key === 'operations_dashboard_enabled') return operationsEnabled
				if (key === 'can_request_sign') return true
				if (key === 'config') return { identificationDocumentsFlow: false, isApprover: false }
				return fallback
			})
			getCurrentUserMock.mockReturnValue({ isAdmin: false })
			return mount(LeftSidebar, {
				global: {
					stubs: {
						NcAppNavigation: { name: 'NcAppNavigation', template: '<nav><slot name="list" /><slot name="footer" /></nav>' },
						NcAppNavigationItem: {
							name: 'NcAppNavigationItem',
							props: ['to', 'name'],
							template: '<div class="nav-item" :data-route="to && to.name"><slot name="icon" /></div>',
						},
						NcAppNavigationSettings: true,
						NcIconSvgWrapper: { name: 'NcIconSvgWrapper', props: ['path', 'size'], template: '<i class="menu-icon" />' },
						NcButton: true,
						CreditsSummaryCard: true,
						LogoWoodmark: true,
						Settings: true,
					},
				},
			})
		}

		it('is hidden when the bootstrap flag is false (default)', () => {
			const wrapper = mountWith(false)
			expect(wrapper.find('[data-route="Operations"]').exists()).toBe(false)
		})

		it('is shown when the bootstrap flag is true', () => {
			const wrapper = mountWith(true)
			expect(wrapper.find('[data-route="Operations"]').exists()).toBe(true)
		})
	})
	describe('management group', () => {
		interface Access {
			isAdmin: boolean
			campaignsEffective?: boolean
			referralInvites?: boolean
		}
		const mountAs = ({ isAdmin, campaignsEffective = false, referralInvites = false }: Access) => {
			loadStateMock.mockImplementation((_app: string, key: string, fallback: unknown) => {
				if (key === 'campaigns_enabled') return campaignsEffective
				if (key === 'referral_invites_enabled') return referralInvites
				if (key === 'can_request_sign') return true
				if (key === 'config') return { identificationDocumentsFlow: false, isApprover: false }
				return fallback
			})
			getCurrentUserMock.mockReturnValue({ isAdmin })
			return mount(LeftSidebar, {
				global: {
					stubs: {
						NcAppNavigation: { name: 'NcAppNavigation', template: '<nav><slot name="list" /><slot name="footer" /></nav>' },
						NcAppNavigationItem: {
							name: 'NcAppNavigationItem',
							props: ['to', 'name'],
							template: '<div class="nav-item" :data-route="to && to.name"><slot name="icon" /></div>',
						},
						NcAppNavigationSettings: true,
						NcIconSvgWrapper: { name: 'NcIconSvgWrapper', props: ['path', 'size'], template: '<i class="menu-icon" />' },
						NcButton: true,
						CreditsSummaryCard: true,
						LogoWoodmark: true,
						Settings: true,
					},
				},
			})
		}
		const has = (wrapper: ReturnType<typeof mountAs>, route: string) => wrapper.find(`[data-route="${route}"]`).exists()
		const titles = (wrapper: ReturnType<typeof mountAs>) => wrapper.findAll('.section-title').map((t) => t.text())

		it('administrator, Campaigns off: Products and Offers, no Campaigns', () => {
			const wrapper = mountAs({ isAdmin: true })
			expect(has(wrapper, 'AdminProducts')).toBe(true)
			expect(has(wrapper, 'AdminOffers')).toBe(true)
			expect(has(wrapper, 'AdminCampaigns')).toBe(false)
			expect(titles(wrapper)).toContain('Management')
		})

		it('administrator, Campaigns on: all three under Management', () => {
			const wrapper = mountAs({ isAdmin: true, campaignsEffective: true })
			expect(has(wrapper, 'AdminProducts')).toBe(true)
			expect(has(wrapper, 'AdminOffers')).toBe(true)
			expect(has(wrapper, 'AdminCampaigns')).toBe(true)
		})

		it('campaign manager (not an administrator), Campaigns on: Campaigns only', () => {
			const wrapper = mountAs({ isAdmin: false, campaignsEffective: true })
			expect(has(wrapper, 'AdminCampaigns')).toBe(true)
			expect(has(wrapper, 'AdminProducts')).toBe(false)
			expect(has(wrapper, 'AdminOffers')).toBe(false)
			expect(titles(wrapper)).toContain('Management')
		})

		it('no access, Campaigns on or off: no Management group at all', () => {
			// Effective access is false for a user who is neither administrator nor
			// campaign manager, whatever the switch says.
			const wrapper = mountAs({ isAdmin: false, campaignsEffective: false })
			expect(has(wrapper, 'AdminCampaigns')).toBe(false)
			expect(has(wrapper, 'AdminProducts')).toBe(false)
			expect(has(wrapper, 'AdminOffers')).toBe(false)
			expect(titles(wrapper)).not.toContain('Management')
		})

		it('keeps Invite people reachable for any user while Campaigns are on', () => {
			const wrapper = mountAs({ isAdmin: false, referralInvites: true })
			expect(has(wrapper, 'ReferralInvites')).toBe(true)
			expect(has(wrapper, 'AdminCampaigns')).toBe(false)
			expect(titles(wrapper)).not.toContain('Management')
		})

		it('hides Invite people when Campaigns are off', () => {
			expect(has(mountAs({ isAdmin: true }), 'ReferralInvites')).toBe(false)
		})

		it('leaves the other administrator entries under Admin Actions', () => {
			const wrapper = mountAs({ isAdmin: true })
			expect(has(wrapper, 'CrlManagement')).toBe(true)
			expect(titles(wrapper)).toContain('Admin Actions')
		})
	})
})
