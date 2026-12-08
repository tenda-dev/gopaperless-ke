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
					<GpButton v-if="offer.status !== 'retired'" variant="primary" size="sm" :disabled="saving" data-test="new-version" @click="emit('new-version')">
						{{ offer.currentVersion ? t('libresign', 'New version') : t('libresign', 'Create first version') }}
					</GpButton>
					<GpButton v-if="offer.status !== 'retired'" variant="danger" size="sm" :disabled="saving" @click="emit('retire')">
						{{ t('libresign', 'Retire') }}
					</GpButton>
				</div>
			</template>
			<p class="offer-detail__lifecycle" data-test="lifecycle">{{ lifecycleNote }}</p>
			<dl class="offer-detail__facts">
				<div><dt>{{ t('libresign', 'Sells') }}</dt><dd>{{ productLabel(offer.productCode) }} <span class="offer-detail__code">({{ offer.productCode }})</span></dd></div>
				<div><dt>{{ t('libresign', 'Live version') }}</dt><dd>{{ offer.currentVersion ? `v${offer.currentVersion.version}` : t('libresign', 'None published') }}</dd></div>
				<div><dt>{{ t('libresign', 'Valid') }}</dt><dd data-test="validity">{{ describeValidity(offer.startsAt, offer.endsAt) }}</dd></div>
			</dl>
		</GpCard>
		<GpCard v-if="offer.currentVersion" :title="t('libresign', 'Published terms · v{n}', { n: offer.currentVersion.version })">
			<p class="offer-detail__note">{{ t('libresign', 'These terms are published and immutable. Customers are quoted from them.') }}</p>
			<dl class="offer-detail__facts">
				<div><dt>{{ t('libresign', 'Quantity') }}</dt><dd>{{ quantitySummary(offer.currentVersion) }}</dd></div>
				<div><dt>{{ t('libresign', 'Unit price') }}</dt><dd>{{ formatMinor(offer.currentVersion.unitAmount, offer.currentVersion.currency) }}</dd></div>
				<div><dt>{{ t('libresign', 'Pricing rule') }}</dt><dd data-test="published-rule">{{ describePricingRule(offer.currentVersion.pricingRule) }}</dd></div>
				<div><dt>{{ t('libresign', 'Published') }}</dt><dd>{{ offer.currentVersion.publishedAt.slice(0, 10) }}</dd></div>
			</dl>
			<GpTable
				v-if="liveTiers.length > 0"
				class="offer-detail__tiers"
				:columns="tierColumns"
				:rows="liveTiers"
				:caption="t('libresign', 'Published tiers')" />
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

	</div>
</template>

<script setup lang="ts">
import { t } from '@nextcloud/l10n'
import { computed } from 'vue'

import GpBadge from '@/components/ui/GpBadge.vue'
import GpButton from '@/components/ui/GpButton.vue'
import GpCard from '@/components/ui/GpCard.vue'
import GpTable from '@/components/ui/GpTable.vue'
import type { OfferDto, OfferVersionDto } from '@/store/offerAdmin'

import { describePricingRule, describeTiers, describeValidity, formatMinor, productLabel } from './offerTerms'

const props = defineProps<{
	offer: OfferDto
	versions: OfferVersionDto[]
	saving: boolean
}>()

const emit = defineEmits<{
	(e: 'new-version'): void
	(e: 'retire'): void
}>()

const statusTone = computed(() => ({ draft: 'neutral', active: 'success', retired: 'warning' } as const)[props.offer.status])
const statusLabel = computed(() => ({
	draft: t('libresign', 'Draft'),
	active: t('libresign', 'Active'),
	retired: t('libresign', 'Retired'),
})[props.offer.status])

const lifecycleNote = computed(() => {
	if (props.offer.status === 'draft') {
		return t('libresign', 'Draft: no version is published, so it is not on sale. Create its first version to put it on sale.')
	}
	if (props.offer.status === 'retired') {
		return t('libresign', 'Retired: no longer purchasable. Its published versions stay on record.')
	}
	return t('libresign', 'Active: the live version is on sale. Terms never change in place; revising publishes the next version.')
})

const quantitySummary = (v: OfferVersionDto) => v.minQuantity === v.maxQuantity
	? String(v.minQuantity)
	: `${v.minQuantity}–${v.maxQuantity} (×${v.quantityStep})`

const tierColumns = [
	{ key: 'range', label: t('libresign', 'Quantity') },
	{ key: 'rate', label: t('libresign', 'Discount') },
]
const liveTiers = computed(() => props.offer.currentVersion
	? describeTiers(props.offer.currentVersion.pricingRule, props.offer.currentVersion.currency).map((tier, i) => ({ id: i, ...tier }))
	: [])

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
	quantity: quantitySummary(v),
	unitPrice: formatMinor(v.unitAmount, v.currency),
	rule: describePricingRule(v.pricingRule),
	publishedAt: v.publishedAt.slice(0, 10),
})))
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
	&__lifecycle { margin: 0 0 16px; font-size: 14px; }
	&__code { color: var(--color-text-maxcontrast); }
	&__tiers { margin-top: 16px; }
}
</style>
