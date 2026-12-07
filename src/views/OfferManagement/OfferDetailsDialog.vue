<!--
  - SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<NcDialog
		v-if="open"
		:name="offer ? offer.code : t('libresign', 'Offer')"
		size="large"
		@update:open="requestClose">
		<div class="offer-dialog">
			<GpAlert v-if="feedback" :tone="feedback.tone">{{ feedback.message }}</GpAlert>
			<GpAlert v-if="error" tone="danger">{{ error }}</GpAlert>
			<GpLoader v-if="!offer && loading" />
			<OfferDetail
				v-else-if="offer"
				:offer="offer"
				:versions="versions"
				:saving="saving"
				@new-version="emit('new-version')"
				@retire="emit('retire')" />
		</div>
	</NcDialog>
</template>

<script setup lang="ts">
import { t } from '@nextcloud/l10n'
import NcDialog from '@nextcloud/vue/components/NcDialog'

import GpLoader from '@/components/Common/GpLoader.vue'
import GpAlert from '@/components/ui/GpAlert.vue'
import type { OfferDto, OfferVersionDto } from '@/store/offerAdmin'

import OfferDetail from './OfferDetail.vue'

const props = defineProps<{
	open: boolean
	offer: OfferDto | null
	versions: OfferVersionDto[]
	loading: boolean
	saving: boolean
	error: string | null
	feedback: { tone: 'success' | 'danger' | 'warning', message: string } | null
}>()

const emit = defineEmits<{
	(e: 'new-version'): void
	(e: 'retire'): void
	(e: 'close'): void
}>()

function requestClose() {
	if (!props.saving) {
		emit('close')
	}
}
</script>

<style scoped lang="scss">
.offer-dialog {
	display: grid;
	gap: 16px;
	padding: 4px 20px 20px;
}
</style>
