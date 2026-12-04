<!--
  - SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<!-- Category chips. -->
<template>
	<div class="chips" role="group" :aria-label="t('libresign', 'Filter by category')">
		<button class="button-vue" v-for="option in options" :key="option" type="button"
			:aria-pressed="option === modelValue" @click="emit('update:modelValue', option)">
			{{ option === 'All' ? t('libresign', 'All') : option }}
		</button>
	</div>
</template>

<script setup lang="ts">
import type { CategoryFilter } from '../lib/filter'

import { t } from '@nextcloud/l10n'

import { CATEGORIES } from '../types'

defineProps<{ modelValue: CategoryFilter }>()
const emit = defineEmits<{ 'update:modelValue': [value: CategoryFilter] }>()

const options: CategoryFilter[] = ['All', ...CATEGORIES]
</script>

<style scoped>
.chips {
	display: flex;
	flex-wrap: wrap;
	gap: 4px;
	margin-top: 10px;
}

.chips button {
	min-height: 36px;
	padding: 0 12px;
	border-radius: var(--r-control);
	color: var(--slate);
	font-size: 13.5px;
	font-weight: 500;
	cursor: pointer;
}

.chips button:hover {
	background: var(--mist);
	color: var(--ink);
}

.chips button[aria-pressed='true'] {
	background: var(--wash);
	color: var(--go-text);
	font-weight: 700;
}

@media (max-width: 599px) {
	.chips {
		flex-wrap: nowrap;
		margin-inline: -18px;
		padding: 2px 18px;
		overflow-x: auto;
		scrollbar-width: none;
	}

	.chips button {
		flex: none;
	}
}
</style>
