<!--
  - SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<template>
	<div class="uat-page home">
		<header class="uat-page-head">
			<h1>{{ t('libresign', 'Welcome to the GoPaperless UAT Hub') }}</h1>
			<p>{{ t('libresign', 'Follow a testing journey to check that GoPaperless works the way people expect. Each step tells you what to do and what you should see.') }}</p>
		</header>

		<p v-if="!counts.ready" class="notice" role="note">
			<strong>{{ t('libresign', 'No journey has completed owner review yet.') }}</strong>
			{{ t('libresign', 'You can read the steps of Draft journeys. Guided testing and Excel checklists open when a journey is marked Ready.') }}
		</p>

		<RecommendedJourneyCard v-if="recommended" :journey="recommended" />

		<section class="core" aria-labelledby="core-title">
			<h2 id="core-title">{{ t('libresign', 'The core customer journeys') }}</h2>
			<ol>
				<li v-for="journey in core" :key="journey.id">
					<router-link :to="{ name: 'uatJourney', params: { journeyId: journey.id } }">
						<span class="core__n" aria-hidden="true">{{ journey.coreOrder }}</span>
						<span class="core__name">{{ journey.name }}</span>
						<StatusBadge :status="journey.status" />
					</router-link>
				</li>
			</ol>
			<button type="button" class="button-vue uat-link core__help" @click="helpOpen = true">{{ t('libresign', 'What the statuses mean') }}</button>
		</section>

		<div class="lower">
			<section aria-labelledby="how-title">
				<h2 id="how-title">{{ t('libresign', 'How a test works') }}</h2>
				<ol class="how">
					<li v-for="item in how" :key="item.title"><h3>{{ item.title }}</h3><p>{{ item.text }}</p></li>
				</ol>
			</section>
			<nav aria-labelledby="need-title">
				<h2 id="need-title">{{ t('libresign', 'Guidance and findings') }}</h2>
				<router-link v-for="link in links" :key="link.title" class="need" :to="link.to">
					<span class="need__icon"><UiIcon :path="link.icon" /></span>
					<span><strong>{{ link.title }}</strong><small>{{ link.text }}</small></span>
					<UiIcon class="need__go" :path="mdiChevronRight" />
				</router-link>
			</nav>
		</div>

		<ReadinessNotice v-if="helpOpen" @close="helpOpen = false" />
	</div>
</template>

<script setup lang="ts">
import { ref } from 'vue'

import { t } from '@nextcloud/l10n'

import { mdiAccountQuestionOutline, mdiAlertCircleOutline, mdiBookOpenPageVariantOutline, mdiChevronRight, mdiTrayArrowDown } from '@mdi/js'

import ReadinessNotice from '../components/ReadinessNotice.vue'
import RecommendedJourneyCard from '../components/RecommendedJourneyCard.vue'
import StatusBadge from '../components/StatusBadge.vue'
import UiIcon from '../components/UiIcon.vue'

import { coreJourneys, journeys } from '../content'
import { countByStatus } from '../lib/catalogue'

const helpOpen = ref(false)
const counts = countByStatus()
const core = coreJourneys()
const recommended = journeys.find((journey) => journey.recommended)

const how = [
	{ title: t('libresign', 'Choose'), text: t('libresign', 'Pick the journey that matches what you were asked to test.') },
	{ title: t('libresign', 'Prepare'), text: t('libresign', 'Check what you need and gather the test data. Use test accounts and sample documents only.') },
	{ title: t('libresign', 'Follow'), text: t('libresign', 'Take one step at a time. Read the expected result before you act.') },
	{ title: t('libresign', 'Record'), text: t('libresign', 'Enter each result in the journey’s Excel checklist. The Hub saves nothing you do.') },
]
const links = [
	{ to: { name: 'uatGuide' }, icon: mdiBookOpenPageVariantOutline, title: t('libresign', 'Read the UAT Guide'), text: t('libresign', 'How to choose, run and record a test.') },
	{ to: { name: 'uatGuide', query: { s: '6-report' } }, icon: mdiAlertCircleOutline, title: t('libresign', 'Report a finding'), text: t('libresign', 'What to include, and where it goes.') },
	{ to: { name: 'uatFeatures' }, icon: mdiAccountQuestionOutline, title: t('libresign', 'Find a feature owner'), text: t('libresign', 'See who to ask about each feature.') },
	{ to: { name: 'uatDownloads' }, icon: mdiTrayArrowDown, title: t('libresign', 'Get a checklist'), text: t('libresign', 'Excel workbooks for Ready journeys.') },
]
</script>

<style scoped>
.home.uat-page { width: min(960px, 100%); }

.notice { margin: -8px 0 20px; padding: 12px 16px; border: 1px solid var(--amber-line); border-radius: var(--r-surface); background: var(--amber-wash); font-size: 14px; }

.notice strong { color: var(--amber-text); }

.core { margin-top: 40px; }

.core h2, .lower h2 { font-size: 18px; }

.core ol { margin-top: 10px; list-style: none; border-top: 1px solid var(--line); }

.core li { border-bottom: 1px solid var(--line); }

.core a { display: grid; grid-template-columns: 28px minmax(0, 1fr) auto; align-items: center; gap: 14px; min-height: 54px; padding: 8px 6px; transition: background .15s; }

.core a:hover { background: var(--mist); }

.core__n { display: grid; place-items: center; width: 28px; height: 28px; border: 2px solid var(--line-strong); border-radius: 50%; font: 600 13px var(--display); }

.core a:hover .core__n { border-color: var(--go); }

.core__name { font: 600 15.5px/1.35 var(--display); }

.core__help { margin-top: 10px; font-size: 13.5px; }

.lower { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); align-items: start; gap: 48px; margin-top: 48px; }

.how { margin-top: 16px; list-style: none; counter-reset: how; }

.how li { position: relative; padding: 0 0 16px 44px; counter-increment: how; }

.how li::before { content: counter(how); position: absolute; top: -2px; inset-inline-start: 0; display: grid; place-items: center; width: 28px; height: 28px; border-radius: 50%; background: var(--sunken); font: 600 13px var(--display); }

.how li:not(:last-child)::after { content: ''; position: absolute; top: 30px; bottom: 6px; inset-inline-start: 13px; width: 2px; background: var(--sunken); }

.how p { color: var(--slate); font-size: 14px; }

.need { display: grid; grid-template-columns: 40px minmax(0, 1fr) 20px; align-items: center; gap: 14px; padding: 12px 6px; border-top: 1px solid var(--line); transition: background .15s; }

.need:first-of-type { margin-top: 10px; border-top: 0; }

.need:hover { background: var(--mist); }

.need__icon { display: grid; place-items: center; width: 40px; height: 40px; border-radius: 12px; background: var(--sunken); }

.need:hover .need__icon { background: var(--wash); color: var(--go-text); }

.need strong, .need small { display: block; }

.need small { color: var(--slate); font-size: 13.5px; }

.need__go { color: var(--faint); }
@media (max-width: 859px) { .lower { grid-template-columns: 1fr; gap: 36px; margin-top: 36px; } }
</style>
