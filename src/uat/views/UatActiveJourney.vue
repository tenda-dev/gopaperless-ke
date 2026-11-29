<!--
  - SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<!-- The stepped view. Under /run it is guided testing (Ready only, with "viewed"
     marks and a finish). Under /steps it only reads: no progress, no finish. -->
<template>
	<div v-if="journey" class="ws" :class="{ 'ws--read': !tracking }">
		<div class="top">
			<router-link class="uat-iconbtn"
				:aria-label="t('libresign', 'Exit to overview')"
				:title="t('libresign', 'Exit to overview')"
				:to="{ name: 'uatJourney', params: { journeyId: journey.id } }">
				<UiIcon :path="mdiArrowLeft" />
			</router-link>
			<div class="top__name">
				<strong>{{ journey.name }}</strong>
				<StatusBadge :status="journey.status" />
			</div>
			<SegmentedControl v-model="layout" class="top__mode" :label="t('libresign', 'Step layout')" :options="layoutOptions" />
			<button type="button" class="button-vue uat-btn setupbtn" aria-haspopup="dialog" @click="setupOpen = true">
				<UiIcon :path="mdiClipboardListOutline" :size="18" /><span>{{ t('libresign', 'Setup') }}</span>
			</button>
			<!-- Where you are in the steps, on both routes. It never means anything passed. -->
			<div class="top__progress"
				role="progressbar"
				:aria-valuenow="index + 1"
				aria-valuemin="1"
				:aria-valuemax="flat.length"
				:aria-label="tracking ? t('libresign', 'Position in journey') : t('libresign', 'Reading position')">
				<i :style="{ width: `${(index + 1) / flat.length * 100}%` }" />
			</div>
		</div>

		<p v-if="!tracking" class="draftnote" role="note">
			<strong>{{ t('libresign', 'Draft — not yet verified.') }}</strong>
			{{ t('libresign', 'Read only. Do not record results against these steps.') }}
		</p>

		<aside class="rail" :aria-label="t('libresign', 'Scenarios and steps')">
			<Stepper :journey="journey" :current-id="current.step.id" :done="done" :tracking="tracking" @select="select" />
		</aside>

		<div ref="stage" class="stage">
			<div class="stage__inner">
				<section v-if="finished" class="end" role="status">
					<span class="end__mark"><UiIcon :path="mdiFlagCheckered" :size="28" /></span>
					<h1 ref="heading" tabindex="-1">{{ t('libresign', 'You have reached the end of this journey') }}</h1>
					<p class="muted">{{ t('libresign', 'Record each step’s result in the Excel checklist, and report findings through the team’s WhatsApp group.') }}</p>
					<div class="end__actions">
						<DownloadButton :journey="journey" primary />
						<router-link class="uat-btn" :to="{ name: 'uatGuide', query: { s: '6-report' } }">{{ t('libresign', 'How to report') }}</router-link>
						<button type="button" class="button-vue uat-btn uat-btn--quiet" @click="restart">{{ t('libresign', 'Start again') }}</button>
						<router-link class="uat-btn uat-btn--quiet" :to="{ name: 'uatJourneys' }">{{ t('libresign', 'Back to Testing Journeys') }}</router-link>
					</div>
				</section>

				<article v-else-if="mode === 'step'" :key="current.step.id" class="one">
					<p class="where">{{ current.scenario.name }}</p>
					<p v-if="current.scenario.steps[0].id === current.step.id" class="summary">{{ current.scenario.summary }}</p>
					<h1 ref="heading" tabindex="-1">{{ current.step.title }}</h1>
					<div class="idline">
						<TestId :id="testId(current.step)" />
						<span class="muted">{{ tracking ? t('libresign', 'Your row in the checklist') : t('libresign', 'Row ID once this journey is Ready') }}</span>
					</div>
					<StepRenderer :step="current.step" :tracking="tracking" :data="testDataFor(journey, current.step)" />
					<router-link v-if="feature" class="feature" :to="{ name: 'uatFeatures', query: { f: feature.id } }">
						<OwnerChip :id="feature.ownerId" />
						<span><small>{{ t('libresign', 'Feature and owner') }}</small><strong>{{ feature.name }}</strong><small>{{ ownerView(feature.ownerId).team }}</small></span>
						<UiIcon :path="mdiChevronRight" />
					</router-link>
				</article>

				<section v-else :key="`all-${current.scenario.id}`">
					<h1 ref="heading" tabindex="-1">{{ current.scenario.name }}</h1>
					<p class="summary">{{ current.scenario.summary }}</p>
					<ol class="sheet">
						<li v-for="step in current.scenario.steps" :key="step.id" :class="{ here: step.id === current.step.id }">
							<button type="button" class="button-vue sheet__title" @click="openStep(step.id)">
								<span>{{ step.title }}</span><code>{{ testId(step) }}</code>
							</button>
							<!-- Every note is shown, so a scenario read here is complete. -->
							<div v-if="beforeNotes(step).length" class="sheet__before">
								<h3>{{ t('libresign', 'Before you act') }}</h3>
								<CalloutBlock v-for="(note, i) in beforeNotes(step)" :key="i" :tone="note.kind" :text="note.text" />
							</div>
							<div class="sheet__pair">
								<div><h3>{{ t('libresign', 'Do this') }}</h3><RichText :text="step.instruction" /></div>
								<div class="see"><h3>{{ t('libresign', 'You should see') }}</h3><RichText :text="step.expected" /></div>
							</div>
							<div v-for="group in afterNotes(step)" :key="group.title" class="sheet__after">
								<h3>{{ group.title }}</h3>
								<CalloutBlock v-for="(note, i) in group.notes" :key="i" :tone="note.kind" :text="note.text" />
							</div>
						</li>
					</ol>
				</section>
			</div>
		</div>

		<!-- Not a footer element: core pins those on public pages. -->
		<div v-if="!finished" class="nav">
			<button type="button" class="button-vue uat-btn nav__prev" :disabled="atStart" @click="move(-1)">
				<UiIcon :path="mdiChevronLeft" :size="18" /><span>{{ t('libresign', 'Previous') }}</span>
			</button>
			<component :is="narrow ? 'button' : 'div'"
				class="button-vue nav__pos"
				:type="narrow ? 'button' : undefined"
				:aria-haspopup="narrow ? 'dialog' : undefined"
				@click="narrow && (routeOpen = true)">
				<strong>{{ t('libresign', 'Step {current} of {total}', { current: index + 1, total: flat.length }) }}</strong>
				<small>{{ narrow ? t('libresign', 'Show all steps') : nextLabel }}</small>
			</component>
			<button v-if="atEnd && tracking" type="button" class="button-vue uat-btn uat-btn--primary nav__next" @click="finish">{{ t('libresign', 'Finish') }}</button>
			<router-link v-else-if="atEnd" class="uat-btn nav__next" :to="{ name: 'uatJourney', params: { journeyId: journey.id } }">{{ t('libresign', 'Done reading') }}</router-link>
			<button v-else type="button" class="button-vue uat-btn uat-btn--primary nav__next" @click="move(1)">
				{{ mode === 'step' ? t('libresign', 'Next step') : t('libresign', 'Next scenario') }}<UiIcon :path="mdiChevronRight" :size="18" />
			</button>
		</div>

		<Drawer v-if="routeOpen" :title="t('libresign', 'Steps')" @close="routeOpen = false">
			<Stepper :journey="journey" :current-id="current.step.id" :done="done" :tracking="tracking" @select="select" />
		</Drawer>
		<Drawer v-if="setupOpen" :title="t('libresign', 'Before you start')" @close="setupOpen = false">
			<SetupList :journey="journey" />
		</Drawer>
	</div>
