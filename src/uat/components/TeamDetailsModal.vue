<!--
  - SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<!-- Team details: responsibilities, members, the features the team owns, and the
     journeys that test those features. Reachable by the team's shareable URL. -->
<template>
	<Drawer :title="team.name" @close="emit('close')">
		<div class="team-share">
			<MetaChip>{{ n('libresign', '%n member', '%n members', team.members.length) }}</MetaChip>
			<button type="button" class="button-vue uat-btn team-share__copy" @click="copyLink({ name: 'uatTeam', params: { teamSlug: team.slug } })">
				<UiIcon :path="mdiLinkVariant" :size="18" />
				{{ t('libresign', 'Copy team link') }}
			</button>
		</div>

		<section>
			<span class="uat-label">{{ t('libresign', 'Responsibilities') }}</span>
			<p>{{ team.description }}</p>
			<ul class="bullets">
				<li v-for="item in team.responsibilities" :key="item">{{ item }}</li>
			</ul>
		</section>

		<section>
			<span class="uat-label">{{ t('libresign', 'Members') }}</span>
			<p>{{ team.members.join(', ') }}</p>
		</section>

		<section>
			<span class="uat-label">{{ n('libresign', '%n feature owned', '%n features owned', ownedFeatures.length) }}</span>
			<div v-if="ownedFeatures.length" class="uat-card">
				<router-link v-for="feature in ownedFeatures"
					:key="feature.id"
					class="uat-row"
					:to="{ name: 'uatFeatures', query: { f: feature.id } }">
					<span class="uat-row__title">{{ feature.name }}</span>
					<MetaChip category>{{ feature.category }}</MetaChip>
				</router-link>
			</div>
			<p v-else class="uat-muted">{{ t('libresign', 'No features assigned yet.') }}</p>
		</section>

		<section>
			<span class="uat-label">{{ n('libresign', '%n journey covers these features', '%n journeys cover these features', coveredJourneys.length) }}</span>
			<div v-if="coveredJourneys.length" class="uat-card">
				<router-link v-for="journey in coveredJourneys"
					:key="journey.id"
					class="uat-row"
					:to="{ name: 'uatJourney', params: { journeyId: journey.slug } }">
					<span class="uat-row__title">{{ journey.name }} <StatusBadge :status="journey.status" /></span>
				</router-link>
			</div>
			<p v-else class="uat-muted">{{ t('libresign', 'No journey covers these features yet.') }}</p>
		</section>
	</Drawer>
</template>

<script setup lang="ts">
import type { Team } from '../types'

import { computed } from 'vue'

import { n, t } from '@nextcloud/l10n'

import { mdiLinkVariant } from '@mdi/js'

import Drawer from './Drawer.vue'
import MetaChip from './MetaChip.vue'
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

<style scoped lang="scss">
section { margin-top: 18px; }
.team-share { display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap; }
.team-share__copy { display: inline-flex; align-items: center; gap: 6px; }
.bullets { margin: 8px 0 0; padding-inline-start: 18px; }
.bullets li { margin: 3px 0; color: var(--slate); font-size: 13.5px; line-height: 1.5; }
</style>
