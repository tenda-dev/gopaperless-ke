<!--
  - SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<template>
	<div class="uat-page downloads">
		<header class="uat-page-head">
			<h1>{{ t('libresign', 'Test Downloads') }}</h1>
			<p>
				{{ t('libresign', 'Each Ready journey has an Excel checklist with one row per step. It is created in your browser, and nothing you enter in it is sent back.') }}
				<button type="button" class="button-vue uat-link" @click="showAnatomy">{{ t('libresign', 'What is in a checklist') }}</button>
			</p>
		</header>

		<section aria-labelledby="avail-title">
			<h2 id="avail-title">{{ t('libresign', 'Available now') }}</h2>
			<ul v-if="available.length" class="files">
				<li v-for="journey in available" :key="journey.id">
					<span class="files__icon"><UiIcon :path="mdiFileExcelOutline" :size="22" /></span>
					<span class="files__text">
						<router-link :to="{ name: 'uatJourney', params: { journeyId: journey.id } }">{{ journey.name }}</router-link>
						<small>{{ n('libresign', '%n row', '%n rows', stepCount(journey)) }} · {{ checklistFileName(journey) }}</small>
					</span>
					<DownloadButton :journey="journey" :label="t('libresign', 'Download')" />
				</li>
			</ul>
			<div v-else class="none">
				<span class="none__icon"><UiIcon :path="mdiTrayArrowDown" :size="26" /></span>
				<div>
					<h3>{{ t('libresign', 'No checklists are available yet.') }}</h3>
					<p>{{ t('libresign', 'A checklist opens when the journey’s owner has reviewed it and it is marked Ready.') }}</p>
				</div>
				<router-link class="uat-btn" :to="{ name: 'uatJourneys' }">{{ t('libresign', 'Browse journeys') }}</router-link>
			</div>
		</section>

		<section ref="anatomy" class="anatomy" tabindex="-1" aria-labelledby="anatomy-title">
			<div>
				<h2 id="anatomy-title">{{ t('libresign', 'What is in a checklist') }}</h2>
				<p class="muted">{{ t('libresign', 'You fill in three columns. Everything else comes from the journey, and the Test ID matches the one shown beside each step.') }}</p>
			</div>
			<ul class="legend">
				<li><i class="k k--given" />{{ t('libresign', 'Filled in for you') }}</li>
				<li><i class="k k--yours" />{{ t('libresign', 'You fill in') }}</li>
			</ul>
			<div class="sheetwrap" tabindex="0" role="region" :aria-label="t('libresign', 'Checklist columns, scrolls sideways')">
				<table>
					<caption class="sr-only">{{ t('libresign', 'Illustration of the checklist layout with an empty example row') }}</caption>
					<thead><tr><th v-for="column in CHECKLIST_COLUMNS" :key="column.header" scope="col" :class="{ yours: YOURS.includes(column.header) }">{{ column.header }}</th></tr></thead>
					<tbody><tr><td v-for="(column, i) in CHECKLIST_COLUMNS" :key="column.header" :class="{ yours: YOURS.includes(column.header) }">{{ example[i] }}</td></tr></tbody>
				</table>
			</div>
			<p class="muted fine">
				{{ t('libresign', 'The Status column is a dropdown: {statuses}.', { statuses: TEST_STATUSES.join(', ') }) }}
				{{ t('libresign', 'Each step’s warnings and notes are written into its Test Step and Expected Result cells. Prerequisites, preparation and test data are on a second tab, “{tab}”.', { tab: SETUP_SHEET_NAME }) }}
			</p>
		</section>

		<section v-if="pending.length" aria-labelledby="pending-title">
			<h2 id="pending-title">{{ t('libresign', 'Not yet available') }}</h2>
			<details v-for="group in pending" :key="group.status" class="pending">
				<summary>
					<UiIcon :path="mdiChevronRight" :size="18" />
					<StatusBadge :status="group.status" />
					<span>{{ n('libresign', '%n journey', '%n journeys', group.items.length) }}</span>
					<small>{{ group.reason }}</small>
				</summary>
				<ul>
					<li v-for="journey in group.items" :key="journey.id">
						<router-link :to="{ name: 'uatJourney', params: { journeyId: journey.id } }">{{ journey.name }}<UiIcon :path="mdiChevronRight" :size="18" /></router-link>
					</li>
				</ul>
			</details>
		</section>
	</div>
</template>

<script setup lang="ts">
import type { JourneyStatus } from '../types'

import { ref } from 'vue'

import { n, t } from '@nextcloud/l10n'

import { mdiChevronRight, mdiFileExcelOutline, mdiTrayArrowDown } from '@mdi/js'

import DownloadButton from '../components/DownloadButton.vue'
import StatusBadge from '../components/StatusBadge.vue'
import UiIcon from '../components/UiIcon.vue'

import { prefersReducedMotion } from '../composables/useUi'
import { journeys } from '../content'
import { stepCount } from '../lib/catalogue'
import { CHECKLIST_COLUMNS, checklistFileName, SETUP_SHEET_NAME } from '../lib/checklist'
import { canDownload } from '../lib/gating'
import { TEST_STATUSES } from '../types'

const YOURS = ['Actual Result', 'Status', 'Tester Notes']
// Placeholders that describe each column. Deliberately not a real test row.
const example = ['GP-UAT-…', 'Scenario name', 'Notes and what to do', 'What you should see', '', 'Not Started', '', 'F-…', 'Owner team']

