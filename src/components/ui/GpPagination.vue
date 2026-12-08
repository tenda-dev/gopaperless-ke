<!--
  - SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<nav class="gp-pagination" :aria-label="label">
		<span class="gp-pagination__range">{{ rangeText }}</span>
		<div class="gp-pagination__controls">
			<GpButton size="sm" :disabled="page <= 1" :aria-label="previousLabel" @click="emit('update:page', page - 1)">
				{{ previousLabel }}
			</GpButton>
			<GpButton size="sm" :disabled="page >= pageCount" :aria-label="nextLabel" @click="emit('update:page', page + 1)">
				{{ nextLabel }}
			</GpButton>
		</div>
	</nav>
</template>

<script setup lang="ts">
import { computed } from 'vue'

import GpButton from './GpButton.vue'

const props = withDefaults(defineProps<{
	page: number
	pageSize: number
	total: number
	label?: string
	previousLabel?: string
	nextLabel?: string
}>(), {
	label: 'Pagination',
	previousLabel: 'Previous',
	nextLabel: 'Next',
})

const emit = defineEmits<{
	(e: 'update:page', page: number): void
}>()

const pageCount = computed(() => Math.max(1, Math.ceil(props.total / props.pageSize)))
const rangeText = computed(() => {
	if (props.total === 0) {
		return '0 / 0'
	}
	const from = (props.page - 1) * props.pageSize + 1
	const to = Math.min(props.total, props.page * props.pageSize)
	return `${from}–${to} / ${props.total}`
})
</script>

<style scoped lang="scss">
@use './tokens' as ui;

.gp-pagination {
	@include ui.gp-ui-tokens;
	display: flex;
	align-items: center;
	justify-content: space-between;
	gap: 12px;
	padding: 12px 0;
	color: var(--gp-ui-fg-muted);
	font: 400 13px/1.3 var(--gp-ui-font);

	&__controls { display: flex; gap: 8px; }
}
</style>