</template>

<script lang="ts">
import { ref as sharedRef } from 'vue'

// The reading layout outlives one journey. Memory only.
const layout = sharedRef('step')
</script>

<script setup lang="ts">
import type { Step } from '../types'

import { computed, onBeforeUnmount, onMounted, ref, watch, watchPostEffect } from 'vue'
import { useRoute, useRouter } from 'vue-router'

import { t } from '@nextcloud/l10n'

import { mdiArrowLeft, mdiChevronLeft, mdiChevronRight, mdiClipboardListOutline, mdiFlagCheckered } from '@mdi/js'

import CalloutBlock from '../components/CalloutBlock.vue'
import DownloadButton from '../components/DownloadButton.vue'
import Drawer from '../components/Drawer.vue'
import OwnerChip from '../components/OwnerChip.vue'
import RichText from '../components/RichText.vue'
import SegmentedControl from '../components/SegmentedControl.vue'
import SetupList from '../components/SetupList.vue'
import StatusBadge from '../components/StatusBadge.vue'
import Stepper from '../components/Stepper.vue'
import StepRenderer from '../components/StepRenderer.vue'
import TestId from '../components/TestId.vue'
import UiIcon from '../components/UiIcon.vue'

import { notify } from '../../services/toast'
import { fireConfetti } from '../composables/useConfetti'
import { useJourneyRun } from '../composables/useJourneyRun'
import { useMedia } from '../composables/useUi'
import { featureById, flattenSteps, resolveJourney } from '../content'
import { ownerView, testDataFor } from '../lib/catalogue'
import { testId } from '../lib/checklist'
import { canStart, canViewSteps } from '../lib/gating'
import { stepNotes } from '../lib/stepNotes'

