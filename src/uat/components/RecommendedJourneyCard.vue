<!--
  - SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<!-- The way in from Home. The button never promises testing that gating does not allow. -->
<template>
	<section class="start" :aria-label="t('libresign', 'Recommended starting journey')">
		<div class="start__text">
			<p class="start__kicker"><UiIcon :path="mdiStar" :size="15" />{{ t('libresign', 'Recommended start') }}</p>
			<h2>{{ journey.name }}</h2>
			<p class="muted">{{ journey.purpose }}</p>
			<p class="start__meta">
				<StatusBadge :status="journey.status" />
				<span>{{ journey.duration }}</span>
				<span>{{ DIFFICULTY[journey.difficulty] }}</span>
				<span v-if="stepCount(journey)">{{ n('libresign', '%n step', '%n steps', stepCount(journey)) }}</span>
			</p>
		</div>
		<div class="start__actions">
			<router-link class="uat-btn uat-btn--primary uat-btn--lg" :to="{ name: 'uatJourney', params: { journeyId: journey.id } }">
				{{ canStart(journey) ? t('libresign', 'Start testing') : t('libresign', 'View journey') }}
			</router-link>
			<router-link class="uat-btn uat-btn--quiet" :to="{ name: 'uatJourneys' }">{{ t('libresign', 'Browse all journeys') }}</router-link>
		</div>
	</section>
</template>

<script setup lang="ts">
import type { Journey } from '../types'

import { n, t } from '@nextcloud/l10n'

import { mdiStar } from '@mdi/js'

import StatusBadge from './StatusBadge.vue'
import UiIcon from './UiIcon.vue'

import { stepCount } from '../lib/catalogue'
import { canStart } from '../lib/gating'
import { DIFFICULTY } from '../lib/labels'

defineProps<{ journey: Journey }>()
</script>

<style scoped>
.start {
	display: grid;
	grid-template-columns: minmax(0, 1fr) auto;
	align-items: center;
	gap: 20px 32px;
	padding: 24px 26px;
	border: 1px solid var(--wash-line);
	border-radius: var(--r-stage);
	box-shadow: var(--shadow-lift);
}

.start__kicker {
	display: flex;
	align-items: center;
	gap: 5px;
	margin-bottom: 6px;
	color: var(--go-text);
	font-size: 13px;
	font-weight: 600;
}

.start h2 {
	margin-bottom: 4px;
}

.start__meta {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	gap: 4px 18px;
	margin-top: 12px;
	color: var(--slate);
	font-size: 13px;
}

.start__actions {
	display: grid;
	gap: 6px;
}

@media (max-width: 719px) {
	.start {
		grid-template-columns: 1fr;
		padding: 20px 18px;
	}
}
</style>
