<!--
  - SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<template>
	<div class="uat-page">
		<header class="uat-page-head">
			<h1>{{ t('libresign', 'Teams, Features & Owners') }}</h1>
			<p>{{ t('libresign', 'A team owns features; features are tested through journeys. Open a team to see what it owns and which journeys cover it.') }}</p>
		</header>

		<!-- Team discovery cards: open the team details, or copy its shareable link. -->
		<div class="teams">
			<div v-for="card in teamCards" :key="card.id" class="team-card">
				<button type="button" class="button-vue team-card__open" @click="openTeam(card.slug)">
					<strong>{{ card.name }}</strong>
					<span class="team-card__meta">{{ card.members.join(', ') }} · {{ n('libresign', '%n feature', '%n features', card.count) }}</span>
					<small>{{ card.description }}</small>
				</button>
				<button type="button"
					class="button-vue uat-iconbtn team-card__copy"
					:aria-label="t('libresign', 'Copy link to {team}', { team: card.name })"
					@click.stop="copyLink({ name: 'uatTeam', params: { teamSlug: card.slug } })">
					<UiIcon :path="mdiLinkVariant" :size="18" />
				</button>
			</div>
		</div>
		<p class="contact muted">
			<UiIcon :path="mdiInformationOutline" :size="16" />
			{{ t('libresign', 'Contact channels are not yet confirmed. Report findings through the team’s existing Plane process.') }}
		</p>

		<SegmentedControl v-model="team" class="team-filter" :label="t('libresign', 'Filter by team')" :options="teamOptions" />
		<SearchField v-model="query" class="search-gap" :label="t('libresign', 'Search features or teams')" />
		<FilterChips v-model="category" />
		<p class="sr-only" role="status">{{ n('libresign', '%n feature shown', '%n features shown', results.length) }}</p>

		<section v-for="group in groups" :key="group.name" class="group">
			<h2>{{ group.name }}</h2>
			<ul>
				<FeatureRow v-for="feature in group.items"
					:key="feature.id"
					:feature="feature"
					:open="openId === feature.id"
					@toggle="openId = openId === feature.id ? '' : feature.id" />
			</ul>
		</section>

		<EmptyState v-if="!results.length" :icon="mdiMagnifyClose" :title="t('libresign', 'No features match your search.')">
			{{ t('libresign', 'Try fewer words, or clear the filters.') }}
			<template #action>
				<button type="button" class="button-vue uat-btn" @click="router.replace({ query: {} })">{{ t('libresign', 'Clear search and filters') }}</button>
			</template>
		</EmptyState>

		<!-- Shareable team modal: opened by /teams/:teamSlug, refresh-safe. -->
		<TeamDetailsModal v-if="activeTeam" :team="activeTeam" @close="closeTeam" />
		<Drawer v-else-if="teamNotFound" :title="t('libresign', 'Team not found')" @close="closeTeam">
			<p class="uat-muted">{{ t('libresign', 'That team link is not valid. Choose a team above.') }}</p>
		</Drawer>
	</div>
</template>

<script setup lang="ts">
import type { CategoryFilter } from '../lib/filter'

import { computed, onMounted } from 'vue'
import { useRouter } from 'vue-router'

import { n, t } from '@nextcloud/l10n'

import { mdiInformationOutline, mdiLinkVariant, mdiMagnifyClose } from '@mdi/js'

import Drawer from '../components/Drawer.vue'
import EmptyState from '../components/EmptyState.vue'
import FeatureRow from '../components/FeatureRow.vue'
import FilterChips from '../components/FilterChips.vue'
import SearchField from '../components/SearchField.vue'
import SegmentedControl from '../components/SegmentedControl.vue'
import TeamDetailsModal from '../components/TeamDetailsModal.vue'
import UiIcon from '../components/UiIcon.vue'

import { useQuery, useShare } from '../composables/useUi'
import { featuresForTeam, features, teamBySlug, teams } from '../content'
import { filterFeatures } from '../lib/filter'
import { CATEGORIES } from '../types'

const props = defineProps<{ teamSlug?: string }>()

const router = useRouter()
const { copyLink } = useShare()
const query = useQuery('q', '')
const categoryQuery = useQuery('cat', 'All')
const category = computed({
	get: () => categoryQuery.value as CategoryFilter,
	set: (value) => { categoryQuery.value = value },
})
const team = useQuery('team', 'all')
const openId = useQuery('f', '')

const teamCards = teams.map((entry) => ({ ...entry, count: featuresForTeam(entry.id).length }))
const teamOptions = [
	{ value: 'all', label: t('libresign', 'All teams') },
	...teams.map((entry) => ({ value: entry.id, label: entry.shortName })),
]

const results = computed(() => filterFeatures(features, query.value, category.value)
	.filter((feature) => team.value === 'all' || feature.teamId === team.value))
const groups = computed(() => CATEGORIES.map((name) => ({ name, items: results.value.filter((feature) => feature.category === name) }))
	.filter((group) => group.items.length))

// Team modal, resolved from the URL slug so it is shareable and refresh-safe.
const activeTeam = computed(() => props.teamSlug ? teamBySlug(props.teamSlug) : undefined)
const teamNotFound = computed(() => Boolean(props.teamSlug) && !activeTeam.value)

function openTeam(slug: string) {
	router.push({ name: 'uatTeam', params: { teamSlug: slug }, query: router.currentRoute.value.query })
}
function closeTeam() {
	router.push({ name: 'uatFeatures', query: router.currentRoute.value.query })
}

onMounted(() => {
	if (openId.value) {
		setTimeout(() => document.getElementById(`feature-${openId.value}`)?.scrollIntoView({ block: 'center' }), 220)
	}
})
</script>

<style scoped>
.teams { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }

.team-card { position: relative; display: flex; background: var(--mist); border: 1px solid transparent; border-radius: var(--r-surface); transition: background .15s, border-color .15s, box-shadow .2s var(--ease); }

.team-card:hover { border-color: var(--line-strong); }

.team-card__open { display: grid; gap: 4px; flex: 1; padding: 18px; text-align: start; background: none; border: 0; cursor: pointer; }

.team-card__open strong { font: 600 16px/1.35 var(--display); }

.team-card__meta { color: var(--ink); font-size: 13px; font-weight: 600; }

.team-card__open small { color: var(--slate); font-size: 13px; line-height: 1.5; }

.team-card__copy { position: absolute; top: 12px; inset-inline-end: 12px; }

.contact { display: flex; align-items: flex-start; gap: 7px; margin-top: 12px; font-size: 13px; }

.contact .uat-icon { flex: none; margin-top: 2px; }

.team-filter { margin-top: 24px; max-width: 520px; }

.search-gap { margin-top: 16px; }

.group { display: grid; grid-template-columns: 180px minmax(0, 1fr); gap: 24px; margin-top: 36px; }

.group h2 { padding-top: 16px; font-size: 16px; }

.group ul { list-style: none; border-top: 1px solid var(--line); }
@media (max-width: 999px) {
	.teams { grid-template-columns: 1fr; }
	.group { grid-template-columns: 1fr; gap: 8px; margin-top: 28px; }
	.group h2 { padding-top: 0; }
}
</style>
