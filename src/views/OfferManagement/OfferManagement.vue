<!--
  - SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div class="offer-management">
		<header class="offer-management__header">
			<div>
				<h2 class="offer-management__title">{{ t('libresign', 'Offers') }}</h2>
				<p class="offer-management__subtitle">{{ t('libresign', 'What customers can buy, and the versioned terms behind it.') }}</p>
			</div>
			<GpButton variant="primary" @click="showCreate = !showCreate">
				<template #icon><NcIconSvgWrapper :path="mdiPlus" :size="18" /></template>
				{{ t('libresign', 'New offer') }}
			</GpButton>
		</header>

		<GpAlert v-if="feedback" :tone="feedback.tone" dismissible :dismiss-label="t('libresign', 'Dismiss')" @dismiss="feedback = null">
			{{ feedback.message }}
		</GpAlert>

		<GpCard v-if="showCreate" :title="t('libresign', 'New offer draft')">
			<OfferCreateForm :saving="store.saving" @submit="onCreate" @cancel="showCreate = false" />
		</GpCard>

		<GpLoader v-if="store.loading && store.offers.length === 0" />
		<GpLoader v-else-if="store.loadError" state="error" :label="store.loadError" @retry="store.fetchOffers()" />
		<GpCard v-else flush>
			<GpTable
				:columns="columns"
				:rows="pageRows"
				clickable
				:caption="t('libresign', 'Offers')"
				:empty-text="t('libresign', 'No offers yet. Create a draft to begin.')"
				@row-click="row => store.openOffer(Number(row.id))">
				<template #cell-status="{ row }">
					<GpBadge :tone="row.statusTone as 'neutral' | 'success' | 'warning'">{{ row.statusLabel }}</GpBadge>
				</template>
			</GpTable>
			<div class="offer-management__pager">
				<GpPagination v-model:page="page" :page-size="PAGE_SIZE" :total="store.offers.length" :label="t('libresign', 'Offers pagination')" :previous-label="t('libresign', 'Previous')" :next-label="t('libresign', 'Next')" />
			</div>
		</GpCard>

		<GpLoader v-if="store.detailLoading && !store.selected" />
		<GpAlert v-if="store.detailError" tone="danger">{{ store.detailError }}</GpAlert>
		<OfferDetail
			v-if="store.selected"
			:offer="store.selected"
			:versions="store.versions"
			:saving="store.saving"
			@publish="onPublish"
			@retire="onRetire"
			@close="store.closeOffer()" />
	</div>
</template>

<script setup lang="ts">
import { mdiPlus } from '@mdi/js'
import { t } from '@nextcloud/l10n'
import NcIconSvgWrapper from '@nextcloud/vue/components/NcIconSvgWrapper'
import { computed, onMounted, ref } from 'vue'

import GpLoader from '@/components/Common/GpLoader.vue'
import GpAlert from '@/components/ui/GpAlert.vue'
import GpBadge from '@/components/ui/GpBadge.vue'
import GpButton from '@/components/ui/GpButton.vue'
import GpCard from '@/components/ui/GpCard.vue'
import GpPagination from '@/components/ui/GpPagination.vue'
import GpTable from '@/components/ui/GpTable.vue'
import { useOfferAdminStore, type CreateDraftInput, type MutationOutcome, type PublishInput } from '@/store/offerAdmin'

import OfferCreateForm from './OfferCreateForm.vue'
import OfferDetail from './OfferDetail.vue'
import { describePricingRule, formatMinor } from './offerTerms'

const PAGE_SIZE = 10

const store = useOfferAdminStore()
const showCreate = ref(false)
const page = ref(1)
const feedback = ref<{ tone: 'success' | 'danger' | 'warning', message: string } | null>(null)

const columns = [
	{ key: 'code', label: t('libresign', 'Code') },
	{ key: 'status', label: t('libresign', 'Status') },
	{ key: 'product', label: t('libresign', 'Product') },
	{ key: 'version', label: t('libresign', 'Live version') },
	{ key: 'terms', label: t('libresign', 'Terms') },
]

const statusLabels = {
	draft: t('libresign', 'Draft'),
	active: t('libresign', 'Active'),
	retired: t('libresign', 'Retired'),
} as const
const statusTones = { draft: 'neutral', active: 'success', retired: 'warning' } as const

const pageRows = computed(() => store.offers
	.slice((page.value - 1) * PAGE_SIZE, page.value * PAGE_SIZE)
	.map(offer => ({
		id: offer.id,
		code: offer.code,
		statusLabel: statusLabels[offer.status],
		statusTone: statusTones[offer.status],
		product: offer.productCode,
		version: offer.currentVersion ? `v${offer.currentVersion.version}` : '—',
		terms: offer.currentVersion
			? `${formatMinor(offer.currentVersion.unitAmount, offer.currentVersion.currency)} · ${describePricingRule(offer.currentVersion.pricingRule)}`
			: '—',
	})))

onMounted(() => {
	void store.fetchOffers()
})

function report(outcome: MutationOutcome, success: string) {
	if (outcome.ok) {
		feedback.value = { tone: 'success', message: success }
		return
	}
	feedback.value = {
		tone: outcome.code === 'STALE_OFFER_VERSION' ? 'warning' : 'danger',
		message: outcome.error,
	}
}

async function onCreate(input: CreateDraftInput) {
	const outcome = await store.createDraft(input)
	report(outcome, t('libresign', 'Draft created. Set its terms to put it on sale.'))
	if (outcome.ok) {
		showCreate.value = false
		page.value = 1
	}
}

async function onPublish(terms: PublishInput) {
	if (!store.selected) {
		return
	}
	report(await store.publish(store.selected.id, terms), t('libresign', 'New version published.'))
}

async function onRetire() {
	if (!store.selected) {
		return
	}
	report(await store.retire(store.selected.id), t('libresign', 'Offer retired.'))
}
</script>

<style scoped lang="scss">
.offer-management {
	display: grid;
	gap: 16px;
	max-width: 1100px;
	padding: 24px;

	&__header { display: flex; align-items: flex-start; justify-content: space-between; gap: 16px; }
	&__title { margin: 0; font: 600 22px/1.2 'Space Grotesk', 'Inter', system-ui, sans-serif; }
	&__subtitle { margin: 4px 0 0; color: var(--color-text-maxcontrast); font-size: 14px; }
	&__pager { padding: 0 16px; }
}
</style>
