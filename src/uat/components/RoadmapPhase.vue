<!--
  - SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<!-- The line style carries the commitment: solid is available, dashed is planned, dotted is only an idea. -->
<template>
	<li class="phase" :class="`is-${phase.state}`">
		<span class="node" aria-hidden="true"><UiIcon v-if="phase.state === 'available'" :path="mdiCheck" :size="18" /></span>
		<div class="phase__body">
			<p class="phase__state">{{ STATE_LABELS[phase.state] }}</p>
			<h2>{{ phase.title }}</h2>
			<p class="muted">{{ phase.summary }}</p>
			<ul><li v-for="item in phase.items" :key="item">{{ item }}</li></ul>
		</div>
	</li>
</template>

<script setup lang="ts">
import type { Phase } from '../content/roadmap'

import { t } from '@nextcloud/l10n'

import { mdiCheck } from '@mdi/js'

import UiIcon from './UiIcon.vue'

defineProps<{ phase: Phase }>()

const STATE_LABELS: Record<Phase['state'], string> = {
	available: t('libresign', 'Available now'),
	planned: t('libresign', 'Planned: not available yet'),
	future: t('libresign', 'Future idea: not committed'),
}
</script>

<style scoped>
.phase {
	position: relative;
	display: grid;
	grid-template-columns: 34px minmax(0, 1fr);
	gap: 22px;
	padding-bottom: 22px;
}

.phase:not(:last-child)::after {
	content: '';
	position: absolute;
	top: 58px;
	bottom: -12px;
	inset-inline-start: 16px;
	border-inline-start: 2px dashed var(--line-strong);
}

.phase.is-available::after {
	border-inline-start: 3px solid var(--signal);
}

.phase.is-planned::after {
	border-inline-start-style: dotted;
	border-inline-start-width: 3px;
}

.node {
	display: grid;
	place-items: center;
	width: 34px;
	height: 34px;
	margin-top: 18px;
	border-radius: 50%;
}

.is-available .node {
	background: var(--go);
	color: #fff;
}

.is-planned .node {
	border: 2px dashed var(--faint);
}

.is-future .node {
	border: 3px dotted var(--line-strong);
}

.phase__body {
	padding: 20px 26px 22px;
	border-radius: var(--r-stage);
}

.is-available .phase__body {
	box-shadow: 0 0 0 1px var(--wash-line), var(--shadow-lift);
}

.is-planned .phase__body {
	background: var(--mist);
}

.is-future .phase__body {
	border: 1px dashed var(--line-strong);
}

.phase__state {
	margin-bottom: 2px;
	color: var(--slate);
	font-size: 13px;
	font-weight: 600;
}

.is-available .phase__state {
	color: var(--go-text);
}

.phase__body h2 {
	margin-bottom: 4px;
}

.phase__body ul {
	margin-top: 14px;
	padding-inline-start: 18px;
	list-style: disc;
}

.phase__body li {
	margin-bottom: 5px;
}

@media (max-width: 599px) {
	.phase {
		grid-template-columns: 24px minmax(0, 1fr);
		gap: 12px;
	}

	.node {
		width: 24px;
		height: 24px;
	}

	.phase:not(:last-child)::after {
		top: 48px;
		inset-inline-start: 11px;
	}

	.phase__body {
		padding: 16px;
	}
}
</style>