const props = defineProps<{ journeyId: string, stepIndex?: string }>()

const router = useRouter()
const routeName = String(useRoute().name)
const reading = routeName === 'uatSteps'

const found = resolveJourney(props.journeyId)
const allowed = !!found && (reading ? canViewSteps(found) && !canStart(found) : canStart(found))
const journey = found && allowed ? found : undefined
const flat = journey ? flattenSteps(journey) : []
// Run state exists only for guided testing. Reading keeps its place in this view alone.
const run = journey && !reading ? useJourneyRun(journey) : undefined
const tracking = !!run
const readIndex = ref(0)

if (!journey) {
	if (!found) {
		router.replace({ name: 'uatJourneys' })
	} else if (reading && canStart(found)) {
		router.replace({ name: 'uatRun', params: { journeyId: found.id, stepIndex: props.stepIndex } })
	} else {
		// Only Ready journeys can be run, whatever URL was typed.
		router.replace({ name: 'uatJourney', params: { journeyId: found.id } })
	}
}

const index = computed(() => run ? run.index.value : readIndex.value)
const current = computed(() => flat[index.value])
const done = computed(() => run ? run.doneIds.value : new Set<string>())
const finished = computed(() => !!run?.complete.value)
const feature = computed(() => current.value?.step.featureId ? featureById(current.value.step.featureId) : undefined)

const narrow = useMedia('(max-width: 859px)')
/** Phones always read one step at a time. */
const mode = computed(() => narrow.value ? 'step' : layout.value)
const layoutOptions = [
	{ value: 'step', label: t('libresign', 'One step') },
	{ value: 'scenario', label: t('libresign', 'Whole scenario') },
]

const scenarioIndex = computed(() => journey && current.value ? journey.scenarios.findIndex((scenario) => scenario.id === current.value.scenario.id) : 0)
const atStart = computed(() => mode.value === 'step' ? index.value === 0 : scenarioIndex.value === 0)
const atEnd = computed(() => mode.value === 'step'
	? index.value === flat.length - 1
	: scenarioIndex.value === (journey?.scenarios.length ?? 0) - 1)
const nextLabel = computed(() => {
	if (mode.value !== 'step') {
		return current.value?.scenario.name
	}
	const next = flat[index.value + 1]
	return next ? t('libresign', 'Next: {title}', { title: next.step.title }, { escape: false }) : t('libresign', 'Last step')
})

const beforeNotes = (step: Step) => [...stepNotes(step).warnings, ...stepNotes(step).preconditions]
function afterNotes(step: Step) {
	const notes = stepNotes(step)
	return [
		{ title: t('libresign', 'Also check'), notes: notes.checks },
		{ title: t('libresign', 'Tip'), notes: notes.tips },
		{ title: t('libresign', 'Something else happened?'), notes: notes.troubleshooting },
	].filter((group) => group.notes.length)
}

const routeOpen = ref(false)
const setupOpen = ref(false)
const stage = ref<HTMLElement>()
const heading = ref<HTMLElement>()
let wantsFocus = false

// Move focus to the new heading, so keyboard and screen-reader users follow.
watchPostEffect(() => {
	if (heading.value && wantsFocus) {
		wantsFocus = false
		heading.value.focus({ preventScroll: true })
	}
})

function place(i: number): void {
	const clamped = Math.min(Math.max(Math.trunc(i) || 0, 0), Math.max(flat.length - 1, 0))
	if (run) {
		run.goTo(clamped)
	} else {
		readIndex.value = clamped
	}
}

/** The URL carries the 1-based step number. */
function syncUrl(): void {
	if (journey) {
		const stepIndex = String(index.value + 1)
		if (props.stepIndex !== stepIndex) {
			router.replace({ name: routeName, params: { journeyId: journey.id, stepIndex } })
		}
	}
}

watch(() => props.stepIndex, (value) => {
	if (journey && value) {
		const wanted = Number(value) - 1
		if (wanted !== index.value) {
			place(wanted)
		}
	}
	syncUrl()
}, { immediate: true })

watch([index, mode], () => {
	if (stage.value) {
		stage.value.scrollTop = 0
	}
})

function show(i: number): void {
	wantsFocus = true
	place(i)
	syncUrl()
}

