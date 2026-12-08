/*
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'

import GpButton from '../../../components/ui/GpButton.vue'

describe('GpButton', () => {
	it('renders a native button of type button by default', () => {
		const wrapper = mount(GpButton, { slots: { default: 'Save' } })
		expect(wrapper.element.tagName).toBe('BUTTON')
		expect(wrapper.attributes('type')).toBe('button')
		expect(wrapper.text()).toBe('Save')
	})

	it.each(['primary', 'secondary', 'ghost', 'danger'] as const)('applies the %s variant class', (variant) => {
		expect(mount(GpButton, { props: { variant } }).classes()).toContain(`gp-button--${variant}`)
	})

	it('emits click, and not when disabled', async () => {
		const enabled = mount(GpButton)
		await enabled.trigger('click')
		expect(enabled.emitted('click')).toHaveLength(1)

		const disabled = mount(GpButton, { props: { disabled: true } })
		await disabled.trigger('click')
		expect(disabled.emitted('click')).toBeUndefined()
	})

	it('is disabled and aria-busy while loading', () => {
		const wrapper = mount(GpButton, { props: { loading: true } })
		expect(wrapper.attributes('disabled')).toBeDefined()
		expect(wrapper.attributes('aria-busy')).toBe('true')
	})

	it('renders the icon slot as decorative', () => {
		const wrapper = mount(GpButton, { slots: { icon: '<i class="x" />', default: 'Go' } })
		expect(wrapper.get('.gp-button__icon').attributes('aria-hidden')).toBe('true')
	})
})
