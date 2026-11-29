<!--
  - SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<template>
	<div class="uat-page">
		<header class="uat-page-head">
			<h1>{{ t('libresign', 'Testing Journeys') }}</h1>
			<p>{{ t('libresign', 'Pick the journey that matches what you were asked to test.') }}</p>
		</header>

		<div class="tools">
			<SearchField v-model="query" class="tools__search" :label="t('libresign', 'Search journeys')" />
			<SegmentedControl v-model="status" class="tools__status" :label="t('libresign', 'Filter by status')" :options="statusOptions" />
			<button type="button"
				class="button-vue uat-iconbtn"
				aria-haspopup="dialog"
				:aria-label="t('libresign', 'What the statuses mean')"
				:title="t('libresign', 'What the statuses mean')"
				@click="helpOpen = true">
				<UiIcon :path="mdiHelpCircleOutline" />
			</button>
		</div>

		<div class="browse">
			<nav class="cats" :aria-label="t('libresign', 'Filter by category')">
				<button class="button-vue" v-for="entry in categories"
					:key="entry.value"
					type="button"
					:aria-pressed="category === entry.value"
					:class="{ zero: !entry.count }"
					@click="category = entry.value">
					<span>{{ entry.value === 'All' ? t('libresign', 'All journeys') : entry.value }}</span><span class="cats__n">{{ entry.count }}</span>
				</button>
			</nav>

			<div class="results">
				<p class="sr-only" role="status">{{ n('libresign', '%n journey shown', '%n journeys shown', ordered.length) }}</p>
				<template v-for="group in groups" :key="group.title">
					<section v-if="group.items.length" class="group">
						<header><h2>{{ group.title }}</h2><p class="muted">{{ group.text }}</p></header>
						<ul>
							<li v-for="journey in group.items" :key="journey.id" :class="{ selected: wide && journey.id === current?.id }">
								<JourneyRow :journey="journey"
									:numbered="group.numbered"
									:active="wide && journey.id === current?.id"
									@pick="pick($event, journey)" />
							</li>
						</ul>
					</section>
				</template>
				<EmptyState v-if="!ordered.length" :icon="mdiMagnifyClose" :title="t('libresign', 'No journeys match your search.')">
					{{ status === 'ready' && !counts.ready
						? t('libresign', 'No journey is Ready yet. Draft journeys can be read while their owners review them.')
						: t('libresign', 'Try fewer words, or clear the filters to see every journey.') }}
					<template #action>
						<button type="button" class="button-vue uat-btn" @click="reset">{{ t('libresign', 'Clear search and filters') }}</button>
					</template>
				</EmptyState>
			</div>

			<aside v-if="current && wide" class="side" :aria-label="t('libresign', 'Journey preview')">
				<JourneyPreview :key="current.id" :journey="current" />
			</aside>
		</div>

		<Drawer v-if="sheet" :title="t('libresign', 'Journey preview')" @close="sheet = null">
			<JourneyPreview :journey="sheet" />
		</Drawer>
		<ReadinessNotice v-if="helpOpen" @close="helpOpen = false" />
	</div>
</template>

<script setup lang="ts">
import type { CategoryFilter } from '../lib/filter'
import type { Journey } from '../types'

import { computed, ref } from 'vue'
import { useRouter } from 'vue-router'

import { n, t } from '@nextcloud/l10n'

import { mdiHelpCircleOutline, mdiMagnifyClose } from '@mdi/js'

import Drawer from '../components/Drawer.vue'
import EmptyState from '../components/EmptyState.vue'
import JourneyPreview from '../components/JourneyPreview.vue'
import JourneyRow from '../components/JourneyRow.vue'
import ReadinessNotice from '../components/ReadinessNotice.vue'
import SearchField from '../components/SearchField.vue'
import SegmentedControl from '../components/SegmentedControl.vue'
import UiIcon from '../components/UiIcon.vue'

import { useMedia, useQuery } from '../composables/useUi'
import { coreJourneys, journeys, supportingJourneys } from '../content'
import { countByStatus } from '../lib/catalogue'
import { filterJourneys } from '../lib/filter'
import { STATUS_LABELS } from '../lib/gating'
import { CATEGORIES } from '../types'

// Kept in the URL, so Back from a journey returns to the same place.
const router = useRouter()
const query = useQuery('q', '')
const category = useQuery('cat', 'All')
const status = useQuery('status', 'all')
const selected = useQuery('sel', '')
const wide = useMedia('(min-width: 1100px)')
const sheet = ref<Journey | null>(null)
const helpOpen = ref(false)
const counts = countByStatus()

