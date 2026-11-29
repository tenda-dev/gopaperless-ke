<!--
  - SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<!-- One feature: owner at a glance, details on expand. Values come from the registry unchanged. -->
<template>
	<li :id="`feature-${feature.id}`" class="item" :class="{ open }">
		<button type="button" class="button-vue feat" :aria-expanded="open" :aria-controls="`panel-${feature.id}`"
			@click="emit('toggle')">
			<span class="feat__name"><strong>{{ feature.name }}</strong><span>{{ feature.description }}</span></span>
			<span class="feat__owner">
				<OwnerChip :id="feature.ownerId" />{{ ownerView(feature.ownerId).name }}
			</span>
			<UiIcon class="feat__chev" :path="mdiChevronDown" />
		</button>
		<div :id="`panel-${feature.id}`" class="fold">
			<div :inert="!open">
				<dl>
					<div>
						<dt>{{ t('libresign', 'Team') }}</dt>
						<dd>{{ teamNames }}<small>{{ owningTeams.length > 1 ? t('libresign', 'Shared across teams') :
							t('libresign', 'Primary owner') }}</small></dd>
					</div>
					<div>
						<dt>{{ t('libresign', 'Feature owner') }}</dt>
						<dd>{{ ownerView(feature.ownerId).team }}<small>Contact: {{ ownerView(feature.ownerId).contact
								}}</small></dd>
					</div>
					<div v-if="feature.status">
						<dt>{{ t('libresign', 'Build note') }}</dt>
						<dd>{{ feature.status }}</dd>
					</div>
					<div>
						<dt>{{ t('libresign', 'Tested by') }}</dt>
						<dd v-if="tests.length">
							<router-link v-for="journey in tests" :key="journey.id"
								:to="{ name: 'uatJourney', params: { journeyId: journey.id } }">
								<span>{{ journey.name }}</span>
								<StatusBadge :status="journey.status" />
							</router-link>
						</dd>
						<dd v-else>{{ t('libresign', 'No journey covers this feature yet.') }}</dd>
					</div>
					<div>
						<dt>{{ t('libresign', 'Feature ID') }}</dt>
						<dd><code>{{ feature.id }}</code></dd>
					</div>
				</dl>
			</div>
		</div>
	</li>
</template>

<script setup lang="ts">
import type { Feature } from '../types'

import { computed } from 'vue'

import { t } from '@nextcloud/l10n'

import { mdiChevronDown } from '@mdi/js'

import OwnerChip from './OwnerChip.vue'
import StatusBadge from './StatusBadge.vue'
import UiIcon from './UiIcon.vue'

import { journeysForFeature, teamsForFeature } from '../content'
import { ownerView } from '../lib/catalogue'

const props = defineProps<{ feature: Feature, open: boolean }>()
const emit = defineEmits<{ toggle: [] }>()
const tests = computed(() => journeysForFeature(props.feature.id))
const owningTeams = computed(() => teamsForFeature(props.feature.id))
const teamNames = computed(() => owningTeams.value.map((team) => team.name).join(' & '))
</script>

<style scoped>
.item {
	border-bottom: 1px solid var(--line);
	transition: background .2s;
}

.item.open {
	background: var(--mist);
}

.feat {
	display: grid;
	grid-template-columns: minmax(0, 1fr) 190px 20px;
	align-items: center;
	gap: 16px;
	width: 100%;
	padding: 15px 12px;
	text-align: start;
	cursor: pointer;
}

.feat:hover {
	background: var(--mist);
}

.feat:focus-visible {
	outline-offset: -2px;
}

.feat__name {
	display: grid;
	gap: 1px;
}

.feat__name strong {
	font: 600 15.5px/1.4 var(--display);
}

.feat__name span {
	color: var(--slate);
	font-size: 13.5px;
	line-height: 1.5;
}

.feat__owner {
	display: flex;
	align-items: center;
	gap: 10px;
	font-size: 13.5px;
	font-weight: 600;
}

.feat__chev {
	color: var(--slate);
	transition: transform .24s var(--ease);
}

.open .feat__chev {
	transform: rotate(180deg);
}

.fold {
	display: grid;
	grid-template-rows: 0fr;
	transition: grid-template-rows .26s var(--ease);
}

.open .fold {
	grid-template-rows: 1fr;
}

.fold>div {
	min-height: 0;
	overflow: hidden;
}

dl {
	padding: 2px 12px 16px;
}

dl>div {
	display: grid;
	grid-template-columns: 100px minmax(0, 1fr);
	gap: 12px;
	padding: 10px 0;
	border-top: 1px solid var(--line-strong);
	font-size: 14px;
}

dt {
	color: var(--slate);
	font-weight: 400;
}

dd small {
	display: block;
	color: var(--slate);
	font-size: 12.5px;
}

dd a {
	display: flex;
	flex-wrap: wrap;
	justify-content: space-between;
	gap: 2px 16px;
	padding: 5px 0;
	font-weight: 600;
}

dd a:hover>span:first-child {
	color: var(--go-text);
	text-decoration: underline;
	text-underline-offset: 3px;
}

@media (max-width: 599px) {
	.feat {
		grid-template-columns: minmax(0, 1fr) 20px;
		gap: 8px 12px;
		padding-inline: 4px;
	}

	.feat__owner {
		grid-column: 1;
		grid-row: 2;
	}

	.feat__chev {
		grid-column: 2;
		grid-row: 1;
	}

	dl {
		padding-inline: 4px;
	}

	dl>div {
		grid-template-columns: 1fr;
		gap: 2px;
	}
}
</style>
