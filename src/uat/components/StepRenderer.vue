<!--
  - SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<!-- Before you act → Do this → You should see → Also check → Something else
     happened? The two halves are joined: the result belongs to this action. -->
<template>
	<div class="body">
		<aside v-if="before.length" class="before" :aria-label="t('libresign', 'Before you act')">
			<h3><UiIcon :path="mdiHandBackLeftOutline" :size="18" />{{ t('libresign', 'Before you act') }}</h3>
			<CalloutBlock v-for="(note, i) in before" :key="`before-${i}`" :tone="note.kind" :text="note.text" />
		</aside>

		<div class="pair">
			<section class="half half--do">
				<span class="half__node" aria-hidden="true"><UiIcon :path="mdiCursorDefaultClickOutline" :size="18" /></span>
				<h3>{{ t('libresign', 'Do this') }}</h3>
				<RichText class="half__text" :text="step.instruction" />
				<dl v-if="data?.length" class="data">
					<dt>{{ t('libresign', 'Test data for this step') }}</dt>
					<dd v-for="line in data" :key="line"><RichText :text="line" /></dd>
				</dl>
			</section>
			<ExpectedResultBlock :text="step.expected" />
		</div>

		<section v-if="notes.checks.length" class="note">
			<h3><UiIcon :path="mdiCheckboxMarkedCircleOutline" :size="18" />{{ t('libresign', 'Also check') }}</h3>
			<CalloutBlock v-for="(note, i) in notes.checks" :key="`check-${i}`" tone="checkpoint" :text="note.text" />
		</section>
		<section v-for="(note, i) in notes.tips" :key="`tip-${i}`" class="note">
			<h3><UiIcon :path="mdiLightbulbOutline" :size="18" />{{ t('libresign', 'Tip') }}</h3>
			<CalloutBlock tone="tip" :text="note.text" />
		</section>
		<figure v-for="(shot, i) in notes.screenshots" :key="`shot-${i}`" class="shot">
			<img :src="resolveAsset(shot.asset.src)" :alt="shot.asset.alt" loading="lazy">
			<figcaption v-if="shot.asset.caption">{{ shot.asset.caption }}</figcaption>
		</figure>
		<p v-for="(link, i) in notes.links" :key="`link-${i}`" class="note">
			<a class="uat-link" :href="link.href" target="_blank" rel="noopener noreferrer">{{ link.label }}</a>
		</p>

		<div class="fail" :class="{ open: failOpen }">
			<button class="button-vue" type="button" :aria-expanded="failOpen" :aria-controls="panelId" @click="failOpen = !failOpen">
				<UiIcon :path="mdiAlertCircleOutline" />
				<span>{{ t('libresign', 'Something else happened?') }}</span>
				<small v-if="notes.troubleshooting.length">{{ n('libresign', '%n note for this step', '%n notes for this step', notes.troubleshooting.length) }}</small>
				<UiIcon class="fail__chev" :path="mdiChevronDown" />
			</button>
			<div :id="panelId" class="fold">
				<div :inert="!failOpen">
					<div class="fail__body">
						<CalloutBlock v-for="(note, i) in notes.troubleshooting" :key="`trouble-${i}`" tone="troubleshooting" :text="note.text" />
						<template v-if="tracking">
							<ol>
								<li>{{ t('libresign', 'In the checklist row {id}, fill in Actual Result, Status and Tester Notes.', { id: testId(step) }) }}</li>
								<li>{{ t('libresign', 'Report the finding through the team’s existing Plane process, with the Test ID.') }}</li>
								<li>{{ t('libresign', 'If you are not sure where it belongs, ask the feature owner: {owner}.', { owner: ownerName }) }}</li>
							</ol>
							<router-link class="uat-link" :to="{ name: 'uatGuide', query: { s: 'what-a-useful-finding-contains' } }">
								{{ t('libresign', 'What a useful finding contains') }}
							</router-link>
						</template>
						<p v-else>{{ t('libresign', 'These steps are not open for testing, so do not record results against them. Questions about this feature go to its owner: {owner}.', { owner: ownerName }) }}</p>
					</div>
				</div>
			</div>
		</div>
	</div>
</template>

<script setup lang="ts">
import type { Step } from '../types'

import { computed, ref, useId } from 'vue'

import { n, t } from '@nextcloud/l10n'

import {
	mdiAlertCircleOutline,
	mdiCheckboxMarkedCircleOutline,
	mdiChevronDown,
	mdiCursorDefaultClickOutline,
	mdiHandBackLeftOutline,
	mdiLightbulbOutline,
} from '@mdi/js'

import CalloutBlock from './CalloutBlock.vue'
import ExpectedResultBlock from './ExpectedResultBlock.vue'
import RichText from './RichText.vue'
import UiIcon from './UiIcon.vue'

import { ownerForFeature } from '../content'
import { ownerView } from '../lib/catalogue'
import { testId } from '../lib/checklist'
import { resolveAsset } from '../lib/resolveAsset'
import { stepNotes } from '../lib/stepNotes'