const statusOptions = [
	{ value: 'all', label: t('libresign', 'All') },
	{ value: 'ready', label: STATUS_LABELS.ready },
	{ value: 'draft', label: STATUS_LABELS.draft },
	{ value: 'planned', label: STATUS_LABELS.planned },
]

const byStatusAndQuery = computed(() => filterJourneys(journeys, query.value, 'All')
	.filter((journey) => status.value === 'all' || journey.status === status.value))
const visible = computed(() => filterJourneys(byStatusAndQuery.value, '', category.value as CategoryFilter))
const categories = computed(() => ['All', ...CATEGORIES].map((value) => ({
	value,
	count: value === 'All' ? byStatusAndQuery.value.length : byStatusAndQuery.value.filter((journey) => journey.category === value).length,
})))

// Core journeys keep their canonical order; the rest stay grouped by category order.
const groups = computed(() => [
	{
		title: t('libresign', 'Core Customer Journeys'),
		text: t('libresign', 'Log in, register, send and sign, in that order.'),
		numbered: true,
		items: coreJourneys(visible.value),
	},
	{
		title: t('libresign', 'Supporting & Specialized Journeys'),
		text: t('libresign', 'Everything beyond the core route, in category order.'),
		numbered: false,
		items: CATEGORIES.flatMap((name) => supportingJourneys(visible.value).filter((journey) => journey.category === name)),
	},
])
const ordered = computed(() => groups.value.flatMap((group) => group.items))
const current = computed(() => ordered.value.find((journey) => journey.id === selected.value)
	?? ordered.value.find((journey) => journey.recommended) ?? ordered.value[0])

/** A first click previews; a click on the previewed journey, or a modified click, opens it. */
function pick(event: MouseEvent, journey: Journey): void {
	if (event.metaKey || event.ctrlKey || event.shiftKey || event.button !== 0) {
		return
	}
	event.preventDefault()
	if (!wide.value) {
		sheet.value = journey
	} else if (current.value?.id === journey.id) {
		router.push({ name: 'uatJourney', params: { journeyId: journey.id } })
	} else {
		selected.value = journey.id
	}
}

function reset(): void {
	router.replace({ query: {} })
}
</script>

<style scoped>
.tools { display: flex; flex-wrap: wrap; align-items: center; gap: 10px; margin-bottom: 24px; }

.tools__search { flex: 1 1 280px; }

.tools__status { width: 340px; }

.browse { display: grid; grid-template-columns: 178px minmax(0, 1fr); align-items: start; gap: 28px; }

.cats { position: sticky; top: 20px; display: grid; gap: 2px; }

.cats button { display: flex; justify-content: space-between; align-items: center; gap: 8px; min-height: 38px; padding: 6px 10px; border-radius: var(--r-control); color: var(--slate); font-size: 13.5px; font-weight: 500; line-height: 1.3; text-align: start; cursor: pointer; transition: background .15s, color .15s; }

.cats button:hover { background: var(--mist); color: var(--ink); }

.cats button[aria-pressed='true'] { background: var(--wash); color: var(--go-text); font-weight: 700; }

.cats button.zero { opacity: .55; }

.cats__n { font-variant-numeric: tabular-nums; font-size: 12.5px; }

.group + .group { margin-top: 34px; }

.group header { margin-bottom: 8px; }

.group h2 { font-size: 17px; }

.group header p { font-size: 13.5px; }

ul { list-style: none; }

li + li { border-top: 1px solid var(--line); }

/* The selected card has its own outline, so hide the divider above and below it.
   Transparent, not removed, so nothing shifts by a pixel. */
li.selected, li.selected + li { border-top-color: transparent; }

.side { position: sticky; top: 20px; max-height: calc(100dvh - var(--bar) - 40px); overflow: auto; padding: 22px; border-radius: var(--r-stage); background: var(--mist); overscroll-behavior: contain; }
@media (min-width: 1100px) { .browse { grid-template-columns: 168px minmax(0, 1fr) 320px; } }
@media (max-width: 859px) {
	.tools__search { flex-basis: 100%; }
	.tools__status { flex: 1; width: auto; min-width: 0; }
	.browse { display: block; }
	.cats { position: static; display: flex; gap: 6px; margin: -8px -18px 18px; padding: 4px 18px; overflow-x: auto; scrollbar-width: none; }
	.cats button { flex: none; gap: 8px; min-height: 40px; padding: 6px 13px; border: 1px solid var(--line-strong); white-space: nowrap; }
	.cats button[aria-pressed='true'] { border-color: var(--go); }
}
</style>
