<!--
  - SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<!-- Team details: purpose, members, owned features and the journeys that test
     them. The one place team members are listed. Reachable by the team URL. -->
<template>
	<Drawer :title="team.name" @close="emit('close')">
		<p class="lede">{{ team.description }}</p>

		<section>
			<span class="uat-label">{{ t('libresign', 'Members') }}</span>
			<ul class="people">
				<li v-for="member in team.members" :key="member">{{ member }}</li>
			</ul>
		</section>

		<section>
			<span class="uat-label">{{ t('libresign', 'Responsibilities') }}</span>
			<ul class="bullets">
				<li v-for="item in team.responsibilities" :key="item">{{ item }}</li>
			</ul>
		</section>

		<section>
			<span class="uat-label">{{ n('libresign', '%n feature', '%n features', ownedFeatures.length) }}</span>
			<ul v-if="ownedFeatures.length" class="links">
				<li v-for="feature in ownedFeatures" :key="feature.id">
					<router-link :to="{ name: 'uatFeatures', query: { f: feature.id } }">{{ feature.name }}</router-link>
				</li>
			</ul>
			<p v-else class="uat-muted">{{ t('libresign', 'No features assigned yet.') }}</p>
		</section>

		<section>
			<span class="uat-label">{{ n('libresign', '%n journey', '%n journeys', coveredJourneys.length) }}</span>
			<ul v-if="coveredJourneys.length" class="links">
				<li v-for="journey in coveredJourneys" :key="journey.id">
					<router-link :to="{ name: 'uatJourney', params: { journeyId: journey.slug } }">{{ journey.name }}</router-link>
					<StatusBadge :status="journey.status" />
				</li>
			</ul>
			<p v-else class="uat-muted">{{ t('libresign', 'No journey covers these features yet.') }}</p>
		</section>

		<div class="foot">
			<button type="button" class="button-vue uat-btn" @click="copyLink({ name: 'uatTeam', params: { teamSlug: team.slug } })">
				<UiIcon :path="mdiLinkVariant" :size="18" />
				{{ t('libresign', 'Copy team link') }}
			</button>
		</div>
	</Drawer>
</template>

<script setup lang="ts">
import type { Team } from '../types'

import { computed } from 'vue'

import { n, t } from '@nextcloud/l10n'

import { mdiLinkVariant } from '@mdi/js'

import Drawer from './Drawer.vue'
import StatusBadge from './StatusBadge.vue'
import UiIcon from './UiIcon.vue'

import { useShare } from '../composables/useUi'
import { featuresForTeam, journeysForTeam } from '../content'

const props = defineProps<{ team: Team }>()
const emit = defineEmits<{ close: [] }>()

const { copyLink } = useShare()
const ownedFeatures = computed(() => featuresForTeam(props.team.id))
const coveredJourneys = computed(() => journeysForTeam(props.team.id))
</script>

<style scoped>
.lede {
	margin: 0 0 4px;
	color: var(--slate);
	font-size: 14px;
	line-height: 1.5;
}

section {
	margin-top: 22px;
}

.uat-label {
	display: block;
	margin-bottom: 8px;
}

.people {
	margin: 0;
	padding: 0;
	list-style: none;
	font-size: 15px;
	font-weight: 600;
}

.people li {
	padding: 2px 0;
}

.bullets {
	margin: 0;
	padding-inline-start: 18px;
}

.bullets li {
	margin: 4px 0;
	color: var(--slate);
	font-size: 13.5px;
	line-height: 1.5;
}

.links {
	margin: 0;
	padding: 0;
	list-style: none;
}

.links li {
	display: flex;
	align-items: center;
	justify-content: space-between;
	gap: 12px;
	padding: 7px 0;
	border-top: 1px solid var(--line);
	font-size: 14px;
}

.links li:first-child {
	border-top: 0;
}

.links a {
	font-weight: 600;
	text-decoration: none;
}

.links a:hover {
	color: var(--go-text);
	text-decoration: underline;
	text-underline-offset: 3px;
}

.foot {
	margin-top: 26px;
}

.foot .uat-btn {
	display: inline-flex;
	align-items: center;
	gap: 6px;
}
</style>
