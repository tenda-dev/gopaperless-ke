<!--
  - SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<!-- A button only where gating allows; otherwise it says why there is no checklist. -->
<template>
	<button v-if="canDownload(journey)" type="button" class="button-vue uat-btn"
		:class="{ 'uat-btn--primary': primary }" :disabled="state === 'busy'"
		:aria-label="state === 'idle' && label ? `${label}: ${journey.name}` : undefined" @click="download">
		<span v-if="state === 'busy'" class="spinner" aria-hidden="true" />
		<UiIcon v-else :path="state === 'done' ? mdiCheck : mdiTrayArrowDown" :size="18" />
		{{ state === 'busy' ? t('libresign', 'Preparing') : state === 'done' ? t('libresign', 'Downloaded') : label ||
			t('libresign', 'Download Excel checklist') }}
	</button>
	<p v-else class="no-download">
		{{ journey.status === 'planned'
			? t('libresign', 'Planned: no checklist yet.')
			: t('libresign', 'Draft: the checklist opens after owner review.') }}
	</p>
</template>

<script setup lang="ts">
import type { Journey } from '../types'

import { ref } from 'vue'
import { toast } from 'vue-sonner'

import { t } from '@nextcloud/l10n'

import { mdiCheck, mdiTrayArrowDown } from '@mdi/js'

import UiIcon from './UiIcon.vue'

import { checklistFileName, downloadChecklist } from '../lib/checklist'
import { canDownload } from '../lib/gating'

const props = defineProps<{ journey: Journey, label?: string, primary?: boolean }>()
const state = ref<'idle' | 'busy' | 'done'>('idle')

function download(): void {
	state.value = 'busy'
	// A short delay so the busy state paints; generation itself is near instant.
	setTimeout(() => {
		try {
			downloadChecklist(props.journey)
			toast.success(t('libresign', 'Checklist downloaded'), { description: checklistFileName(props.journey) })
			state.value = 'done'
			setTimeout(() => { state.value = 'idle' }, 2200)
		} catch (error) {
			console.error(error)
			state.value = 'idle'
			toast.error(t('libresign', 'The checklist could not be created. Please try again.'))
		}
	}, 150)
}
</script>

<style scoped>
.spinner {
	width: 16px;
	height: 16px;
	border: 2px solid currentcolor;
	border-inline-end-color: transparent;
	border-radius: 50%;
	animation: uat-spin .7s linear infinite;
}

.no-download {
	color: var(--slate);
	font-size: 12.5px;
}
</style>
