/*
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'

import GpAlert from '../../../components/ui/GpAlert.vue'

describe('GpAlert', () => {
	it('is a polite status for info and success', () => {
		expect(mount(GpAlert).attributes('role')).toBe('status')
		expect(mount(GpAlert, { props: { tone: 'success' } }).attributes('role')).toBe('status')
	})

	it('is an assertive alert for warning and danger', () => {
		expect(mount(GpAlert, { props: { tone: 'warning' } }).attributes('role')).toBe('alert')
		expect(mount(GpAlert, { props: { tone: 'danger' } }).attributes('role')).toBe('alert')
	})

	it('renders title, body and actions', () => {
		const wrapper = mount(GpAlert, { props: { title: 'Heads up' }, slots: { default: 'Body', actions: '<button>Fix</button>' } })
		expect(wrapper.text()).toContain('Heads up')
		expect(wrapper.text()).toContain('Body')
		expect(wrapper.find('.gp-alert__actions button').exists()).toBe(true)
	})

	it('emits dismiss from a labelled button', async () => {
		const wrapper = mount(GpAlert, { props: { dismissible: true, dismissLabel: 'Close it' } })
		const button = wrapper.get('button')
		expect(button.attributes('aria-label')).toBe('Close it')
		await button.trigger('click')
		expect(wrapper.emitted('dismiss')).toHaveLength(1)
	})

	it('has no dismiss control unless asked', () => {
		expect(mount(GpAlert).find('button').exists()).toBe(false)
	})
})
