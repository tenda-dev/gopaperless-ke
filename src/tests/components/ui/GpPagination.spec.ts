/*
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'

import GpPagination from '../../../components/ui/GpPagination.vue'

describe('GpPagination', () => {
	it('is a labelled navigation landmark with the visible range', () => {
		const wrapper = mount(GpPagination, { props: { page: 2, pageSize: 10, total: 25, label: 'Offers pagination' } })
		expect(wrapper.get('nav').attributes('aria-label')).toBe('Offers pagination')
		expect(wrapper.text()).toContain('11–20 / 25')
	})

	it('disables Previous on the first page and Next on the last', () => {
		const first = mount(GpPagination, { props: { page: 1, pageSize: 10, total: 25 } })
		const [prev, next] = first.findAll('button')
		expect(prev.attributes('disabled')).toBeDefined()
		expect(next.attributes('disabled')).toBeUndefined()

		const last = mount(GpPagination, { props: { page: 3, pageSize: 10, total: 25 } })
		expect(last.findAll('button')[1].attributes('disabled')).toBeDefined()
	})

	it('emits the adjacent page', async () => {
		const wrapper = mount(GpPagination, { props: { page: 2, pageSize: 10, total: 25 } })
		const [prev, next] = wrapper.findAll('button')
		await next.trigger('click')
		await prev.trigger('click')
		expect(wrapper.emitted('update:page')).toEqual([[3], [1]])
	})

	it('copes with an empty list', () => {
		const wrapper = mount(GpPagination, { props: { page: 1, pageSize: 10, total: 0 } })
		expect(wrapper.text()).toContain('0 / 0')
		expect(wrapper.findAll('button').every(b => b.attributes('disabled') !== undefined)).toBe(true)
	})
})
