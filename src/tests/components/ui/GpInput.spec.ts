/*
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'

import GpInput from '../../../components/ui/GpInput.vue'

describe('GpInput', () => {
	it('reflects the model value', () => {
		expect(mount(GpInput, { props: { modelValue: 'abc' } }).get('input').element.value).toBe('abc')
		expect(mount(GpInput, { props: { modelValue: null } }).get('input').element.value).toBe('')
	})

	it('emits text as typed', async () => {
		const wrapper = mount(GpInput, { props: { modelValue: '' } })
		await wrapper.get('input').setValue('PACK_50')
		expect(wrapper.emitted('update:modelValue')?.[0]).toEqual(['PACK_50'])
	})

	it('emits numbers, or null when emptied, for a number input', async () => {
		const wrapper = mount(GpInput, { props: { modelValue: 5, type: 'number' } })
		await wrapper.get('input').setValue('12')
		await wrapper.get('input').setValue('')
		expect(wrapper.emitted('update:modelValue')).toEqual([[12], [null]])
	})

	it('exposes validity and its description to assistive technology', () => {
		const wrapper = mount(GpInput, { props: { modelValue: '', invalid: true, describedBy: 'x-error' } })
		const input = wrapper.get('input')
		expect(input.attributes('aria-invalid')).toBe('true')
		expect(input.attributes('aria-describedby')).toBe('x-error')
	})

	it('omits aria-invalid when valid', () => {
		expect(mount(GpInput, { props: { modelValue: '' } }).get('input').attributes('aria-invalid')).toBeUndefined()
	})
})
