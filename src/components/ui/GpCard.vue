<!--
  - SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<section class="gp-card" :class="{ 'gp-card--flush': flush }" :aria-labelledby="title ? headingId : undefined">
		<header v-if="title || $slots.header" class="gp-card__header">
			<h3 v-if="title" :id="headingId" class="gp-card__title">{{ title }}</h3>
			<slot name="header" />
		</header>
		<div class="gp-card__body"><slot /></div>
		<footer v-if="$slots.footer" class="gp-card__footer"><slot name="footer" /></footer>
	</section>
</template>

<script setup lang="ts">
import { useId } from 'vue'

defineProps<{
	title?: string
	flush?: boolean
}>()

const headingId = `gp-card-${useId()}`
</script>

<style scoped lang="scss">
@use './tokens' as ui;

.gp-card {
	@include ui.gp-ui-tokens;
	background: var(--gp-ui-surface);
	color: var(--gp-ui-fg);
	border: 1px solid var(--gp-ui-border);
	border-radius: var(--gp-ui-radius-lg);

	&__header { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 16px 20px 0; }
	&__title { margin: 0; font: 600 15px/1.3 var(--gp-ui-font-display); }
	&__body { padding: 16px 20px; }
	&--flush &__body { padding: 0; }
	&__footer { padding: 12px 20px; border-top: 1px solid var(--gp-ui-border); }
}
</style>