const props = defineProps<{ step: Step, tracking?: boolean, data?: string[] }>()
const failOpen = ref(false)
const panelId = useId()

const notes = computed(() => stepNotes(props.step))
const before = computed(() => [...notes.value.warnings, ...notes.value.preconditions])
const ownerName = computed(() => ownerView((props.step.featureId && ownerForFeature(props.step.featureId)?.id) || 'unconfirmed').name)
</script>

<style scoped>
.body {
	display: grid;
	gap: 14px;
}

/* Labels, not titles: Inter, so Space Grotesk stays for titles. */
h3 {
	display: flex;
	align-items: center;
	gap: 7px;
	font: 600 13px/16px var(--body);
	letter-spacing: 0;
}

.before {
	padding: 14px 18px;
	border: 1px solid var(--amber-line);
	border-radius: var(--r-surface);
	background: var(--amber-wash);
	font-size: 14px;
}

.before h3 {
	color: var(--amber-text);
	margin-bottom: 4px;
}

.before p+p {
	margin-top: 8px;
}

.pair {
	overflow: hidden;
	border: 1px solid var(--line);
	border-radius: var(--r-stage);
	background: var(--paper);
	box-shadow: var(--shadow-lift);
}

.half {
	position: relative;
	padding: 22px 26px 24px 74px;
}

.half__node {
	position: absolute;
	z-index: 1;
	top: 18px;
	inset-inline-start: 22px;
	display: grid;
	place-items: center;
	width: 34px;
	height: 34px;
	border-radius: 50%;
}

.half--do .half__node {
	background: var(--ink);
	color: #fff;
}

.half--see .half__node {
	background: var(--go);
	color: #fff;
}

.half--do::after {
	content: '';
	position: absolute;
	top: 54px;
	bottom: -20px;
	inset-inline-start: 38px;
	width: 2px;
	background: linear-gradient(var(--ink), var(--go));
}

.half--see {
	border-top: 1px solid var(--wash-line);
	background: var(--wash);
}

.half>h3 {
	padding-top: 5px;
}

/* centres the label on the 34px node */

.half--do h3 {
	color: var(--ink);
}

.half--see h3 {
	color: var(--go-text);
}

.half__text {
	max-width: 60ch;
	margin-top: 8px;
	font-size: 18px;
	line-height: 1.55;
}

.body :deep(strong) {
	font-weight: 600;
}

/* one bold weight, never heavier than the title */

.half__text :deep(code) {
	background: var(--paper);
	border: 1px solid var(--line-strong);
}

.data {
	margin: 16px 0 0;
	padding: 10px 14px;
	border-radius: var(--r-control);
	background: var(--mist);
	font-size: 13.5px;
}

.data dt {
	font-weight: 600;
}

.data dd {
	margin: 2px 0 0;
	color: var(--slate);
}

.note {
	padding: 4px 18px;
	font-size: 14px;
}

.note p {
	margin-top: 3px;
	color: var(--slate);
}

.fail {
	border: 1px solid var(--line);
	border-radius: var(--r-surface);
	transition: border-color .2s;
}

.fail.open {
	border-color: var(--line-strong);
}

.fail>button {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	gap: 4px 10px;
	width: 100%;
	min-height: 50px;
	padding: 10px 14px 10px 16px;
	border: 0;
	border-radius: var(--r-surface);
	background: none;
	color: inherit;
	font-size: 14px;
	font-weight: 600;
	text-align: start;
	cursor: pointer;
}

.fail>button:hover {
	background: var(--mist);
}

.fail small {
	color: var(--slate);
	font-weight: 400;
	font-size: 12.5px;
}

.fail__chev {
	margin-inline-start: auto;
	color: var(--slate);
	transition: transform .24s var(--ease);
}

.fail.open .fail__chev {
	transform: rotate(180deg);
}

.fold {
	display: grid;
	grid-template-rows: 0fr;
	transition: grid-template-rows .26s var(--ease);
}

.fail.open .fold {
	grid-template-rows: 1fr;
}

.fold>div {
	min-height: 0;
	overflow: hidden;
}

.fail__body {
	padding: 2px 18px 18px;
	font-size: 14px;
}

.fail__body :deep(.uat-callout--troubleshooting) {
	margin-bottom: 12px;
	padding: 10px 14px;
	border-radius: var(--r-control);
	background: var(--mist);
}

.fail ol {
	margin: 0 0 12px;
	padding-inline-start: 20px;
}

.fail li {
	margin-bottom: 6px;
}

@media (max-width: 599px) {
	.half {
		padding: 16px 16px 20px;
	}

	.half__node {
		position: static;
		float: inline-start;
		width: 28px;
		height: 28px;
		margin-inline-end: 10px;
	}

	.half>h3 {
		min-height: 28px;
		padding-top: 0;
	}

	.half--do::after {
		display: none;
	}

	.half__text {
		clear: both;
		padding-top: 4px;
		font-size: 16.5px;
	}
}

.shot img {
	max-width: 100%;
	border: 1px solid var(--line);
	border-radius: var(--r-control);
}

.shot figcaption {
	color: var(--slate);
	font-size: 12.5px;
}
</style>
