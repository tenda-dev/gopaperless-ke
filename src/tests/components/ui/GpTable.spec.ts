/*
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'

import GpTable from '../../../components/ui/GpTable.vue'

const columns = [{ key: 'name', label: 'Name' }, { key: 'price', label: 'Price', align: 'end' as const }]
const rows = [{ id: 1, name: 'A', price: 10 }, { id: 2, name: 'B', price: 20 }]

describe('GpTable', () => {
	it('renders headers with column scope and the rows', () => {
		const wrapper = mount(GpTable, { props: { columns, rows } })
		expect(wrapper.findAll('th').map(h => h.attributes('scope'))).toEqual(['col', 'col'])
		expect(wrapper.findAll('tbody tr')).toHaveLength(2)
		expect(wrapper.text()).toContain('20')
	})

	it('shows the empty text across all columns', () => {
		const wrapper = mount(GpTable, { props: { columns, rows: [], emptyText: 'None' } })
		const cell = wrapper.get('td.gp-table__empty')
		expect(cell.text()).toBe('None')
		expect(cell.attributes('colspan')).toBe('2')
	})

	it('allows custom cell rendering by column key', () => {
		const wrapper = mount(GpTable, {
			props: { columns, rows },
			slots: { 'cell-name': '<template #cell-name="{ row }"><b>{{ row.name }}!</b></template>' },
		})
		expect(wrapper.text()).toContain('A!')
	})

	it('is not interactive unless clickable', async () => {
		const wrapper = mount(GpTable, { props: { columns, rows } })
		await wrapper.get('tbody tr').trigger('click')
		expect(wrapper.emitted('row-click')).toBeUndefined()
		expect(wrapper.get('tbody tr').attributes('tabindex')).toBeUndefined()
	})

	it('activates a row by click, Enter and Space when clickable', async () => {
		const wrapper = mount(GpTable, { props: { columns, rows, clickable: true } })
		const first = wrapper.get('tbody tr')
		expect(first.attributes('tabindex')).toBe('0')
		await first.trigger('click')
		await first.trigger('keydown', { key: 'Enter' })
		await first.trigger('keydown', { key: ' ' })
		expect(wrapper.emitted('row-click')).toEqual([[rows[0]], [rows[0]], [rows[0]]])
	})
})
