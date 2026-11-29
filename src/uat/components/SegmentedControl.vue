<!--
  - SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<!-- A single choice built on native radios, so arrow keys work without script. -->
<template>
	<fieldset class="seg" :style="{ '--n': options.length, '--i': index }">
		<legend class="sr-only">{{ label }}</legend>
		<span class="seg__thumb" aria-hidden="true" />
		<label v-for="option in options" :key="option.value" :class="{ on: option.value === modelValue }">
			<input type="radio"
				class="sr-only"
				:name="name"
				:value="option.value"
				:checked="option.value === modelValue"
				@change="emit('update:modelValue', option.value)">
			{{ option.label }}
		</label>
	</fieldset>
</template>

<script setup lang="ts">
import { computed, useId } from 'vue'

const props = defineProps<{ modelValue: string, label: string, options: { value: string, label: string }[] }>()
const emit = defineEmits<{ 'update:modelValue': [value: string] }>()
const name = useId()
const index = computed(() => Math.max(0, props.options.findIndex((option) => option.value === props.modelValue)))
</script>

<style scoped>
.seg {
	position: relative;
	display: grid;
	grid-template-columns: repeat(var(--n), minmax(0, 1fr));
	margin: 0;
	padding: 3px;
	border: 0;
	border-radius: 11px;
	background: var(--sunken);
}

.seg__thumb {
	position: absolute;
	top: 3px;
	bottom: 3px;
	inset-inline-start: 3px;
	width: calc((100% - 6px) / var(--n));
	border-radius: 8px;
	background: var(--paper);
	box-shadow: var(--shadow-soft);
	transform: translateX(calc(var(--i) * 100%));
	transition: transform .24s var(--ease);
}

label {
	position: relative;
	display: flex;
	align-items: center;
	justify-content: center;
	min-height: 32px;
	padding: 0 10px;
	color: var(--slate);
	font-size: 13px;
	font-weight: 600;
	white-space: nowrap;
	cursor: pointer;
}

label.on,
label:hover {
	color: var(--ink);
}

label:has(input:focus-visible) {
	outline: 2px solid var(--go-text);
	outline-offset: -2px;
	border-radius: 8px;
}
</style>
