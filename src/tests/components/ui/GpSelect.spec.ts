/*
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'

import GpSelect from '../../../components/ui/GpSelect.vue'

const options = [
	{ value: 'a', label: 'Alpha' },
	{ value: 'b', label: 'Beta', disabled: true },
]

describe('GpSelect', () => {
	it('renders the options and selects the model value', () => {
		const wrapper = mount(GpSelect, { props: { modelValue: 'a', options } })
		expect(wrapper.findAll('option').map(o => o.text())).toEqual(['Alpha', 'Beta'])
		expect(wrapper.get('select').element.value).toBe('a')
		expect(wrapper.findAll('option')[1].attributes('disabled')).toBeDefined()
	})

	it('emits the chosen value', async () => {
		const wrapper = mount(GpSelect, { props: { modelValue: 'a', options: [options[0], { value: 'c', label: 'Gamma' }] } })
		await wrapper.get('select').setValue('c')
		expect(wrapper.emitted('update:modelValue')?.[0]).toEqual(['c'])
	})

	it('shows a disabled placeholder and marks invalid state', () => {
		const wrapper = mount(GpSelect, { props: { modelValue: null, options, placeholder: 'Pick', invalid: true } })
		expect(wrapper.get('option').attributes('disabled')).toBeDefined()
		expect(wrapper.get('select').attributes('aria-invalid')).toBe('true')
	})
})
