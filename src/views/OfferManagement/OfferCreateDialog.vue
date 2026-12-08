<!--
  - SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<NcDialog
		v-if="open"
		:name="t('libresign', 'Create offer')"
		size="normal"
		:close-on-click-outside="false"
		@update:open="requestClose">
		<div class="offer-dialog">
			<p class="offer-dialog__intro">
				{{ t('libresign', 'An offer is what customers can buy. It starts as a draft with no terms; you set its pricing by publishing its first version.') }}
			</p>
			<GpAlert v-if="error" tone="danger">{{ error }}</GpAlert>
			<OfferCreateForm :saving="saving" @submit="input => emit('submit', input)" @cancel="requestClose" />
		</div>
	</NcDialog>
</template>

<script setup lang="ts">
import { t } from '@nextcloud/l10n'
import NcDialog from '@nextcloud/vue/components/NcDialog'

import GpAlert from '@/components/ui/GpAlert.vue'
import type { CreateDraftInput } from '@/store/offerAdmin'

import OfferCreateForm from './OfferCreateForm.vue'

const props = defineProps<{
	open: boolean
	saving: boolean
	error: string | null
}>()

const emit = defineEmits<{
	(e: 'submit', input: CreateDraftInput): void
	(e: 'close'): void
}>()

/** A request in flight is never abandoned by closing the dialog. */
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

	&__intro { margin: 0; color: var(--color-text-maxcontrast); font-size: 14px; }
}
</style>
