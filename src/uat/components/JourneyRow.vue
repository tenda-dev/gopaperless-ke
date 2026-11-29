<!--
  - SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<!-- One journey in the catalogue. The link works as a link; the parent may turn a plain click into a preview. -->
<template>
	<router-link v-slot="{ href }" :to="{ name: 'uatJourney', params: { journeyId: journey.id } }" custom>
		<a class="row"
			:class="{ active, planned: journey.status === 'planned' }"
			:href="href"
			:aria-current="active ? 'true' : undefined"
			@click="emit('pick', $event)">
			<span class="row__lead" aria-hidden="true">{{ numbered ? journey.coreOrder : '' }}</span>
			<span class="row__body">
				<span class="row__title">{{ journey.name }}<span v-if="journey.recommended" class="rec"><UiIcon :path="mdiStar" :size="13" />{{ t('libresign', 'Recommended start') }}</span></span>
				<span class="row__purpose">{{ journey.purpose }}</span>
				<span class="row__meta">
					<StatusBadge :status="journey.status" />
					<span v-if="!numbered">{{ journey.category }}</span>
					<span v-if="stepCount(journey)">{{ n('libresign', '%n step', '%n steps', stepCount(journey)) }}</span>
					<span v-if="journey.duration !== 'Not yet estimated'">{{ journey.duration }}</span>
				</span>
			</span>
			<UiIcon class="row__go" :path="mdiChevronRight" />
		</a>
	</router-link>
</template>

<script setup lang="ts">
import type { Journey } from '../types'

import { n, t } from '@nextcloud/l10n'

import { mdiChevronRight, mdiStar } from '@mdi/js'

import StatusBadge from './StatusBadge.vue'
import UiIcon from './UiIcon.vue'

import { stepCount } from '../lib/catalogue'

defineProps<{ journey: Journey, active?: boolean, numbered?: boolean }>()
const emit = defineEmits<{ pick: [event: MouseEvent] }>()
</script>

<style scoped>
.row {
	display: grid;
	grid-template-columns: 34px minmax(0, 1fr) 20px;
	align-items: start;
	gap: 12px;
	padding: 14px 10px 14px 8px;
	border-radius: var(--r-surface);
	text-decoration: none;
	transition: background .15s, box-shadow .2s var(--ease);
}

.row:hover {
	background: var(--mist);
}

.row.active {
	background: var(--paper);
	box-shadow: 0 0 0 1px var(--wash-line), var(--shadow-lift);
}

.row__lead {
	position: relative;
	display: grid;
	place-items: center;
	width: 28px;
	height: 28px;
	margin-inline-start: 3px;
	border-radius: 50%;
	font: 600 13px var(--display);
}

.row__lead:empty::after {
	content: '';
	width: 8px;
	height: 8px;
	border-radius: 50%;
	background: var(--line-strong);
}

.row__lead:not(:empty) {
	border: 2px solid var(--line-strong);
}

.row.active .row__lead:not(:empty) {
	border-color: var(--go);
	background: var(--go);
	color: #fff;
}

.row.active .row__lead:empty::after {
	background: var(--go);
}

.row__body {
	display: grid;
	gap: 3px;
}

.row__title {
	display: flex;
	flex-wrap: wrap;
	align-items: baseline;
	gap: 2px 10px;
	font: 600 16px/1.35 var(--display);
	letter-spacing: -.008em;
}

.row.planned .row__title {
	color: var(--slate);
}

.rec {
	display: inline-flex;
	align-items: center;
	gap: 3px;
	color: var(--go-text);
	font: 600 12.5px var(--body);
}

.row__purpose {
	color: var(--slate);
	font-size: 13.5px;
	line-height: 1.5;
}

.row__meta {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	gap: 2px 16px;
	margin-top: 3px;
	color: var(--slate);
	font-size: 12.5px;
}

.row__go {
	align-self: center;
	color: var(--faint);
	transition: transform .2s var(--ease);
}

.row:hover .row__go {
	transform: translateX(3px);
	color: var(--go-text);
}

@media (max-width: 859px) {
	.row {
		grid-template-columns: 30px minmax(0, 1fr) 20px;
		gap: 10px;
		padding-inline: 0;
	}

	.row__lead {
		width: 26px;
		height: 26px;
		margin-inline-start: 0;
	}
}
</style>
