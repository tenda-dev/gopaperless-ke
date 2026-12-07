<!--
  - SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div class="campaign-management">
		<header class="campaign-management__header">
			<div>
				<h2 class="campaign-management__title">{{ t('libresign', 'Campaigns') }}</h2>
				<p class="campaign-management__subtitle">{{ t('libresign', 'Time-boxed growth programmes, with referral rewards and the offers they promote.') }}</p>
			</div>
			<GpButton variant="primary" @click="toggleCreate">
				<template #icon><NcIconSvgWrapper :path="mdiPlus" :size="18" /></template>
				{{ t('libresign', 'New campaign') }}
			</GpButton>
		</header>

		<GpAlert v-if="feedback" :tone="feedback.tone" dismissible :dismiss-label="t('libresign', 'Dismiss')" @dismiss="feedback = null">
			{{ feedback.message }}
		</GpAlert>

		<GpCard v-if="showCreate" :title="t('libresign', 'New campaign draft')">
			<form class="campaign-management__create" novalidate @submit.prevent="onCreate">
				<GpFormRow :label="t('libresign', 'Type')" for-id="campaign-type" :hint="typeHint" :error="errors.type">
					<template #default="{ describedBy, invalid }">
						<GpSelect id="campaign-type" v-model="type" :options="typeOptions" :placeholder="t('libresign', 'Choose a type')" :invalid="invalid" :described-by="describedBy" />
					</template>
				</GpFormRow>
				<GpFormRow v-if="type === CUSTOM_TYPE" :label="t('libresign', 'Code')" for-id="campaign-code" :hint="t('libresign', 'Stable identifier, e.g. LAUNCH_2027. It cannot be changed or reused.')" :error="errors.code">
					<template #default="{ describedBy, invalid }">
						<GpInput id="campaign-code" v-model="code" :invalid="invalid" :described-by="describedBy" />
					</template>
				</GpFormRow>
				<GpFormRow :label="t('libresign', 'Name')" for-id="campaign-name" :error="errors.name">
					<template #default="{ describedBy, invalid }">
						<GpInput id="campaign-name" v-model="name" :invalid="invalid" :described-by="describedBy" />
					</template>
				</GpFormRow>
				<GpFormRow :label="t('libresign', 'Starts')" for-id="campaign-starts" :hint="t('libresign', 'Optional.')">
					<GpInput id="campaign-starts" v-model="startsAt" type="date" />
				</GpFormRow>
				<GpFormRow :label="t('libresign', 'Ends')" for-id="campaign-ends" :hint="t('libresign', 'Optional.')">
					<GpInput id="campaign-ends" v-model="endsAt" type="date" />
				</GpFormRow>
				<div class="campaign-management__actions">
					<GpButton :disabled="store.saving" @click="showCreate = false">{{ t('libresign', 'Cancel') }}</GpButton>
					<GpButton type="submit" variant="primary" :loading="store.saving">{{ t('libresign', 'Create draft') }}</GpButton>
				</div>
			</form>
		</GpCard>

		<GpAlert v-if="store.typesError" tone="danger">{{ store.typesError }}</GpAlert>

		<GpLoader v-if="store.loading && store.campaigns.length === 0" />
		<GpLoader v-else-if="store.loadError" state="error" :label="store.loadError" @retry="store.fetchCampaigns()" />
		<GpCard v-else flush>
			<GpTable
				:columns="columns"
				:rows="rows"
				clickable
				:caption="t('libresign', 'Campaigns')"
				:empty-text="t('libresign', 'No campaigns yet. Create a draft to begin.')"
				@row-click="row => store.openCampaign(Number(row.id))">
				<template #cell-purpose="{ row }">{{ row.purposeLabel }}</template>
				<template #cell-status="{ row }">
					<GpBadge :tone="row.statusTone as 'neutral' | 'success' | 'warning'">{{ row.statusLabel }}</GpBadge>
				</template>
			</GpTable>
		</GpCard>

		<GpLoader v-if="store.detailLoading && !store.selected" />
		<GpAlert v-if="store.detailError" tone="danger">{{ store.detailError }}</GpAlert>
		<CampaignDetail
			v-if="store.selected"
			:campaign="store.selected"
			:referral-config="store.referralConfig"
			:offers="store.offers"
			:saving="store.saving"
			@activate="run(() => store.activate(store.selected!.id), t('libresign', 'Campaign activated.'))"
			@retire="run(() => store.retire(store.selected!.id), t('libresign', 'Campaign retired.'))"
			@rename="newName => run(() => store.rename(store.selected!.id, newName), t('libresign', 'Campaign renamed.'))"
			@close="store.closeCampaign()"
			@save-config="input => run(() => store.saveReferralConfig(store.selected!.id, input), t('libresign', 'Referral programme saved.'))"
			@add-offer="offerId => run(() => store.associateOffer(store.selected!.id, offerId), t('libresign', 'Offer added.'))"
			@remove-offer="offerId => run(() => store.dissociateOffer(store.selected!.id, offerId), t('libresign', 'Offer removed.'))" />
	</div>
</template>

<script setup lang="ts">
import { mdiPlus } from '@mdi/js'
import { t } from '@nextcloud/l10n'
import NcIconSvgWrapper from '@nextcloud/vue/components/NcIconSvgWrapper'
import { computed, onMounted, reactive, ref, watch } from 'vue'

