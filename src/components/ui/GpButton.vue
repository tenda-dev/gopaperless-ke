<!--
  - SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<button
		class="gp-button"
		:class="[`gp-button--${variant}`, `gp-button--${size}`, { 'gp-button--block': block }]"
		:type="type"
		:disabled="disabled || loading"
		:aria-busy="loading ? 'true' : undefined">
		<span v-if="loading" class="gp-button__spinner" aria-hidden="true" />
		<span v-else-if="$slots.icon" class="gp-button__icon" aria-hidden="true">
			<slot name="icon" />
		</span>
		<span class="gp-button__label"><slot /></span>
	</button>
</template>

<script setup lang="ts">
withDefaults(defineProps<{
	variant?: 'primary' | 'secondary' | 'ghost' | 'danger'
	size?: 'sm' | 'md'
	type?: 'button' | 'submit' | 'reset'
	disabled?: boolean
	loading?: boolean
	block?: boolean
}>(), {
	variant: 'secondary',
	size: 'md',
	type: 'button',
	disabled: false,
	loading: false,
	block: false,
})
</script>

<style scoped lang="scss">
@use './tokens' as ui;

.gp-button {
	@include ui.gp-ui-tokens;
	display: inline-flex;
	align-items: center;
	justify-content: center;
	gap: 8px;
	min-height: 36px;
	padding: 0 16px;
	border: 1px solid transparent;
	border-radius: var(--gp-ui-radius-md);
	font: 500 14px/1 var(--gp-ui-font);
	cursor: pointer;
	transition: background-color 120ms ease, border-color 120ms ease, opacity 120ms ease;

	&:focus-visible { @include ui.gp-ui-focus-ring; }
	&:disabled { opacity: 0.5; cursor: not-allowed; }

	&--sm { min-height: 30px; padding: 0 12px; font-size: 13px; }
	&--block { display: flex; width: 100%; }

	&--primary { background: var(--gp-ui-accent); color: var(--gp-ui-accent-fg); }
	&--primary:hover:not(:disabled) { opacity: 0.9; }
	&--secondary { background: var(--gp-ui-surface); color: var(--gp-ui-fg); border-color: var(--gp-ui-border-strong); }
	&--secondary:hover:not(:disabled) { background: var(--gp-ui-sunken); }
	&--ghost { background: transparent; color: var(--gp-ui-fg); }
	&--ghost:hover:not(:disabled) { background: var(--gp-ui-sunken); }
	&--danger { background: transparent; color: var(--gp-ui-danger); border-color: var(--gp-ui-danger); }
	&--danger:hover:not(:disabled) { background: var(--gp-ui-sunken); }

	&__icon { display: inline-flex; width: 18px; height: 18px; }
	&__spinner {
		width: 14px;
		height: 14px;
		border: 2px solid currentColor;
		border-right-color: transparent;
		border-radius: 50%;
		animation: gp-button-spin 700ms linear infinite;
	}
}

@keyframes gp-button-spin { to { transform: rotate(360deg); } }

@media (prefers-reduced-motion: reduce) {
	.gp-button__spinner { animation-duration: 2s; }
}
</style>
