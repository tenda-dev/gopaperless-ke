<!--
  - SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div class="offer-detail">
		<GpCard :title="offer.code">
			<template #header>
				<div class="offer-detail__badges">
					<GpBadge :tone="statusTone">{{ statusLabel }}</GpBadge>
					<GpBadge>{{ offer.classification === 'CREDIT_PACK' ? t('libresign', 'Credit pack') : t('libresign', 'Promotional') }}</GpBadge>
				</div>
				<div class="offer-detail__actions">
					<GpButton v-if="offer.status !== 'retired'" variant="danger" size="sm" :disabled="saving" @click="confirmRetire = true">
						{{ t('libresign', 'Retire') }}
					</GpButton>
					<GpButton variant="ghost" size="sm" @click="emit('close')">{{ t('libresign', 'Close') }}</GpButton>
				</div>
			</template>
			<dl class="offer-detail__facts">
				<div><dt>{{ t('libresign', 'Product') }}</dt><dd>{{ offer.productCode }}</dd></div>
				<div><dt>{{ t('libresign', 'Live version') }}</dt><dd>{{ offer.currentVersion ? `v${offer.currentVersion.version}` : '—' }}</dd></div>
				<div v-if="offer.startsAt"><dt>{{ t('libresign', 'Starts') }}</dt><dd>{{ offer.startsAt.slice(0, 10) }}</dd></div>
				<div v-if="offer.endsAt"><dt>{{ t('libresign', 'Ends') }}</dt><dd>{{ offer.endsAt.slice(0, 10) }}</dd></div>
			</dl>
		</GpCard>

		<GpCard v-if="offer.status !== 'retired'" :title="offer.currentVersion ? t('libresign', 'Revise terms') : t('libresign', 'Set terms')">
			<p class="offer-detail__note">
				{{ t('libresign', 'Published versions never change. Publishing creates the next version; earlier quotes keep the price they were given.') }}
			</p>
			<OfferTermsForm :version="offer.currentVersion" :saving="saving" @publish="terms => emit('publish', terms)" />
		</GpCard>

		<GpCard :title="t('libresign', 'Version history')" flush>
			<GpTable
				:columns="historyColumns"
				:rows="historyRows"
				:caption="t('libresign', 'Published versions')"
				:empty-text="t('libresign', 'No version has been published yet.')">
				<template #cell-unitPrice="{ row }">{{ row.unitPrice }}</template>
			</GpTable>
		</GpCard>

		<ConfirmDialog
			v-model="confirmRetire"
			:title="t('libresign', 'Retire this offer?')"
			:message="t('libresign', 'It stops being purchasable. Its versions remain so past payments stay explainable.')"
			:confirm-text="t('libresign', 'Retire')"
			:cancel-text="t('libresign', 'Cancel')"
			:loading="saving"
			destructive
			@confirm="onRetire" />
	</div>
</template>

<script setup lang="ts">
import { t } from '@nextcloud/l10n'
import { computed, ref } from 'vue'

import ConfirmDialog from '@/components/Common/ConfirmDialog.vue'
import GpBadge from '@/components/ui/GpBadge.vue'
import GpButton from '@/components/ui/GpButton.vue'
import GpCard from '@/components/ui/GpCard.vue'
import GpTable from '@/components/ui/GpTable.vue'
import type { OfferDto, OfferVersionDto, PublishInput } from '@/store/offerAdmin'

import OfferTermsForm from './OfferTermsForm.vue'
import { describePricingRule, formatMinor } from './offerTerms'

const props = defineProps<{
	offer: OfferDto
	versions: OfferVersionDto[]
	saving: boolean
}>()

const emit = defineEmits<{
	(e: 'publish', terms: PublishInput): void
	(e: 'retire'): void
	(e: 'close'): void
}>()

const confirmRetire = ref(false)

const statusTone = computed(() => ({ draft: 'neutral', active: 'success', retired: 'warning' } as const)[props.offer.status])
const statusLabel = computed(() => ({
	draft: t('libresign', 'Draft'),
	active: t('libresign', 'Active'),
	retired: t('libresign', 'Retired'),
})[props.offer.status])

const historyColumns = [
	{ key: 'version', label: t('libresign', 'Version') },
	{ key: 'quantity', label: t('libresign', 'Quantity') },
	{ key: 'unitPrice', label: t('libresign', 'Unit price'), align: 'end' as const },
	{ key: 'rule', label: t('libresign', 'Pricing rule') },
	{ key: 'publishedAt', label: t('libresign', 'Published') },
]

const historyRows = computed(() => props.versions.map(v => ({
	id: v.id,
	version: `v${v.version}${v.id === props.offer.currentVersionId ? ' · ' + t('libresign', 'live') : ''}`,
	quantity: v.minQuantity === v.maxQuantity ? String(v.minQuantity) : `${v.minQuantity}–${v.maxQuantity} (×${v.quantityStep})`,
	unitPrice: formatMinor(v.unitAmount, v.currency),
	rule: describePricingRule(v.pricingRule),
	publishedAt: v.publishedAt.slice(0, 10),
})))

function onRetire() {
	confirmRetire.value = false
	emit('retire')
}
</script>

<style scoped lang="scss">
.offer-detail {
	display: grid;
	gap: 16px;

	&__badges, &__actions { display: flex; gap: 8px; align-items: center; }

	&__facts {
		display: flex;
		flex-wrap: wrap;
		gap: 24px;
		margin: 0;

		dt { font-size: 12px; color: var(--color-text-maxcontrast); }
		dd { margin: 2px 0 0; font-family: 'IBM Plex Mono', ui-monospace, monospace; font-size: 13px; }
	}

	&__note { margin: 0 0 16px; color: var(--color-text-maxcontrast); font-size: 13px; }
}
</style>
