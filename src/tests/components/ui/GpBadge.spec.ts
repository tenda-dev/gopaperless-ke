/*
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'

import GpBadge from '../../../components/ui/GpBadge.vue'

describe('GpBadge', () => {
	it('defaults to the neutral tone and renders its slot', () => {
		const wrapper = mount(GpBadge, { slots: { default: 'Draft' } })
		expect(wrapper.text()).toBe('Draft')
		expect(wrapper.classes()).toContain('gp-badge--neutral')
	})

	it.each(['success', 'warning', 'danger', 'info'] as const)('applies the %s tone', (tone) => {
		expect(mount(GpBadge, { props: { tone } }).classes()).toContain(`gp-badge--${tone}`)
	})
})
