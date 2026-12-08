<!--
  - SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<NcDialog
		v-if="open"
		:name="title"
		size="large"
		:close-on-click-outside="false"
		@update:open="requestClose">
		<div class="offer-dialog">
			<p class="offer-dialog__intro">
				{{ offer.currentVersion
					? t('libresign', 'The form starts from the live version. Publishing creates the next immutable version; earlier quotes keep the price they were given.')
					: t('libresign', 'This offer has no published terms and is not on sale. Publishing its first version puts it on sale.') }}
			</p>
			<GpAlert v-if="feedback" :tone="feedback.tone">{{ feedback.message }}</GpAlert>
			<GpAlert v-if="discardPrompt" tone="warning" data-test="discard-prompt">
				{{ t('libresign', 'You have unpublished changes. Closing now discards them.') }}
				<template #actions>
					<GpButton size="sm" @click="discardPrompt = false">{{ t('libresign', 'Keep editing') }}</GpButton>
					<GpButton size="sm" variant="danger" @click="emit('close')">{{ t('libresign', 'Discard and close') }}</GpButton>
				</template>
			</GpAlert>
			<OfferTermsForm
				:version="offer.currentVersion"
				:saving="saving"
				@publish="terms => emit('publish', terms)"
				@dirty-change="value => dirty = value" />
			<div class="offer-dialog__footer">
				<GpButton :disabled="saving" @click="requestClose">{{ t('libresign', 'Back to offer') }}</GpButton>
			</div>
		</div>
	</NcDialog>
</template>

<script setup lang="ts">
import { t } from '@nextcloud/l10n'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import { computed, ref, watch } from 'vue'

import GpAlert from '@/components/ui/GpAlert.vue'
import GpButton from '@/components/ui/GpButton.vue'
import type { OfferDto, PublishInput } from '@/store/offerAdmin'

import OfferTermsForm from './OfferTermsForm.vue'

const props = defineProps<{
	open: boolean
	offer: OfferDto
	saving: boolean
	feedback: { tone: 'success' | 'danger' | 'warning', message: string } | null
}>()

const emit = defineEmits<{
	(e: 'publish', terms: PublishInput): void
	(e: 'close'): void
}>()

const dirty = ref(false)
const discardPrompt = ref(false)

const title = computed(() => props.offer.currentVersion
	? t('libresign', 'New version of {code}', { code: props.offer.code })
	: t('libresign', 'First version of {code}', { code: props.offer.code }))

watch(() => props.open, () => {
	dirty.value = false
	discardPrompt.value = false
})

/**
 * Never abandons a publication in flight, and never silently throws away
 * edits the administrator has not published.
 */
function requestClose() {
	if (props.saving) {
		return
	}
	if (dirty.value) {
		discardPrompt.value = true
		return
	}
	emit('close')
}
</script>

<style scoped lang="scss">
.offer-dialog {
	display: grid;
	gap: 16px;
	padding: 4px 20px 20px;

	&__intro { margin: 0; color: var(--color-text-maxcontrast); font-size: 14px; }
	&__footer { display: flex; justify-content: flex-end; }
}
</style>
