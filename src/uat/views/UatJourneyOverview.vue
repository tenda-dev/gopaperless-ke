<!--
  - SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<template>
	<div v-if="!journey" class="uat-page">
		<EmptyState :icon="mdiMapMarkerQuestionOutline" :title="t('libresign', 'Journey not found')">
			{{ t('libresign', 'Check the link, or choose a journey from the catalogue.') }}
			<template #action>
				<router-link class="uat-btn" :to="{ name: 'uatJourneys' }">{{ t('libresign', 'Back to Testing Journeys') }}</router-link>
			</template>
		</EmptyState>
	</div>

	<div v-else class="uat-page brief">
		<router-link class="back" :to="{ name: 'uatJourneys' }"><UiIcon :path="mdiChevronLeft" />{{ t('libresign', 'Testing Journeys') }}</router-link>

		<header class="head">
			<div class="head__top">
				<p class="head__kicker"><StatusBadge :status="journey.status" /><span class="muted">{{ journey.category }}, {{ journey.id }}</span></p>
				<button type="button" class="button-vue uat-btn head__share" @click="copyLink({ name: 'uatJourney', params: { journeyId: journey.slug } })">
					<UiIcon :path="mdiLinkVariant" :size="18" />
					{{ t('libresign', 'Copy link') }}
				</button>
			</div>
			<h1>{{ journey.name }}</h1>
			<RichText class="head__purpose" :text="journey.purpose" />
		</header>

		<!-- One panel answers "can I run this, and what do I do next?" -->
		<div class="gate" :class="`gate--${journey.status}`" :role="journey.status === 'ready' ? undefined : 'note'">
			<div class="gate__text">
				<strong>{{ gate.title }}</strong>
				<span>{{ gate.text }}</span>
			</div>
			<div class="gate__actions">
				<router-link v-if="canViewSteps(journey)" class="uat-btn" :class="{ 'uat-btn--primary': canStart(journey) }" :to="stepsLink(position)">
					{{ gate.action }}
				</router-link>
				<router-link v-else class="uat-btn" :to="{ name: 'uatJourneys' }">{{ t('libresign', 'Choose another journey') }}</router-link>
				<DownloadButton :journey="journey" />
			</div>
		</div>
		<details v-if="journey.readinessNote" class="why">
			<summary><UiIcon :path="mdiChevronRight" :size="18" />{{ t('libresign', 'Why this journey is {status}', { status: STATUS_LABELS[journey.status] }) }}</summary>
			<RichText :text="journey.readinessNote" />
		</details>

		<dl class="facts">
			<div><dt>{{ t('libresign', 'Estimated time') }}</dt><dd>{{ journey.duration }}</dd></div>
			<div><dt>{{ t('libresign', 'Difficulty') }}</dt><dd>{{ DIFFICULTY[journey.difficulty] }}</dd></div>
			<div><dt>{{ t('libresign', 'Scenarios') }}</dt><dd>{{ canViewSteps(journey) ? journey.scenarios.length : t('libresign', 'None yet') }}</dd></div>
			<div><dt>{{ t('libresign', 'Steps') }}</dt><dd>{{ canViewSteps(journey) ? stepCount(journey) : t('libresign', 'None yet') }}</dd></div>
		</dl>

		<div class="columns">
			<div class="columns__main">
				<section v-if="canViewSteps(journey)" aria-labelledby="scen-title">
					<h2 id="scen-title">{{ t('libresign', 'What you will test') }}</h2>
					<ol class="scen">
						<li v-for="(scenario, i) in journey.scenarios" :key="scenario.id">
							<router-link :to="stepsLink(firstIndex(scenario.id))">
								<span class="scen__n">{{ i + 1 }}</span>
								<span><strong>{{ scenario.name }}</strong><span class="muted">{{ scenario.summary }}</span></span>
								<span class="scen__count">{{ n('libresign', '%n step', '%n steps', scenario.steps.length) }}</span>
							</router-link>
						</li>
					</ol>
				</section>
				<section class="scope">
					<h2>{{ t('libresign', 'What it covers') }}</h2>
					<RichText :text="journey.scope" />
					<template v-if="journey.exclusions">
						<h3>{{ t('libresign', 'Not covered here') }}</h3>
						<RichText class="muted" :text="journey.exclusions" />
					</template>
				</section>
				<section v-if="related.length" class="related">
					<h2>{{ t('libresign', 'Related journeys') }}</h2>
					<ul>
						<li v-for="other in related" :key="other.id">
							<router-link :to="{ name: 'uatJourney', params: { journeyId: other.id } }">
								<span><code>{{ other.id }}</code> {{ other.name }}</span><StatusBadge :status="other.status" />
							</router-link>
						</li>
					</ul>
				</section>
			</div>

			<aside v-if="canViewSteps(journey)" class="columns__side">
				<section class="before" aria-labelledby="before-title">
					<h2 id="before-title">{{ t('libresign', 'Before you start') }}</h2>
					<SetupList :journey="journey" />
				</section>
				<section class="who">
					<h2>{{ t('libresign', 'Features and owners') }}</h2>
					<p class="who__teams">
						<span class="uat-label">{{ t('libresign', 'Owning teams') }}</span>
						<router-link v-for="owningTeam in teamsForJourney(journey)" :key="owningTeam.id" class="who__team" :class="`who__team--${owningTeam.id}`" :to="{ name: 'uatTeam', params: { teamSlug: owningTeam.slug } }">
							<span class="who__team-avatar" aria-hidden="true">{{ owningTeam.shortName.charAt(0) }}</span>{{ owningTeam.shortName }}
						</router-link>
					</p>
					<ul>
						<li v-for="feature in featuresForJourney(journey)" :key="feature.id">
							<router-link :to="{ name: 'uatFeatures', query: { f: feature.id } }">
								<OwnerChip :id="feature.ownerId" />
								<span><strong>{{ feature.name }}</strong><small>{{ ownerView(feature.ownerId).name }}</small></span>
							</router-link>
						</li>
					</ul>
				</section>
			</aside>
		</div>
	</div>
