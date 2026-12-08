<!--
  - SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<select
		:id="id"
		class="gp-select"
		:class="{ 'gp-select--invalid': invalid }"
		:value="modelValue ?? ''"
		:disabled="disabled"
		:aria-invalid="invalid ? 'true' : undefined"
		:aria-describedby="describedBy"
		@change="onChange">
		<option v-if="placeholder" value="" disabled>{{ placeholder }}</option>
		<option
			v-for="option in options"
			:key="option.value"
			:value="option.value"
			:disabled="option.disabled">
			{{ option.label }}
		</option>
	</select>
</template>

<script setup lang="ts">
export interface GpSelectOption {
	value: string
	label: string
	disabled?: boolean
}

withDefaults(defineProps<{
	modelValue: string | null
	options: GpSelectOption[]
	id?: string
	placeholder?: string
	invalid?: boolean
	disabled?: boolean
	describedBy?: string
}>(), {
	id: undefined,
	placeholder: undefined,
	invalid: false,
	disabled: false,
	describedBy: undefined,
})

const emit = defineEmits<{
	(e: 'update:modelValue', value: string): void
}>()

function onChange(event: Event) {
	emit('update:modelValue', (event.target as HTMLSelectElement).value)
}
</script>

<style scoped lang="scss">
@use './tokens' as ui;

.gp-select {
	@include ui.gp-ui-tokens;
	width: 100%;
	min-height: 36px;
	padding: 0 12px;
	background: var(--gp-ui-surface);
	color: var(--gp-ui-fg);
	border: 1px solid var(--gp-ui-border-strong);
	border-radius: var(--gp-ui-radius-md);
	font: 400 14px/1 var(--gp-ui-font);

	&:focus-visible { @include ui.gp-ui-focus-ring; }
	&:disabled { opacity: 0.5; cursor: not-allowed; }
	&--invalid { border-color: var(--gp-ui-danger); }
}
</style>
