<!--
  - SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<!-- The route through a journey: scenarios, then the steps of the open one.
     "Viewed" marks exist only in guided testing, and never mean a step passed. -->
<template>
	<ol class="route">
		<li v-for="scenario in journey.scenarios" :key="scenario.id" class="scn">
			<button type="button" class="button-vue scn__head" :aria-expanded="open === scenario.id" @click="open = open === scenario.id ? '' : scenario.id">
				<span class="scn__name">{{ scenario.name }}<small>{{ meta(scenario) }}</small></span>
				<UiIcon class="scn__chev" :path="mdiChevronDown" :size="18" />
				<span v-if="tracking" class="scn__bar" aria-hidden="true"><i :style="{ width: `${doneIn(scenario) / scenario.steps.length * 100}%` }" /></span>
			</button>
			<div class="fold" :class="{ open: open === scenario.id }">
				<ol :inert="open !== scenario.id">
					<li v-for="step in scenario.steps" :key="step.id">
						<button type="button"
							class="button-vue stp"
							:class="{ done: tracking && done.has(step.id) }"
							:aria-current="step.id === currentId ? 'step' : undefined"
							@click="emit('select', step.id)">
							<span class="stp__node" aria-hidden="true"><UiIcon v-if="tracking && done.has(step.id) && step.id !== currentId" :path="mdiCheck" :size="12" /></span>
							<span>{{ step.title }}<span v-if="tracking && done.has(step.id)" class="sr-only"> {{ t('libresign', '(viewed)') }}</span></span>
						</button>
					</li>
				</ol>
			</div>
		</li>
	</ol>
</template>

<script setup lang="ts">
import type { Journey, Scenario } from '../types'

import { ref, watch } from 'vue'

import { n, t } from '@nextcloud/l10n'

import { mdiCheck, mdiChevronDown } from '@mdi/js'

import UiIcon from './UiIcon.vue'

const props = defineProps<{ journey: Journey, currentId: string, done: Set<string>, tracking: boolean }>()
const emit = defineEmits<{ select: [id: string] }>()

const scenarioOf = (id: string) => props.journey.scenarios.find((scenario) => scenario.steps.some((step) => step.id === id))?.id ?? ''
const open = ref(scenarioOf(props.currentId))
watch(() => props.currentId, (id) => { open.value = scenarioOf(id) })

const doneIn = (scenario: Scenario) => scenario.steps.filter((step) => props.done.has(step.id)).length
const meta = (scenario: Scenario) => props.tracking
	? t('libresign', '{viewed} of {total} steps viewed', { viewed: doneIn(scenario), total: scenario.steps.length })
	: n('libresign', '%n step', '%n steps', scenario.steps.length)
</script>

<style scoped>
ol {
	margin: 0;
	padding: 0;
	list-style: none;
}

.scn+.scn {
	border-top: 1px solid var(--line);
}

.scn__head {
	display: grid;
	grid-template-columns: minmax(0, 1fr) 18px;
	align-items: center;
	gap: 6px 8px;
	width: 100%;
	padding: 12px 8px;
	border: 0;
	background: none;
	color: inherit;
	text-align: start;
	cursor: pointer;
	border-radius: 8px;
}

.scn__head:hover {
	background: rgb(255 255 255 / .7);
}

.scn__name {
	font: 600 13.5px/1.4 var(--display);
}

.scn__name small {
	display: block;
	color: var(--slate);
	font: 400 12px var(--body);
}

.scn__chev {
	color: var(--slate);
	transition: transform .24s var(--ease);
}

.scn__head[aria-expanded='true'] .scn__chev {
	transform: rotate(180deg);
}

.scn__bar {
	grid-column: 1 / -1;
	height: 3px;
	overflow: hidden;
	border-radius: 2px;
	background: var(--line);
}

.scn__bar i {
	display: block;
	height: 100%;
	background: var(--signal);
	transition: width .35s var(--ease);
}

.fold {
	display: grid;
	grid-template-rows: 0fr;
	transition: grid-template-rows .26s var(--ease);
}

.fold.open {
	grid-template-rows: 1fr;
}

.fold>ol {
	min-height: 0;
	overflow: hidden;
}

.fold li {
	position: relative;
}

.fold li:not(:last-child)::after {
	content: '';
	position: absolute;
	top: 27px;
	bottom: -9px;
	inset-inline-start: 17px;
	width: 2px;
	background: var(--line-strong);
}

.fold li:last-child {
	margin-bottom: 10px;
}

.stp {
	display: grid;
	grid-template-columns: 20px minmax(0, 1fr);
	align-items: start;
	gap: 10px;
	width: 100%;
	padding: 8px 8px;
	border: 0;
	border-radius: 9px;
	background: none;
	color: var(--slate);
	font-size: 13px;
	line-height: 1.45;
	text-align: start;
	cursor: pointer;
	transition: background .15s, color .15s;
}

.stp:hover {
	background: rgb(255 255 255 / .8);
	color: var(--ink);
}

.stp:focus-visible {
	outline-offset: -2px;
}

.stp__node {
	position: relative;
	z-index: 1;
	display: grid;
	place-items: center;
	width: 14px;
	height: 14px;
	margin: 2px 0 0 3px;
	border: 2px solid var(--line-strong);
	border-radius: 50%;
	background: var(--paper);
	transition: all .2s var(--ease);
}

.stp.done .stp__node {
	width: 16px;
	height: 16px;
	margin-inline-start: 2px;
	border-color: var(--signal);
	background: var(--signal);
	color: #fff;
}

.stp[aria-current] {
	background: var(--paper);
	box-shadow: var(--shadow-soft);
	color: var(--ink);
	font-weight: 600;
}

.stp[aria-current] .stp__node {
	width: 16px;
	height: 16px;
	margin-inline-start: 2px;
	border: 5px solid var(--go);
	background: var(--paper);
}
</style>