</template>

<script setup lang="ts">
import { computed } from 'vue'

import { n, t } from '@nextcloud/l10n'

import { mdiChevronLeft, mdiChevronRight, mdiLinkVariant, mdiMapMarkerQuestionOutline } from '@mdi/js'

import DownloadButton from '../components/DownloadButton.vue'
import EmptyState from '../components/EmptyState.vue'
import OwnerChip from '../components/OwnerChip.vue'
import RichText from '../components/RichText.vue'
import SetupList from '../components/SetupList.vue'
import StatusBadge from '../components/StatusBadge.vue'
import UiIcon from '../components/UiIcon.vue'

import { useJourneyRun } from '../composables/useJourneyRun'
import { featuresForJourney, flattenSteps, resolveJourney, teamsForJourney } from '../content'
import { useShare } from '../composables/useUi'
import { ownerView, relatedJourneys, stepCount } from '../lib/catalogue'
import { canStart, canViewSteps, STATUS_LABELS } from '../lib/gating'
import { DIFFICULTY } from '../lib/labels'

const props = defineProps<{ journeyId: string }>()

const journey = computed(() => resolveJourney(props.journeyId))
const { copyLink } = useShare()
const related = computed(() => journey.value ? relatedJourneys(journey.value) : [])

/** Where guided testing was left. Only a journey that can be run has a place to resume. */
const position = computed(() => journey.value && canStart(journey.value) ? useJourneyRun(journey.value).index.value : 0)
const started = computed(() => {
	if (!journey.value || !canStart(journey.value)) {
		return false
	}
	const run = useJourneyRun(journey.value)
	return run.index.value > 0 || run.doneIds.value.size > 0
})

const gate = computed(() => {
	const current = journey.value!
	if (canStart(current)) {
		return {
			title: t('libresign', 'Open for testing'),
			text: t('libresign', 'Owner-reviewed and available for guided testing and checklist downloads.'),
			action: started.value ? t('libresign', 'Resume testing') : t('libresign', 'Start testing'),
		}
	}
	if (current.status === 'planned') {
		return {
			title: t('libresign', 'Planned.'),
			text: t('libresign', 'This journey has no test steps yet. Only its purpose and scope are shown.'),
			action: '',
		}
	}
	return {
		title: current.status === 'draft' ? t('libresign', 'Draft — not yet verified.') : t('libresign', 'Not open for testing.'),
		text: current.status === 'draft'
			? t('libresign', 'You can read these steps, but its owner has not reviewed them yet. Do not record results against them.')
			: t('libresign', 'This journey has no steps to run.'),
		action: t('libresign', 'Read the steps'),
	}
})

function firstIndex(scenarioId: string): number {
	return flattenSteps(journey.value!).findIndex((entry) => entry.scenario.id === scenarioId)
}

/** Guided testing runs under /run; everything else is read under /steps. */
function stepsLink(index: number) {
	const current = journey.value!
	return {
		name: canStart(current) ? 'uatRun' : 'uatSteps',
		params: { journeyId: current.id, stepIndex: String(index + 1) },
	}
}
</script>

<style scoped>
.back { display: inline-flex; align-items: center; gap: 2px; margin: -8px 0 20px -6px; color: var(--slate); font-size: 14px; font-weight: 500; text-decoration: none; }

.back:hover { color: var(--ink); }

.head__kicker { display: flex; flex-wrap: wrap; align-items: center; gap: 4px 14px; margin-bottom: 12px; font-size: 13px; }

h1 { max-width: 26ch; }

.head__purpose { max-width: 62ch; margin-top: 12px; color: var(--slate); font-size: 17px; }

.gate { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 14px 24px; margin-top: 26px; padding: 16px 18px 16px 22px; border: 1px solid var(--line); border-radius: var(--r-stage); }

.gate--ready { border-color: var(--wash-line); background: var(--wash); }

.gate--draft { border-color: var(--amber-line); background: var(--amber-wash); }

.gate--planned { border-style: dashed; border-color: var(--line-strong); }

.gate__text { display: grid; flex: 1 1 320px; }

.gate__text strong { font: 600 16px var(--display); }

.gate__text span { color: var(--slate); font-size: 13.5px; }

