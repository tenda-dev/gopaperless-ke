<!--
  - SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<form class="offer-terms" novalidate @submit.prevent="submit">
		<div class="offer-terms__grid">
			<GpFormRow :label="t('libresign', 'Quantity model')" for-id="terms-model">
				<GpSelect id="terms-model" v-model="draft.quantityModel" :options="modelOptions" />
			</GpFormRow>
			<GpFormRow :label="t('libresign', 'Unit price (minor units)')" for-id="terms-unit" :hint="unitHint" :error="errors.unitAmount">
				<template #default="{ describedBy, invalid }">
					<GpInput id="terms-unit" v-model="draft.unitAmount" type="number" :invalid="invalid" :described-by="describedBy" />
				</template>
			</GpFormRow>
			<GpFormRow :label="t('libresign', 'Currency')" for-id="terms-currency">
				<GpInput id="terms-currency" v-model="draft.currency" />
			</GpFormRow>
			<GpFormRow :label="t('libresign', 'Minimum quantity')" for-id="terms-min" :error="errors.minQuantity">
				<template #default="{ describedBy, invalid }">
					<GpInput id="terms-min" v-model="draft.minQuantity" type="number" :invalid="invalid" :described-by="describedBy" />
				</template>
			</GpFormRow>
			<GpFormRow :label="t('libresign', 'Maximum quantity')" for-id="terms-max" :error="errors.maxQuantity">
				<template #default="{ describedBy, invalid }">
					<GpInput id="terms-max" v-model="draft.maxQuantity" type="number" :invalid="invalid" :described-by="describedBy" />
				</template>
			</GpFormRow>
			<GpFormRow :label="t('libresign', 'Quantity step')" for-id="terms-step" :error="errors.quantityStep">
				<template #default="{ describedBy, invalid }">
					<GpInput id="terms-step" v-model="draft.quantityStep" type="number" :invalid="invalid" :described-by="describedBy" />
				</template>
			</GpFormRow>
			<GpFormRow :label="t('libresign', 'Pricing rule')" for-id="terms-rule">
				<GpSelect id="terms-rule" v-model="draft.pricingType" :options="ruleOptions" />
			</GpFormRow>
			<GpFormRow v-if="draft.pricingType === 'flat'" :label="t('libresign', 'Flat discount (minor units)')" for-id="terms-flat" :error="errors.flatAmount">
				<template #default="{ describedBy, invalid }">
					<GpInput id="terms-flat" v-model="draft.flatAmount" type="number" :invalid="invalid" :described-by="describedBy" />
				</template>
			</GpFormRow>
			<GpFormRow v-if="draft.pricingType === 'percent'" :label="t('libresign', 'Percent discount (basis points)')" for-id="terms-bps" :hint="t('libresign', '1000 = 10%')" :error="errors.percentBps">
				<template #default="{ describedBy, invalid }">
					<GpInput id="terms-bps" v-model="draft.percentBps" type="number" :invalid="invalid" :described-by="describedBy" />
				</template>
			</GpFormRow>
		</div>
		<GpFormRow v-if="draft.pricingType === 'tiered'" :label="t('libresign', 'Tiered rule (JSON)')" for-id="terms-tiers" :hint="t('libresign', 'Validated by the server when you publish.')" :error="errors.tiersJson">
			<template #default="{ describedBy, invalid }">
				<textarea
					id="terms-tiers"
					v-model="draft.tiersJson"
					class="offer-terms__json"
					rows="8"
					spellcheck="false"
					:aria-invalid="invalid ? 'true' : undefined"
					:aria-describedby="describedBy" />
			</template>
		</GpFormRow>
		<GpUnsavedBar
			:changes="changes"
			:saving="saving"
			:title="t('libresign', 'Unpublished changes')"
			:save-label="publishLabel"
			:discard-label="t('libresign', 'Discard')"
			@save="submit"
			@discard="reset" />
	</form>
</template>

<script setup lang="ts">
import { t } from '@nextcloud/l10n'
import { computed, reactive, ref, watch } from 'vue'

import GpFormRow from '@/components/ui/GpFormRow.vue'
import GpInput from '@/components/ui/GpInput.vue'
import GpSelect from '@/components/ui/GpSelect.vue'
import GpUnsavedBar from '@/components/ui/GpUnsavedBar.vue'
import type { OfferVersionDto, PublishInput } from '@/store/offerAdmin'

import {
	describeChanges,
	draftFromVersion,
	formatMinor,
	toPublishInput,
	validateDraft,
	type TermsDraft,
} from './offerTerms'

const props = defineProps<{
	version: OfferVersionDto | null
	saving: boolean
}>()

const emit = defineEmits<{
	(e: 'publish', terms: PublishInput): void
}>()

const modelOptions = [
	{ value: 'FIXED', label: t('libresign', 'Fixed quantity') },
	{ value: 'FLEXIBLE', label: t('libresign', 'Flexible quantity') },
]
const ruleOptions = [
	{ value: 'none', label: t('libresign', 'No discount') },
	{ value: 'flat', label: t('libresign', 'Flat discount') },
	{ value: 'percent', label: t('libresign', 'Percent discount') },
	{ value: 'tiered', label: t('libresign', 'Tiered') },
]

const base = computed(() => draftFromVersion(props.version))
const draft = reactive<TermsDraft>({ ...base.value })
const errors = ref<Record<string, string>>({})

// Rebase on whatever is current, including after a conflicting publication.
watch(() => props.version?.id ?? null, reset)

function reset() {
	Object.assign(draft, base.value)
	errors.value = {}
}

const changes = computed(() => describeChanges(draft, base.value))
const publishLabel = computed(() => props.version === null
	? t('libresign', 'Publish first version')
	: t('libresign', 'Publish version {n}', { n: props.version.version + 1 }))
const unitHint = computed(() => draft.unitAmount === null ? undefined : formatMinor(draft.unitAmount, draft.currency))

function submit() {
	errors.value = validateDraft(draft)
	if (Object.keys(errors.value).length > 0) {
		return
	}
	emit('publish', toPublishInput(draft))
}
</script>

<style scoped lang="scss">
.offer-terms {
	display: grid;
	gap: 16px;

	&__grid {
		display: grid;
		gap: 16px;
		grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
	}

	&__json {
		width: 100%;
		padding: 10px 12px;
		background: var(--color-main-background);
		color: var(--color-main-text);
		border: 1px solid var(--color-border-dark, var(--color-border));
		border-radius: var(--tenda-radius-md, 8px);
		font: 400 13px/1.5 'IBM Plex Mono', ui-monospace, monospace;

		&:focus-visible {
			outline: 2px solid var(--color-primary-element, #04d56d);
			outline-offset: 2px;
		}
	}
}
</style>
