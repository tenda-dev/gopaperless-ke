<!--
  - SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<template>
	<div class="search">
		<UiIcon :path="mdiMagnify" />
		<input ref="input"
			type="search"
			:value="modelValue"
			:aria-label="label"
			:placeholder="label"
			autocomplete="off"
			@input="emit('update:modelValue', ($event.target as HTMLInputElement).value)"
			@keydown.esc="emit('update:modelValue', '')">
		<button v-if="modelValue"
			type="button"
			class="button-vue uat-iconbtn"
			:aria-label="t('libresign', 'Clear search')"
			@click="clear">
			<UiIcon :path="mdiClose" :size="16" />
		</button>
		<kbd v-else aria-hidden="true">/</kbd>
	</div>
</template>

<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from 'vue'

import { t } from '@nextcloud/l10n'

import { mdiClose, mdiMagnify } from '@mdi/js'

import UiIcon from './UiIcon.vue'

defineProps<{ modelValue: string, label: string }>()
const emit = defineEmits<{ 'update:modelValue': [value: string] }>()
const input = ref<HTMLInputElement>()

function clear(): void {
	emit('update:modelValue', '')
	input.value?.focus()
}

function slash(event: KeyboardEvent): void {
	const target = event.target as HTMLElement
	if (event.key === '/' && !target.closest?.('input, textarea, select, dialog')) {
		event.preventDefault()
		input.value?.focus()
	}
}

onMounted(() => window.addEventListener('keydown', slash))
onBeforeUnmount(() => window.removeEventListener('keydown', slash))
</script>

<style scoped>
.search {
	display: flex;
	align-items: center;
	gap: 10px;
	height: 44px;
	padding: 0 8px 0 13px;
	border: 1px solid var(--line-strong);
	border-radius: 12px;
	background: var(--paper);
	color: var(--slate);
	transition: border-color .15s, box-shadow .15s;
}

.search:focus-within {
	border-color: var(--go-text);
	box-shadow: 0 0 0 3px var(--go-ring);
}

input {
	flex: 1;
	min-width: 0;
	height: 100%;
	border: 0;
	outline: 0;
	background: transparent;
	color: var(--ink);
	font: inherit;
}

input::-webkit-search-cancel-button {
	display: none;
}

input::placeholder {
	color: var(--slate);
}

kbd {
	margin-inline-end: 4px;
	padding: 0 7px;
	border: 1px solid var(--line-strong);
	border-radius: 6px;
	font: 500 12px/20px var(--mono);
}

.search .uat-iconbtn {
	width: 30px;
	height: 30px;
	min-height: 30px;
}

@media (max-width: 859px) {
	kbd {
		display: none;
	}
}
</style>