.gate__actions { display: flex; flex-wrap: wrap; gap: 8px; }

.why { margin-top: 10px; color: var(--slate); font-size: 13.5px; }

.why summary { display: inline-flex; align-items: center; gap: 4px; min-height: 32px; font-weight: 600; cursor: pointer; list-style: none; }

.why summary .uat-icon { transition: transform .2s var(--ease); }

.why[open] summary .uat-icon { transform: rotate(90deg); }

.why p { max-width: 78ch; padding: 4px 0 0 22px; animation: uat-fade .2s var(--ease); }

.facts { display: flex; flex-wrap: wrap; gap: 14px 52px; margin: 26px 0 0; padding: 18px 0; border-block: 1px solid var(--line); }

dt { color: var(--slate); font-size: 12.5px; }

dd { margin: 0; font: 600 17px var(--display); }

.columns { display: grid; grid-template-columns: minmax(0, 1.5fr) minmax(0, 1fr); align-items: start; gap: 56px; margin-top: 40px; }

.columns__main, .columns__side { display: grid; gap: 40px; }

.scen { margin: 14px 0 0; padding: 0; list-style: none; }

.scen li { position: relative; }

.scen li:not(:last-child)::after { content: ''; position: absolute; top: 50px; bottom: -14px; inset-inline-start: 25px; width: 2px; background: var(--line); }

.scen a { display: grid; grid-template-columns: 32px minmax(0, 1fr) auto; gap: 14px; padding: 14px 12px 14px 10px; border-radius: var(--r-surface); text-decoration: none; transition: background .15s; }

.scen a:hover { background: var(--mist); }

.scen__n { display: grid; place-items: center; width: 32px; height: 32px; border: 2px solid var(--line-strong); border-radius: 50%; background: var(--paper); font: 600 13px var(--display); transition: border-color .15s; }

.scen a:hover .scen__n { border-color: var(--go); }

.scen strong, .scen strong + span { display: block; }

.scen strong { font: 600 16px/1.35 var(--display); }

.scen strong + span { font-size: 14px; }

.scen__count { color: var(--slate); font-size: 12.5px; white-space: nowrap; }

.scope p { max-width: 65ch; margin-top: 8px; }

.scope h3 { margin-top: 20px; }

.before { padding: 22px; border-radius: var(--r-stage); background: var(--mist); }

.before h2 { margin-bottom: 18px; }

.before :deep(.setup) { gap: 18px; font-size: 14px; }

.who ul { margin: 10px 0 0; padding: 0; list-style: none; }

.who li + li { border-top: 1px solid var(--line); }

.who a { display: grid; grid-template-columns: 34px minmax(0, 1fr); align-items: center; gap: 12px; padding: 10px 4px; text-decoration: none; }

.who a:hover strong { color: var(--go-text); }

.who strong, .who small { display: block; line-height: 1.4; }

.who strong { font-size: 14px; }

.who small { color: var(--slate); font-size: 12.5px; }
@media (max-width: 999px) {
	.columns { grid-template-columns: 1fr; gap: 36px; }
	/* Preparation comes before the scenario list on narrow screens. */
	.columns__side { display: contents; }
	.before { order: -1; }
}
@media (max-width: 599px) {
	.gate { padding: 16px; }
	.gate__actions { width: 100%; }
	.gate__actions .uat-btn, .gate__actions :deep(.uat-btn) { flex: 1 1 100%; }
	.facts { display: grid; grid-template-columns: 1fr 1fr; }
	.scen a { grid-template-columns: 32px minmax(0, 1fr); padding-inline: 0; }
	.scen li:not(:last-child)::after { inset-inline-start: 15px; }
	.scen__count { grid-column: 2; }
}

.brief h1 { max-width: 26ch; }

.head__purpose { max-width: 62ch; margin-top: 12px; color: var(--slate); font-size: 17px; }

.why .uat-md { max-width: 78ch; padding: 4px 0 0 22px; }

.related ul { margin-top: 10px; list-style: none; border-top: 1px solid var(--line); }

.related li { border-bottom: 1px solid var(--line); }

.related a { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 4px 16px; min-height: 46px; padding: 8px 4px; font-size: 14px; }

.related a:hover { background: var(--mist); }
.head__top { display: flex; align-items: center; justify-content: space-between; gap: 12px; }
.head__share { display: inline-flex; align-items: center; gap: 6px; flex: none; }
.who__teams { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; margin-bottom: 10px; }
.who__teams .who__team { display: inline-flex; grid-template-columns: none; align-items: center; gap: 7px; padding: 4px 12px 4px 4px; border-radius: 999px; background: var(--mist); color: var(--ink); font-size: 13px; font-weight: 600; text-decoration: none; transition: box-shadow .2s var(--ease); }
.who__teams .who__team:hover { box-shadow: 0 0 0 1px var(--line-strong); }
.who__teams .who__team-avatar { display: grid; place-items: center; width: 22px; height: 22px; border-radius: 50%; font: 600 11px/1 var(--display); background: #e3f1ea; color: #0b5b37; }
.who__teams .who__team--sso-signing .who__team-avatar { background: #e6ecf8; color: #26497f; }
</style>