import GpLoader from '@/components/Common/GpLoader.vue'
import GpAlert from '@/components/ui/GpAlert.vue'
import GpBadge from '@/components/ui/GpBadge.vue'
import GpButton from '@/components/ui/GpButton.vue'
import GpCard from '@/components/ui/GpCard.vue'
import GpFormRow from '@/components/ui/GpFormRow.vue'
import GpInput from '@/components/ui/GpInput.vue'
import GpSelect, { type GpSelectOption } from '@/components/ui/GpSelect.vue'
import GpTable from '@/components/ui/GpTable.vue'
import { useCampaignAdminStore, type Outcome } from '@/store/campaignAdmin'

import CampaignDetail from './CampaignDetail.vue'
import { PURPOSE_LABELS, STATUS_TONES, UNAVAILABLE_REASONS } from './campaignTerms'

const store = useCampaignAdminStore()
const showCreate = ref(false)
const feedback = ref<{ tone: 'success' | 'danger', message: string } | null>(null)

const CUSTOM_TYPE = '__custom__'
const type = ref<string | null>(null)
const code = ref<string | number | null>('')
const name = ref<string | number | null>('')
const startsAt = ref<string | number | null>('')
const endsAt = ref<string | number | null>('')
const errors = reactive<{ type?: string, code?: string, name?: string }>({})

const columns = [
	{ key: 'code', label: t('libresign', 'Code') },
	{ key: 'name', label: t('libresign', 'Name') },
	{ key: 'purpose', label: t('libresign', 'Purpose') },
	{ key: 'status', label: t('libresign', 'Status') },
	{ key: 'window', label: t('libresign', 'Window') },
]
const statusLabels = {
	draft: t('libresign', 'Draft'),
	active: t('libresign', 'Active'),
	retired: t('libresign', 'Retired'),
} as const

const rows = computed(() => store.campaigns.map(campaign => ({
	id: campaign.id,
	code: campaign.code,
	name: campaign.name,
	purposeLabel: PURPOSE_LABELS[campaign.purpose] ?? PURPOSE_LABELS.CUSTOM,
	statusLabel: statusLabels[campaign.status],
	statusTone: STATUS_TONES[campaign.status],
	window: `${campaign.startsAt?.slice(0, 10) ?? '—'} → ${campaign.endsAt?.slice(0, 10) ?? '—'}`,
})))

const typeOptions = computed<GpSelectOption[]>(() => [
	...store.types.map(entry => ({
		value: entry.code,
		label: entry.available
			? entry.label
			: `${entry.label} — ${UNAVAILABLE_REASONS[entry.unavailableReason ?? ''] ?? t('libresign', 'Unavailable')}`,
		disabled: !entry.available,
	})),
	{ value: CUSTOM_TYPE, label: t('libresign', 'Custom campaign') },
])
const chosenType = computed(() => store.types.find(entry => entry.code === type.value) ?? null)
const typeHint = computed(() => {
	if (chosenType.value?.state === 'retired_only') {
		return t('libresign', 'A previous one was retired. This creates a new campaign with its own history.')
	}
	return chosenType.value ? PURPOSE_LABELS[chosenType.value.purpose] : undefined
})

onMounted(() => {
	void store.fetchCampaigns()
	void store.fetchTypes()
})

watch(type, (value) => {
	const entry = store.types.find(candidate => candidate.code === value)
	if (entry && String(name.value ?? '').trim() === '') {
		name.value = entry.defaultName
	}
})

function toggleCreate() {
	showCreate.value = !showCreate.value
	if (showCreate.value) {
		void store.fetchTypes()
	}
}

async function run(action: () => Promise<Outcome>, success: string) {
	const outcome = await action()
	feedback.value = outcome.ok
		? { tone: 'success', message: success }
		: { tone: 'danger', message: outcome.error }
}

async function onCreate() {
	const custom = type.value === CUSTOM_TYPE
	errors.type = type.value === null ? t('libresign', 'Choose a type.') : undefined
	errors.code = custom && String(code.value ?? '').trim() === '' ? t('libresign', 'Enter a code.') : undefined
	errors.name = String(name.value ?? '').trim() === '' ? t('libresign', 'Enter a name.') : undefined
	if (errors.type || errors.code || errors.name) {
		return
	}
	const outcome = await store.createDraft({
		// A canonical type's code comes from the catalogue, never from free text.
		code: custom ? String(code.value).trim() : type.value as string,
		name: String(name.value).trim(),
		startsAt: startsAt.value ? String(startsAt.value) : null,
		endsAt: endsAt.value ? String(endsAt.value) : null,
	})
	feedback.value = outcome.ok
		? { tone: 'success', message: t('libresign', 'Draft created. Set its referral programme, then activate it.') }
		: { tone: 'danger', message: outcome.error }
	if (outcome.ok) {
		showCreate.value = false
		type.value = null
		code.value = ''
		name.value = ''
		startsAt.value = ''
		endsAt.value = ''
	}
}
</script>

<style scoped lang="scss">
.campaign-management {
	display: grid;
	gap: 16px;
	max-width: 1100px;
	padding: 24px;

	&__header { display: flex; align-items: flex-start; justify-content: space-between; gap: 16px; }
	&__title { margin: 0; font: 600 22px/1.2 'Space Grotesk', 'Inter', system-ui, sans-serif; }
	&__subtitle { margin: 4px 0 0; color: var(--color-text-maxcontrast); font-size: 14px; }
	&__create { display: grid; gap: 16px; max-width: 480px; }
	&__actions { display: flex; gap: 8px; justify-content: flex-end; }
}
</style>
