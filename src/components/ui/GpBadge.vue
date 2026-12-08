<!--
  - SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<span class="gp-badge" :class="`gp-badge--${tone}`"><slot /></span>
</template>

<script setup lang="ts">
withDefaults(defineProps<{
	tone?: 'neutral' | 'success' | 'warning' | 'danger' | 'info'
}>(), {
	tone: 'neutral',
})
</script>

<style scoped lang="scss">
@use './tokens' as ui;

.gp-badge {
	@include ui.gp-ui-tokens;
	display: inline-flex;
	align-items: center;
	padding: 2px 8px;
	border: 1px solid currentColor;
	border-radius: var(--tenda-radius-pill, 999px);
	font: 500 12px/1.4 var(--gp-ui-font);
	white-space: nowrap;

	&--neutral { color: var(--gp-ui-fg-muted); }
	&--success { color: var(--gp-ui-success); }
	&--warning { color: var(--gp-ui-warning); }
	&--danger { color: var(--gp-ui-danger); }
	&--info { color: var(--gp-ui-info); }
}
</style>
