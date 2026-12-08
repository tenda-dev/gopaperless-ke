<!--
  - SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<form class="referral-config" novalidate @submit.prevent="submit">
		<GpAlert v-if="readOnly" tone="info">
			{{ t('libresign', 'The referral programme is locked once the campaign is active, so participants are not surprised mid-campaign.') }}
		</GpAlert>

		<GpFormRow :label="t('libresign', 'Qualifying action')" for-id="rc-action" :hint="actionHint">
			<GpSelect id="rc-action" v-model="draft.qualifyingAction" :options="actionOptions" :disabled="readOnly" />
		</GpFormRow>
		<GpFormRow :label="t('libresign', 'Reward product')" for-id="rc-product">
			<GpSelect id="rc-product" v-model="draft.rewardProductCode" :options="productOptions" :disabled="readOnly" />
		</GpFormRow>
		<GpFormRow :label="t('libresign', 'Reward uses')" for-id="rc-uses" :error="errors.rewardUses">
			<template #default="{ describedBy, invalid }">
				<GpInput id="rc-uses" v-model="draft.rewardUses" type="number" :invalid="invalid" :described-by="describedBy" :disabled="readOnly" />
			</template>
		</GpFormRow>
		<GpFormRow :label="t('libresign', 'Link valid for (days)')" for-id="rc-ttl" :hint="t('libresign', 'How long an invitation link can be opened.')" :error="errors.tokenTtlDays">
			<template #default="{ describedBy, invalid }">
				<GpInput id="rc-ttl" v-model="draft.tokenTtlDays" type="number" :invalid="invalid" :described-by="describedBy" :disabled="readOnly" />
			</template>
		</GpFormRow>
		<GpFormRow v-if="usesAttributionWindow(draft.qualifyingAction)" :label="t('libresign', 'Attribution window (days)')" for-id="rc-window" :hint="t('libresign', 'How long after opening the link the invited person can still qualify.')" :error="errors.attributionDays">
			<template #default="{ describedBy, invalid }">
				<GpInput id="rc-window" v-model="draft.attributionDays" type="number" :invalid="invalid" :described-by="describedBy" :disabled="readOnly" />
			</template>
		</GpFormRow>
		<GpFormRow :label="t('libresign', 'Limit per invitation')" for-id="rc-per-invitation" :hint="t('libresign', 'Empty for no limit.')" :error="errors.maxPerInvitation">
			<template #default="{ describedBy, invalid }">
				<GpInput id="rc-per-invitation" v-model="draft.maxPerInvitation" type="number" :invalid="invalid" :described-by="describedBy" :disabled="readOnly" />
			</template>
		</GpFormRow>
		<GpFormRow :label="t('libresign', 'Limit for the campaign')" for-id="rc-per-campaign" :hint="t('libresign', 'Empty for no limit.')" :error="errors.maxPerCampaign">
			<template #default="{ describedBy, invalid }">
				<GpInput id="rc-per-campaign" v-model="draft.maxPerCampaign" type="number" :invalid="invalid" :described-by="describedBy" :disabled="readOnly" />
			</template>
		</GpFormRow>

		<GpUnsavedBar
			v-if="!readOnly"
			:changes="changes"
			:saving="saving"
			:title="t('libresign', 'Unsaved changes')"
			:save-label="t('libresign', 'Save programme')"
			:discard-label="t('libresign', 'Discard')"
			@save="submit"
			@discard="reset" />
	</form>
</template>

<script setup lang="ts">
import { t } from '@nextcloud/l10n'
import { computed, reactive, ref, watch } from 'vue'

import GpAlert from '@/components/ui/GpAlert.vue'
import GpFormRow from '@/components/ui/GpFormRow.vue'
import GpInput from '@/components/ui/GpInput.vue'
import GpSelect from '@/components/ui/GpSelect.vue'
import GpUnsavedBar from '@/components/ui/GpUnsavedBar.vue'
import type { ReferralConfigDto, ReferralConfigInput } from '@/store/campaignAdmin'

import { describeConfigChanges, draftFromConfig, toConfigInput, usesAttributionWindow, validateConfig, type ConfigDraft } from './campaignTerms'

const props = defineProps<{
	config: ReferralConfigDto | null
	readOnly: boolean
	saving: boolean
}>()

const emit = defineEmits<{
	(e: 'save', input: ReferralConfigInput): void
}>()

const actionOptions = [
	{ value: 'INVITATION_SENT', label: t('libresign', 'Invitation email is sent (inviter’s own action)') },
	{ value: 'LINK_CLICKED', label: t('libresign', 'Opens the link (needs both limits)') },
	{ value: 'REGISTRATION_COMPLETED', label: t('libresign', 'Creates an account') },
	{ value: 'FIRST_LOGIN', label: t('libresign', 'Signs in for the first time') },
	{ value: 'FIRST_SIGNATURE', label: t('libresign', 'Signs a document') },
]
const actionHint = computed(() => draft.qualifyingAction === 'INVITATION_SENT'
	? t('libresign', 'The inviter is rewarded when the invitation email is accepted by the mail server. Nothing the invited person does is needed.')
	: t('libresign', 'What an invited person does for the inviter to be rewarded.'))
const productOptions = [
	{ value: 'SIGN_DOCUMENT', label: t('libresign', 'Document signing') },
	{ value: 'CERTIFICATE_ACCESS', label: t('libresign', 'Certificate access') },
]
const fieldLabels: Record<keyof ConfigDraft, string> = {
	qualifyingAction: t('libresign', 'Qualifying action'),
	rewardProductCode: t('libresign', 'Reward product'),
	rewardUses: t('libresign', 'Reward uses'),
	tokenTtlDays: t('libresign', 'Link valid for (days)'),
	attributionDays: t('libresign', 'Attribution window (days)'),
	maxPerInvitation: t('libresign', 'Limit per invitation'),
	maxPerCampaign: t('libresign', 'Limit for the campaign'),
}

const draft = reactive<ConfigDraft>(draftFromConfig(props.config))
const errors = ref<Record<string, string>>({})

// An empty number input arrives as '' and must read as "no value".
function normalise(): ConfigDraft {
	const numeric = (v: unknown): number | null => v === '' || v === null || v === undefined ? null : Number(v)
	return {
		...draft,
		rewardUses: numeric(draft.rewardUses),
		tokenTtlDays: numeric(draft.tokenTtlDays),
		attributionDays: numeric(draft.attributionDays),
		maxPerInvitation: numeric(draft.maxPerInvitation),
		maxPerCampaign: numeric(draft.maxPerCampaign),
	}
}

const saved = computed(() => draftFromConfig(props.config))
const changes = computed(() => describeConfigChanges(saved.value, normalise(), key => fieldLabels[key]))

function reset() {
	Object.assign(draft, draftFromConfig(props.config))
	errors.value = {}
}

// Re-base on what the server now holds, e.g. after a save or a reload.
watch(() => props.config, reset)

function submit() {
	const current = normalise()
	const found = validateConfig(current)
	errors.value = Object.fromEntries(Object.entries(found).map(([k, v]) => [k, t('libresign', v)]))
	if (Object.keys(found).length > 0) {
		return
	}
	emit('save', toConfigInput(current))
}
</script>

<style scoped lang="scss">
.referral-config {
	display: grid;
	gap: 16px;
	max-width: 560px;
}
</style>
