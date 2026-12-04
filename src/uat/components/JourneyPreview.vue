<!--
  - SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<!-- Purpose, setup and shape of a journey, before committing to open it. -->
<template>
	<div class="preview">
		<StatusBadge :status="journey.status" />
		<h2>{{ journey.name }}</h2>
		<p class="purpose">{{ journey.purpose }}</p>
		<dl class="facts">
			<div><dt>{{ t('libresign', 'Effort') }}</dt><dd>{{ journey.duration }}</dd></div>
			<div><dt>{{ t('libresign', 'Difficulty') }}</dt><dd>{{ DIFFICULTY[journey.difficulty] }}</dd></div>
			<div><dt>{{ t('libresign', 'Steps') }}</dt><dd>{{ stepCount(journey) || t('libresign', 'None yet') }}</dd></div>
		</dl>
		<router-link class="uat-btn uat-btn--primary open" :to="{ name: 'uatJourney', params: { journeyId: journey.id } }">
			{{ t('libresign', 'Open journey') }}
		</router-link>
		<p class="meaning">{{ STATUS_MEANING[journey.status] }}</p>

		<section v-if="canViewSteps(journey) && journey.prerequisites.length">
			<h3>{{ t('libresign', 'What you need') }}</h3>
			<ul><li v-for="item in journey.prerequisites" :key="item"><RichText :text="item" /></li></ul>
		</section>
		<section v-if="canViewSteps(journey)">
			<h3>{{ t('libresign', 'Scenarios') }}</h3>
			<ol><li v-for="scenario in journey.scenarios" :key="scenario.id">{{ scenario.name }}</li></ol>
		</section>
		<section v-else>
			<h3>{{ t('libresign', 'Scope') }}</h3>
			<RichText class="muted" :text="journey.scope" />
		</section>
		<section v-if="canViewSteps(journey)">
			<h3>{{ t('libresign', 'Owning team') }}</h3>
			<p class="muted">{{ teamsForJourney(journey).map((team) => team.name).join(', ') }}</p>
		</section>
	</div>
</template>

<script setup lang="ts">
import type { Journey } from '../types'

import { t } from '@nextcloud/l10n'

import RichText from './RichText.vue'
import StatusBadge from './StatusBadge.vue'

import { STATUS_MEANING, stepCount } from '../lib/catalogue'
import { teamsForJourney } from '../content'
import { canViewSteps } from '../lib/gating'
import { DIFFICULTY } from '../lib/labels'

defineProps<{ journey: Journey }>()
</script>

<style scoped>
h2 {
	margin-top: 10px;
	font-size: 22px;
}

.purpose {
	margin-top: 8px;
	color: var(--slate);
}

.facts {
	display: flex;
	flex-wrap: wrap;
	gap: 12px 28px;
	margin: 18px 0;
}

dt {
	color: var(--slate);
	font-size: 12.5px;
}

dd {
	margin: 0;
	font-weight: 600;
	font-size: 14px;
}

.open {
	width: 100%;
}

.meaning {
	margin-top: 10px;
	color: var(--slate);
	font-size: 12.5px;
	line-height: 1.5;
}

section {
	margin-top: 20px;
	padding-top: 16px;
	border-top: 1px solid var(--line);
	font-size: 14px;
}

h3 {
	margin-bottom: 6px;
	font-size: 14px;
}

ul,
ol {
	margin: 0;
	padding-inline-start: 18px;
	color: var(--slate);
}

li {
	margin-bottom: 3px;
}
</style>
