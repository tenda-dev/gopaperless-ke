<!--
  - SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div class="gp-alert" :class="`gp-alert--${tone}`" :role="tone === 'danger' || tone === 'warning' ? 'alert' : 'status'">
		<div class="gp-alert__content">
			<strong v-if="title" class="gp-alert__title">{{ title }}</strong>
			<div class="gp-alert__body"><slot /></div>
		</div>
		<div v-if="$slots.actions" class="gp-alert__actions"><slot name="actions" /></div>
		<button
			v-if="dismissible"
			type="button"
			class="gp-alert__dismiss"
			:aria-label="dismissLabel"
			@click="emit('dismiss')">
			<span aria-hidden="true">×</span>
		</button>
	</div>
</template>

<script setup lang="ts">
withDefaults(defineProps<{
	tone?: 'info' | 'success' | 'warning' | 'danger'
	title?: string
	dismissible?: boolean
	dismissLabel?: string
}>(), {
	tone: 'info',
	title: undefined,
	dismissible: false,
	dismissLabel: 'Dismiss',
})

const emit = defineEmits<{
	(e: 'dismiss'): void
}>()
</script>

<style scoped lang="scss">
@use './tokens' as ui;

.gp-alert {
	@include ui.gp-ui-tokens;
	display: flex;
	align-items: flex-start;
	gap: 12px;
	padding: 12px 16px;
	background: var(--gp-ui-surface);
	color: var(--gp-ui-fg);
	border: 1px solid var(--gp-ui-border);
	border-left-width: 3px;
	border-radius: var(--gp-ui-radius-md);
	font: 400 14px/1.45 var(--gp-ui-font);

	&--info { border-left-color: var(--gp-ui-info); }
	&--success { border-left-color: var(--gp-ui-success); }
	&--warning { border-left-color: var(--gp-ui-warning); }
	&--danger { border-left-color: var(--gp-ui-danger); }

	&__content { flex: 1; min-width: 0; }
	&__title { display: block; margin-bottom: 2px; }
	&__actions { display: flex; gap: 8px; }
	&__dismiss {
		background: transparent;
		border: 0;
		color: var(--gp-ui-fg-muted);
		font-size: 18px;
		line-height: 1;
		cursor: pointer;
		border-radius: var(--gp-ui-radius-sm);

		&:focus-visible { @include ui.gp-ui-focus-ring; }
	}
}
</style>
