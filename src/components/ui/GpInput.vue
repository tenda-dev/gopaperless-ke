<!--
  - SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<input
		:id="id"
		class="gp-input"
		:class="{ 'gp-input--invalid': invalid }"
		:type="type"
		:value="modelValue ?? ''"
		:disabled="disabled"
		:inputmode="type === 'number' ? 'numeric' : undefined"
		:aria-invalid="invalid ? 'true' : undefined"
		:aria-describedby="describedBy"
		@input="onInput">
</template>

<script setup lang="ts">
const props = withDefaults(defineProps<{
	modelValue: string | number | null
	id?: string
	type?: 'text' | 'number' | 'date' | 'datetime-local'
	invalid?: boolean
	disabled?: boolean
	describedBy?: string
}>(), {
	id: undefined,
	type: 'text',
	invalid: false,
	disabled: false,
	describedBy: undefined,
})

const emit = defineEmits<{
	(e: 'update:modelValue', value: string | number | null): void
}>()

function onInput(event: Event) {
	const raw = (event.target as HTMLInputElement).value
	if (props.type === 'number') {
		emit('update:modelValue', raw === '' ? null : Number(raw))
		return
	}
	emit('update:modelValue', raw)
}
</script>

<style scoped lang="scss">
@use './tokens' as ui;

.gp-input {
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
