<!--
  - SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div class="campaign-detail">
		<GpCard :title="campaign.name">
			<template #header>
				<div class="campaign-detail__badges">
					<GpBadge :tone="STATUS_TONES[campaign.status]">{{ statusLabel }}</GpBadge>
					<GpBadge>{{ campaign.code }}</GpBadge>
				</div>
				<div class="campaign-detail__actions">
					<GpButton v-if="campaign.status === 'draft'" variant="primary" size="sm" :loading="saving" @click="emit('activate')">
						{{ t('libresign', 'Activate') }}
					</GpButton>
					<GpButton v-if="campaign.status !== 'retired'" variant="danger" size="sm" :disabled="saving" @click="confirmRetire = true">
						{{ t('libresign', 'Retire') }}
					</GpButton>
					<GpButton variant="ghost" size="sm" @click="emit('close')">{{ t('libresign', 'Close') }}</GpButton>
				</div>
			</template>
			<dl class="campaign-detail__facts">
				<div><dt>{{ t('libresign', 'Starts') }}</dt><dd>{{ campaign.startsAt ? campaign.startsAt.slice(0, 10) : '—' }}</dd></div>
				<div><dt>{{ t('libresign', 'Ends') }}</dt><dd>{{ campaign.endsAt ? campaign.endsAt.slice(0, 10) : '—' }}</dd></div>
				<div><dt>{{ t('libresign', 'Created by') }}</dt><dd>{{ campaign.createdBy }}</dd></div>
			</dl>
			<p v-if="campaign.status === 'draft'" class="campaign-detail__note">
				{{ t('libresign', 'Activation checks the referral programme. A retired campaign stops accepting new activity; rewards already earned are kept.') }}
			</p>
			<div v-if="confirmRetire" class="campaign-detail__confirm" role="alertdialog" :aria-label="t('libresign', 'Retire campaign')">
				<p>{{ t('libresign', 'Retiring is permanent. Pending referrals will no longer qualify.') }}</p>
				<GpButton size="sm" @click="confirmRetire = false">{{ t('libresign', 'Keep it') }}</GpButton>
				<GpButton size="sm" variant="danger" :loading="saving" @click="onRetire">{{ t('libresign', 'Retire campaign') }}</GpButton>
			</div>
		</GpCard>

		<GpCard :title="t('libresign', 'Referral programme')">
			<ReferralConfigForm
				:config="referralConfig"
				:read-only="campaign.status !== 'draft'"
				:saving="saving"
				@save="input => emit('save-config', input)" />
		</GpCard>

		<GpCard :title="t('libresign', 'Offers')">
			<p class="campaign-detail__note">{{ t('libresign', 'Offers promoted by this campaign. Associating an offer never changes the offer.') }}</p>
			<ul v-if="offers.length > 0" class="campaign-detail__offers">
				<li v-for="offer in offers" :key="offer.offerId">
					<span>{{ offer.offerCode }}</span>
					<GpButton v-if="campaign.status !== 'retired'" size="sm" variant="ghost" :disabled="saving" @click="emit('remove-offer', offer.offerId)">
						{{ t('libresign', 'Remove') }}
					</GpButton>
				</li>
			</ul>
			<p v-else class="campaign-detail__note">{{ t('libresign', 'No offers yet.') }}</p>
			<form v-if="campaign.status !== 'retired'" class="campaign-detail__add" novalidate @submit.prevent="addOffer">
				<GpFormRow :label="t('libresign', 'Offer id')" for-id="campaign-offer-id" :error="offerError">
					<template #default="{ describedBy, invalid }">
						<GpInput id="campaign-offer-id" v-model="offerId" type="number" :invalid="invalid" :described-by="describedBy" />
					</template>
				</GpFormRow>
				<GpButton type="submit" :loading="saving">{{ t('libresign', 'Add offer') }}</GpButton>
			</form>
		</GpCard>
	</div>
</template>

<script setup lang="ts">
import { t } from '@nextcloud/l10n'
import { computed, ref } from 'vue'

import GpBadge from '@/components/ui/GpBadge.vue'
import GpButton from '@/components/ui/GpButton.vue'
import GpCard from '@/components/ui/GpCard.vue'
import GpFormRow from '@/components/ui/GpFormRow.vue'
import GpInput from '@/components/ui/GpInput.vue'
import type { CampaignDto, CampaignOfferDto, ReferralConfigDto, ReferralConfigInput } from '@/store/campaignAdmin'

import ReferralConfigForm from './ReferralConfigForm.vue'
import { STATUS_TONES } from './campaignTerms'

const props = defineProps<{
	campaign: CampaignDto
	referralConfig: ReferralConfigDto | null
	offers: CampaignOfferDto[]
	saving: boolean
}>()

const emit = defineEmits<{
	(e: 'activate'): void
	(e: 'retire'): void
	(e: 'close'): void
	(e: 'save-config', input: ReferralConfigInput): void
	(e: 'add-offer', offerId: number): void
	(e: 'remove-offer', offerId: number): void
}>()

const statusLabels = {
	draft: t('libresign', 'Draft'),
	active: t('libresign', 'Active'),
	retired: t('libresign', 'Retired'),
} as const
const statusLabel = computed(() => statusLabels[props.campaign.status])

const confirmRetire = ref(false)
const offerId = ref<string | number | null>('')
const offerError = ref<string | undefined>()

function onRetire() {
	confirmRetire.value = false
	emit('retire')
}

function addOffer() {
	const id = Number(offerId.value)
	if (!Number.isInteger(id) || id < 1) {
		offerError.value = t('libresign', 'Enter the id of an offer.')
		return
	}
	offerError.value = undefined
	emit('add-offer', id)
	offerId.value = ''
}
</script>

<style scoped lang="scss">
.campaign-detail {
	display: grid;
	gap: 16px;

	&__badges, &__actions { display: flex; gap: 8px; align-items: center; }
	&__facts { display: flex; flex-wrap: wrap; gap: 24px; margin: 0; dt { color: var(--color-text-maxcontrast); font-size: 12px; } dd { margin: 2px 0 0; } }
	&__note { margin: 8px 0; color: var(--color-text-maxcontrast); font-size: 13px; }
	&__confirm { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; margin-top: 12px; }
	&__offers { list-style: none; margin: 0 0 12px; padding: 0; display: grid; gap: 6px; li { display: flex; justify-content: space-between; align-items: center; } }
	&__add { display: flex; gap: 12px; align-items: flex-end; max-width: 360px; }
}
</style>
