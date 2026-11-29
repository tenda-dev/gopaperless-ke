<!--
  - SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<template>
	<span class="uat-chip" :class="{ 'uat-chip--category': category }"><slot /></span>
</template>

<script setup lang="ts">
defineProps<{ category?: boolean }>()
</script>

<style scoped lang="scss">
.uat-chip {
	display: inline-flex;
	align-items: center;
	padding: 2px 9px;
	border-radius: 999px;
	background: var(--pay-sunken);
	color: var(--pay-fg-muted);
	font-size: 11.5px;
	white-space: nowrap;

	&--category {
		background: rgba(59, 111, 176, 0.12);
		color: #2c5688;
		font-weight: 600;
	}
}
</style>
