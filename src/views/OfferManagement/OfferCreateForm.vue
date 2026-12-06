<!--
  - SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<form class="offer-create" novalidate @submit.prevent="submit">
		<GpFormRow :label="t('libresign', 'Code')" for-id="offer-code" :hint="t('libresign', 'Stable identifier, e.g. PACK_50. It cannot be changed later.')" :error="errors.code">
			<template #default="{ describedBy, invalid }">
				<GpInput id="offer-code" v-model="code" :invalid="invalid" :described-by="describedBy" />
			</template>
		</GpFormRow>
		<GpFormRow :label="t('libresign', 'Classification')" for-id="offer-classification">
			<GpSelect id="offer-classification" v-model="classification" :options="classificationOptions" />
		</GpFormRow>
		<GpFormRow :label="t('libresign', 'Product')" for-id="offer-product">
			<GpSelect id="offer-product" v-model="productCode" :options="productOptions" />
		</GpFormRow>
		<GpFormRow :label="t('libresign', 'Starts')" for-id="offer-starts" :hint="t('libresign', 'Optional.')">
			<GpInput id="offer-starts" v-model="startsAt" type="date" />
		</GpFormRow>
		<GpFormRow :label="t('libresign', 'Ends')" for-id="offer-ends" :hint="t('libresign', 'Optional.')">
			<GpInput id="offer-ends" v-model="endsAt" type="date" />
		</GpFormRow>
		<div class="offer-create__actions">
			<GpButton :disabled="saving" @click="emit('cancel')">{{ t('libresign', 'Cancel') }}</GpButton>
			<GpButton type="submit" variant="primary" :loading="saving">{{ t('libresign', 'Create draft') }}</GpButton>
		</div>
	</form>
</template>

<script setup lang="ts">
import { t } from '@nextcloud/l10n'
import { reactive, ref } from 'vue'

import GpButton from '@/components/ui/GpButton.vue'
import GpFormRow from '@/components/ui/GpFormRow.vue'
import GpInput from '@/components/ui/GpInput.vue'
import GpSelect from '@/components/ui/GpSelect.vue'
import type { CreateDraftInput, OfferClassification } from '@/store/offerAdmin'

defineProps<{ saving: boolean }>()

const emit = defineEmits<{
	(e: 'submit', input: CreateDraftInput): void
	(e: 'cancel'): void
}>()

const classificationOptions = [
	{ value: 'CREDIT_PACK', label: t('libresign', 'Credit pack') },
	{ value: 'PROMOTIONAL', label: t('libresign', 'Promotional') },
]
const productOptions = [
	{ value: 'SIGN_DOCUMENT', label: t('libresign', 'Document signing') },
	{ value: 'CERTIFICATE_ACCESS', label: t('libresign', 'Certificate access') },
]

const code = ref<string | number | null>('')
const classification = ref<string | null>('CREDIT_PACK')
const productCode = ref<string | null>('SIGN_DOCUMENT')
const startsAt = ref<string | number | null>('')
const endsAt = ref<string | number | null>('')
const errors = reactive<{ code?: string }>({})

function submit() {
	const trimmed = String(code.value ?? '').trim()
	if (trimmed === '') {
		errors.code = t('libresign', 'Enter a code.')
		return
	}
	errors.code = undefined
	emit('submit', {
		code: trimmed,
		classification: classification.value as OfferClassification,
		productCode: productCode.value as string,
		startsAt: startsAt.value ? String(startsAt.value) : null,
		endsAt: endsAt.value ? String(endsAt.value) : null,
	})
}
</script>

<style scoped lang="scss">
.offer-create {
	display: grid;
	gap: 16px;
	grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));

	&__actions {
		display: flex;
		gap: 8px;
		grid-column: 1 / -1;
		justify-content: flex-end;
	}
}
</style>
