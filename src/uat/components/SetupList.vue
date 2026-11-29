<!--
  - SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<!-- Prerequisites, preparation and test data: in the overview, and on demand from inside the steps. -->
<template>
	<div class="setup">
		<section v-for="group in groups" :key="group.title">
			<h3>{{ group.title }}</h3>
			<ul>
				<li v-for="item in group.items" :key="item"><RichText :text="item" /></li>
			</ul>
		</section>
		<p v-if="!groups.length" class="muted">{{ t('libresign', 'No setup has been defined for this journey yet.') }}</p>
	</div>
</template>

<script setup lang="ts">
import type { Journey } from '../types'

import { computed } from 'vue'

import { t } from '@nextcloud/l10n'

import RichText from './RichText.vue'

const props = defineProps<{ journey: Journey }>()
const groups = computed(() => [
	{ title: t('libresign', 'What you need'), items: props.journey.prerequisites },
	{ title: t('libresign', 'How to prepare'), items: props.journey.preparation },
	{ title: t('libresign', 'Test data'), items: props.journey.testData ?? [] },
].filter((group) => group.items.length))
</script>

<style scoped>
.setup {
	display: grid;
	gap: 24px;
}

h3 {
	margin-bottom: 4px;
}

ul {
	margin: 0;
	padding: 0;
	list-style: none;
}

li {
	position: relative;
	padding: 9px 0 9px 20px;
	border-top: 1px solid var(--line);
}

li:first-child {
	border-top: 0;
}

li::before {
	content: '';
	position: absolute;
	inset-inline-start: 2px;
	top: 18px;
	width: 6px;
	height: 6px;
	border-radius: 50%;
	background: var(--faint);
}
</style>
