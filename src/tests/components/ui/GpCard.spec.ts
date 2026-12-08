/*
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'

import GpCard from '../../../components/ui/GpCard.vue'

describe('GpCard', () => {
	it('labels the section with its title', () => {
		const wrapper = mount(GpCard, { props: { title: 'Terms' }, slots: { default: 'body' } })
		const heading = wrapper.get('h3')
		expect(heading.text()).toBe('Terms')
		expect(wrapper.get('section').attributes('aria-labelledby')).toBe(heading.attributes('id'))
	})

	it('renders header and footer slots only when provided', () => {
		const bare = mount(GpCard, { slots: { default: 'x' } })
		expect(bare.find('header').exists()).toBe(false)
		expect(bare.find('footer').exists()).toBe(false)

		const full = mount(GpCard, { slots: { default: 'x', header: '<b>h</b>', footer: '<b>f</b>' } })
		expect(full.find('header').exists()).toBe(true)
		expect(full.find('footer').exists()).toBe(true)
	})

	it('supports a flush body', () => {
		expect(mount(GpCard, { props: { flush: true } }).classes()).toContain('gp-card--flush')
	})
})