function select(id: string): void {
	routeOpen.value = false
	show(flat.findIndex((entry) => entry.step.id === id))
}

function openStep(id: string): void {
	layout.value = 'step'
	select(id)
}

function move(delta: 1 | -1): void {
	if (mode.value === 'step') {
		// "Viewed" marks exist only in guided testing. They never mean a pass.
		if (delta === 1 && run) {
			wantsFocus = true
			run.advance()
			syncUrl()
		} else {
			show(index.value + delta)
		}
		return
	}
	const target = journey!.scenarios[scenarioIndex.value + delta]
	if (target) {
		show(flat.findIndex((entry) => entry.scenario.id === target.id))
	}
}

function finish(): void {
	wantsFocus = true
	// In the whole-scenario view the position is the scenario's first step.
	const wasComplete = !!run?.complete.value
	run?.goTo(flat.length - 1)
	run?.finish()
	syncUrl()
	// Celebrate only on the transition into completion, so a rerender or a repeated
	// call never fires it twice. finish() is the single explicit completion action.
	if (run?.complete.value && !wasComplete) {
		notify({
			message: t('libresign', 'Journey completed! 🎉'),
			description: t('libresign', 'You’ve completed all scenarios in this journey. Great work!'),
			type: 'success',
			icon: 'success',
			rich: true,
		})
		void fireConfetti()
	}
}

function restart(): void {
	run?.restart()
	show(0)
}

function onKey(event: KeyboardEvent): void {
	if (!journey || event.defaultPrevented || event.altKey || event.ctrlKey || event.metaKey || event.shiftKey || finished.value) {
		return
	}
	const target = event.target as HTMLElement | null
	if (target?.closest?.('input, textarea, select, [contenteditable="true"]') || document.querySelector('dialog[open]')) {
		return
	}
	// Arrows only move. They never finish.
	if (event.key === 'ArrowRight' && !atEnd.value) {
		event.preventDefault()
		move(1)
	} else if (event.key === 'ArrowLeft' && !atStart.value) {
		event.preventDefault()
		move(-1)
	}
}

onMounted(() => window.addEventListener('keydown', onKey))
onBeforeUnmount(() => window.removeEventListener('keydown', onKey))
</script>

<style scoped>
.ws { --top: 60px; display: grid; grid-template-columns: 300px minmax(0, 1fr); grid-template-rows: auto auto minmax(0, 1fr) auto; height: 100%; min-height: 0; }

.top { position: relative; grid-column: 1 / -1; display: flex; align-items: center; gap: 12px; height: var(--top); padding: 0 20px 0 14px; border-bottom: 1px solid var(--line); background: var(--paper); }

.top__name { display: flex; flex: 1; align-items: center; gap: 14px; min-width: 0; }

.top__name strong { overflow: hidden; font: 600 16px var(--display); white-space: nowrap; text-overflow: ellipsis; }

.top__mode { width: 250px; }

.setupbtn { min-height: 38px; padding: 0 12px; }

.top__progress { position: absolute; inset-inline: 0; bottom: -1px; height: 2px; }

.top__progress i { display: block; height: 100%; background: var(--signal); transition: width .35s var(--ease); }

.draftnote { grid-column: 1 / -1; padding: 8px 20px; border-bottom: 1px solid var(--amber-line); background: var(--amber-wash); color: var(--amber-text); font-size: 13.5px; }

.rail { grid-column: 1; grid-row: 3 / span 2; min-height: 0; overflow: auto; padding: 8px 10px 24px; border-inline-end: 1px solid var(--line); background: var(--mist); overscroll-behavior: contain; }

.stage { grid-column: 2; grid-row: 3; min-height: 0; overflow: auto; overscroll-behavior: contain; }

.stage__inner { width: min(800px, 100%); margin: 0 auto; padding: 36px 32px 40px; }

.where { color: var(--slate); font: 500 13px/1.4 var(--body); }

.summary { max-width: 62ch; margin-top: 6px; color: var(--slate); }

.idline { display: flex; flex-wrap: wrap; align-items: center; gap: 6px 12px; margin: 14px 0 22px; font-size: 13px; }

.feature { display: grid; grid-template-columns: 34px minmax(0, 1fr) 20px; align-items: center; gap: 14px; margin-top: 24px; padding: 14px 6px; border-top: 1px solid var(--line); text-decoration: none; }

.feature span:nth-child(2) { display: grid; }

.feature small { color: var(--slate); font-size: 12.5px; line-height: 1.45; }

.feature strong { font-size: 14px; font-weight: 600; }

