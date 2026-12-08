/*
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'

import GpFormRow from '../../../components/ui/GpFormRow.vue'

describe('GpFormRow', () => {
	it('associates the label with its control', () => {
		const wrapper = mount(GpFormRow, { props: { label: 'Code', forId: 'c' } })
		expect(wrapper.get('label').attributes('for')).toBe('c')
	})

	it('renders hint and error, the error as an alert', () => {
		const wrapper = mount(GpFormRow, { props: { label: 'Code', forId: 'c', hint: 'Be unique', error: 'Required' } })
		expect(wrapper.get('#c-hint').text()).toBe('Be unique')
		const error = wrapper.get('#c-error')
		expect(error.text()).toBe('Required')
		expect(error.attributes('role')).toBe('alert')
	})

	it('hands the control the ids to describe itself with, and its invalid state', () => {
		let seen: { describedBy?: string, invalid: boolean } | null = null
		mount(GpFormRow, {
			props: { label: 'Code', forId: 'c', hint: 'h', error: 'e' },
			slots: { default: (slot: { describedBy?: string, invalid: boolean }) => { seen = slot; return 'x' } },
		})
		expect(seen).toEqual({ describedBy: 'c-hint c-error', invalid: true })
	})

	it('omits the description when there is neither hint nor error', () => {
		let seen: { describedBy?: string, invalid: boolean } | null = null
		mount(GpFormRow, {
			props: { label: 'Code', forId: 'c' },
			slots: { default: (slot: { describedBy?: string, invalid: boolean }) => { seen = slot; return 'x' } },
		})
		expect(seen).toEqual({ describedBy: undefined, invalid: false })
	})
})
