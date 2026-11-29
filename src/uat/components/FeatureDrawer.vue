<!--
  - SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<template>
	<Drawer :title="feature.name" @close="emit('close')">
		<MetaChip category>{{ feature.category }}</MetaChip>
		<section>
			<span class="uat-label">{{ t('libresign', 'Owner: who to contact') }}</span>
			<p><strong>{{ owner?.team }}</strong></p>
			<p class="uat-muted">{{ owner?.contact }}</p>
		</section>
		<section>
			<span class="uat-label">{{ t('libresign', 'Description') }}</span>
			<p>{{ feature.description }}</p>
		</section>
		<section>
			<span class="uat-label">{{ t('libresign', 'Tested in journeys') }}</span>
			<div v-if="testedIn.length" class="uat-card">
				<router-link v-for="journey in testedIn"
					:key="journey.id"
					class="uat-row"
					:to="{ name: 'uatJourney', params: { journeyId: journey.id } }"
					@click="emit('close')">
					<span class="uat-row__title">{{ journey.name }} <StatusBadge :status="journey.status" /></span>
				</router-link>
			</div>
			<p v-else class="uat-muted">{{ t('libresign', 'No journey covers this feature yet.') }}</p>
		</section>
	</Drawer>
</template>

<script setup lang="ts">
import type { Feature } from '../types'

import { computed } from 'vue'

import { t } from '@nextcloud/l10n'

import Drawer from './Drawer.vue'
import MetaChip from './MetaChip.vue'
import StatusBadge from './StatusBadge.vue'

import { journeysForFeature, ownerForFeature } from '../content'

const props = defineProps<{ feature: Feature }>()
const emit = defineEmits<{ close: [] }>()

const owner = computed(() => ownerForFeature(props.feature.id))
const testedIn = computed(() => journeysForFeature(props.feature.id))
</script>

<style scoped lang="scss">
section { margin-top: 18px; }
</style>
