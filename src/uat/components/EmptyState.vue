<!--
  - SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<template>
	<div class="empty">
		<UiIcon :path="icon" :size="28" />
		<h3>{{ title }}</h3>
		<p>
			<slot />
		</p>
		<slot name="action" />
	</div>
</template>

<script setup lang="ts">
import UiIcon from './UiIcon.vue'

defineProps<{ icon: string, title: string }>()
</script>

<style scoped>
.empty {
	display: grid;
	justify-items: center;
	gap: 8px;
	padding: 48px 20px;
	text-align: center;
}

.empty>.uat-icon {
	color: var(--faint);
}

.empty p {
	max-width: 42ch;
	margin-bottom: 8px;
	color: var(--slate);
}
</style>
