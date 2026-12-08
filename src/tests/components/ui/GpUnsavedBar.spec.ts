/*
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'

import GpUnsavedBar from '../../../components/ui/GpUnsavedBar.vue'

describe('GpUnsavedBar', () => {
	it('renders nothing without changes', () => {
		expect(mount(GpUnsavedBar, { props: { changes: [] } }).find('section').exists()).toBe(false)
	})

	it('lists what changed in a labelled region', () => {
		const wrapper = mount(GpUnsavedBar, { props: { changes: ['Price: 1 → 2', 'Step: 1 → 5'], title: 'Unpublished changes' } })
		expect(wrapper.get('section').attributes('aria-label')).toBe('Unpublished changes')
		expect(wrapper.findAll('li').map(li => li.text())).toEqual(['Price: 1 → 2', 'Step: 1 → 5'])
	})

	it('emits discard and save', async () => {
		const wrapper = mount(GpUnsavedBar, { props: { changes: ['x'], saveLabel: 'Publish', discardLabel: 'Revert' } })
		const [discard, save] = wrapper.findAll('button')
		expect(discard.text()).toBe('Revert')
		expect(save.text()).toBe('Publish')
		await discard.trigger('click')
		await save.trigger('click')
		expect(wrapper.emitted('discard')).toHaveLength(1)
		expect(wrapper.emitted('save')).toHaveLength(1)
	})

	it('blocks both actions while saving and save when disabled', () => {
		const saving = mount(GpUnsavedBar, { props: { changes: ['x'], saving: true } })
		expect(saving.findAll('button').every(b => b.attributes('disabled') !== undefined)).toBe(true)

		const blocked = mount(GpUnsavedBar, { props: { changes: ['x'], saveDisabled: true } })
		const [discard, save] = blocked.findAll('button')
		expect(discard.attributes('disabled')).toBeUndefined()
		expect(save.attributes('disabled')).toBeDefined()
	})
})