.feature:hover strong { color: var(--go-text); }

.nav { grid-column: 2; grid-row: 4; display: grid; grid-template-columns: 1fr minmax(0, 1.6fr) 1fr; align-items: center; gap: 12px; padding: 12px 24px calc(12px + env(safe-area-inset-bottom)); border-top: 1px solid var(--line); background: var(--paper); }

.nav__prev { justify-self: start; }

.nav__next { grid-column: 3; justify-self: end; }

.nav__pos { display: grid; min-width: 0; padding: 4px 8px; border: 0; border-radius: 8px; background: none; color: inherit; text-align: center; cursor: default; }

.nav__pos strong { font: 600 14px var(--display); }

.nav__pos small { overflow: hidden; color: var(--slate); font-size: 12px; white-space: nowrap; text-overflow: ellipsis; }

.sheet { margin: 24px 0 0; padding: 0; list-style: none; counter-reset: s; }

.sheet li { padding: 18px 0 22px; border-top: 1px solid var(--line); }

.sheet li.here .sheet__title span { color: var(--go-text); }

.sheet__title { display: flex; flex-wrap: wrap; align-items: baseline; justify-content: space-between; gap: 4px 12px; width: 100%; padding: 0; border: 0; background: none; color: inherit; font: 600 17px var(--display); text-align: start; cursor: pointer; }

.sheet__title:hover span { text-decoration: underline; text-underline-offset: 4px; }

.sheet__title code { font-size: 11.5px; color: var(--slate); }

.sheet__pair { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; margin-top: 10px; }

.sheet__pair > div { padding: 12px 14px; border-radius: var(--r-control); background: var(--mist); font-size: 14px; }

.sheet__pair > div.see { background: var(--wash); }

.sheet__pair h3 { margin-bottom: 3px; color: var(--ink); font: 600 12.5px/1.4 var(--body); letter-spacing: 0; }

.sheet :deep(.uat-md strong) { font-weight: 600; }

.sheet__pair .see h3 { color: var(--go-text); }

.end { padding: 40px 0; text-align: center; }

.end__mark { display: inline-grid; place-items: center; width: 60px; height: 60px; margin-bottom: 18px; border-radius: 50%; background: var(--sunken); }

.end h1 { font-size: 28px; }

.end p { max-width: 52ch; margin: 12px auto 0; }

.end__actions { display: flex; flex-wrap: wrap; justify-content: center; gap: 8px; margin-top: 26px; }

@media (max-width: 1099px) {
	.ws { grid-template-columns: 250px minmax(0, 1fr); }
	.top__mode { width: 220px; }
	.top__name .status { display: none; }
	.stage__inner { padding-inline: 22px; }
}
@media (max-width: 859px) {
	.ws { --top: 56px; grid-template-columns: minmax(0, 1fr); }
	.top { gap: 8px; padding: 0 10px 0 6px; }
	.top__name { display: grid; gap: 0; }
	.top__name strong { font-size: 14.5px; }
	.top__name .status { display: inline-flex; font-size: 12px; }
	.top__mode { display: none; }
	.setupbtn { width: 40px; padding: 0; }
	.setupbtn span { display: none; }
	.rail { display: none; }
	.stage { grid-column: 1; }
	.stage__inner { padding: 22px 16px 28px; }
	.nav { grid-column: 1; grid-template-columns: auto minmax(0, 1fr) auto; gap: 6px; padding-inline: 12px; }
	.nav__pos { cursor: pointer; background: var(--mist); }
	.nav__prev { width: 46px; padding: 0; font-size: 0; }
	.nav .uat-btn { min-height: 48px; }
	.sheet__pair { grid-template-columns: 1fr; }
}

.one h1 { margin-top: 10px; font-size: clamp(24px, 3vw, 31px); }

/* Scenario name and summary read as one block, set apart from the step title. */
.one .summary { margin-top: 2px; font-size: 14px; line-height: 1.55; }

.one .where ~ h1 { margin-top: 24px; }

.sheet__before, .sheet__after { margin-top: 10px; padding: 10px 14px; border-radius: var(--r-control); font-size: 14px; }

.sheet__before { border: 1px solid var(--amber-line); background: var(--amber-wash); }

.sheet__after { border: 1px solid var(--line); }

.sheet__before h3, .sheet__after h3 { margin-bottom: 3px; font: 600 12.5px/1.4 var(--body); letter-spacing: 0; }

.sheet__before h3 { color: var(--amber-text); }

.sheet__after :deep(.uat-callout--troubleshooting) { margin-bottom: 0; padding: 0; background: none; }
</style>