const anatomy = ref<HTMLElement>()
function showAnatomy(): void {
	const el = anatomy.value
	if (!el) {
		return
	}
	// Scroll our own scroller only. scrollIntoView() walks every scrollable
	// ancestor, and when the section sits too low for .uat-main to bring it to
	// the top it propagates to Nextcloud's fixed #content-vue wrapper, shifting
	// the whole viewport and exposing the instance background underneath.
	const scroller = el.closest<HTMLElement>('.uat-main')
	if (scroller) {
		const top = scroller.scrollTop + el.getBoundingClientRect().top - scroller.getBoundingClientRect().top - 12
		scroller.scrollTo({ top: Math.max(0, top), behavior: prefersReducedMotion() ? 'auto' : 'smooth' })
	}
	el.focus({ preventScroll: true })
}

const available = journeys.filter(canDownload)
const closed = journeys.filter((journey) => !canDownload(journey))
const REASONS: Record<JourneyStatus, string> = {
	ready: t('libresign', 'No steps to export.'),
	draft: t('libresign', 'Waiting for owner review.'),
	planned: t('libresign', 'No checklist yet.'),
}
const pending = (['ready', 'draft', 'planned'] as JourneyStatus[])
	.map((status) => ({ status, reason: REASONS[status], items: closed.filter((journey) => journey.status === status) }))
	.filter((group) => group.items.length)
</script>

<style scoped>
.uat-page { width: min(960px, 100%); }

section + section { margin-top: 48px; }

.files { margin: 14px 0 0; padding: 0; list-style: none; border-top: 1px solid var(--line); }

.files li { display: grid; grid-template-columns: 44px minmax(0, 1fr) auto; align-items: center; gap: 14px; padding: 14px 4px; border-bottom: 1px solid var(--line); }

.files__icon { display: grid; place-items: center; width: 44px; height: 44px; border-radius: 12px; background: var(--wash); color: var(--go-text); }

.files__text { display: grid; }

.files__text a { font: 600 15.5px/1.4 var(--display); text-decoration: none; }

.files__text a:hover { color: var(--go-text); }

.files__text small { color: var(--slate); font-size: 12.5px; }

.none { display: grid; grid-template-columns: auto minmax(0, 1fr) auto; align-items: center; gap: 18px; margin-top: 14px; padding: 22px; border: 1px dashed var(--line-strong); border-radius: var(--r-stage); }

.none__icon { display: grid; place-items: center; width: 52px; height: 52px; border-radius: 50%; background: var(--sunken); color: var(--slate); }

.none p { max-width: 56ch; color: var(--slate); font-size: 14px; }

.anatomy { padding: 24px; border-radius: var(--r-stage); background: var(--mist); }

.anatomy > div:first-child p { margin-top: 4px; }

.legend { display: flex; flex-wrap: wrap; gap: 4px 20px; margin: 16px 0 8px; padding: 0; list-style: none; font-size: 12.5px; }

.legend li { display: flex; align-items: center; gap: 7px; }

.k { width: 14px; height: 14px; border: 1px solid var(--line-strong); border-radius: 4px; }

.k--given { background: var(--sunken); }

.k--yours { border-color: var(--go); background: var(--wash); }

.sheetwrap { overflow-x: auto; border: 1px solid var(--line-strong); border-radius: var(--r-control); background: var(--paper); }

table { width: 100%; min-width: 880px; border-collapse: collapse; font-size: 12.5px; }

th, td { padding: 10px 12px; border-inline-end: 1px solid var(--line); text-align: start; vertical-align: top; }

th { background: var(--sunken); font-weight: 600; white-space: nowrap; }

td { height: 54px; border-top: 1px solid var(--line); color: var(--slate); }

th.yours { background: #d9f1e5; color: #07532f; }

td.yours { background: var(--wash); }

.fine { margin-top: 12px; font-size: 13px; }

#pending-title { margin-bottom: 12px; }

.pending { border-top: 1px solid var(--line); }

.pending:last-child { border-bottom: 1px solid var(--line); }

.pending summary { display: flex; flex-wrap: wrap; align-items: center; gap: 4px 12px; min-height: 52px; padding: 8px 4px; cursor: pointer; list-style: none; font-size: 14px; }

.pending summary:hover { background: var(--mist); }

.pending summary > .uat-icon { transition: transform .2s var(--ease); }

.pending[open] summary > .uat-icon { transform: rotate(90deg); }

.pending small { color: var(--slate); }

.pending ul { margin: 0; padding: 0 0 10px 34px; list-style: none; animation: uat-fade .2s var(--ease); }

.pending a { display: flex; align-items: center; justify-content: space-between; gap: 10px; min-height: 40px; font-size: 14px; text-decoration: none; }

.pending a:hover { color: var(--go-text); }
@media (max-width: 699px) {
	.none { grid-template-columns: 1fr; justify-items: start; }
	.anatomy { margin-inline: -4px; padding: 18px 14px; }
	.files li { grid-template-columns: 44px minmax(0, 1fr); }
	.files li :deep(.uat-btn) { grid-column: 1 / -1; }
}

.downloads.uat-page { width: min(960px, 100%); }

ul { list-style: none; }

.files__text small { overflow-wrap: anywhere; }
</style>
