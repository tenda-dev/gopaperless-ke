<!--
  - SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div class="offer-management">
		<header class="offer-management__header">
			<div>
				<h2 class="offer-management__title">{{ t('libresign', 'Offer management') }}</h2>
				<p class="offer-management__subtitle">{{ t('libresign', 'What customers can buy, and the versioned terms behind it.') }}</p>
			</div>
			<GpButton variant="primary" data-test="create-offer" @click="openCreate">
				<template #icon><NcIconSvgWrapper :path="mdiPlus" :size="18" /></template>
				{{ t('libresign', 'Create offer') }}
			</GpButton>
		</header>

		<GpAlert v-if="feedback" :tone="feedback.tone" dismissible :dismiss-label="t('libresign', 'Dismiss')" @dismiss="dismissFeedback">
			{{ feedback.message }}
			<template v-if="createdOffer" #actions>
				<GpButton size="sm" variant="primary" data-test="open-created" @click="openDetails(createdOffer.id)">
					{{ t('libresign', 'Open {code}', { code: createdOffer.code }) }}
				</GpButton>
			</template>
		</GpAlert>

		<GpLoader v-if="store.loading && store.offers.length === 0" />
		<GpLoader v-else-if="store.loadError" state="error" :label="store.loadError" @retry="store.fetchOffers()" />
		<GpCard v-else flush>
			<GpTable
				:columns="columns"
				:rows="pageRows"
				clickable
				:caption="t('libresign', 'Offers')"
				:empty-text="t('libresign', 'No offers yet. Create an offer to begin.')"
				@row-click="row => openDetails(Number(row.id))">
				<template #cell-status="{ row }">
					<GpBadge :tone="row.statusTone as 'neutral' | 'success' | 'warning'">{{ row.statusLabel }}</GpBadge>
				</template>
				<template #cell-actions="{ row }">
					<GpButton size="sm" variant="ghost" data-test="manage-offer" @click.stop="openDetails(Number(row.id))">
						{{ t('libresign', 'Manage') }}
					</GpButton>
				</template>
			</GpTable>
			<div class="offer-management__pager">
				<GpPagination v-model:page="page" :page-size="PAGE_SIZE" :total="store.offers.length" :label="t('libresign', 'Offers pagination')" :previous-label="t('libresign', 'Previous')" :next-label="t('libresign', 'Next')" />
			</div>
		</GpCard>

		<!--
			One dialog at a time. Moving between them swaps the view rather than
			stacking modals, so there is only ever a single backdrop. The selected
			offer stays in the store throughout, so nothing is lost on the way.
		-->
		<OfferCreateDialog
			:open="view === 'create'"
			:saving="store.saving"
			:error="dialogFeedback?.tone === 'danger' ? dialogFeedback.message : null"
			@submit="onCreate"
			@close="closeAll" />

		<OfferDetailsDialog
			:open="view === 'details'"
			:offer="store.selected"
			:versions="store.versions"
			:loading="store.detailLoading"
			:saving="store.saving"
			:error="store.detailError"
			:feedback="dialogFeedback"
			@new-version="showView('version')"
			@retire="showView('retire')"
			@close="closeAll" />

		<OfferVersionDialog
			v-if="store.selected"
			:open="view === 'version'"
			:offer="store.selected"
			:saving="store.saving"
			:feedback="dialogFeedback"
			@publish="onPublish"
			@close="showView('details')" />

		<ConfirmDialog
			:model-value="view === 'retire'"
			:title="t('libresign', 'Retire this offer?')"
			:message="t('libresign', 'It stops being purchasable immediately and cannot be reactivated. Retiring is not deletion: its versions remain so past payments stay explainable.')"
			:confirm-text="t('libresign', 'Retire')"
			:cancel-text="t('libresign', 'Cancel')"
			:loading="store.saving"
			destructive
			@update:model-value="value => { if (!value && !store.saving) showView('details') }"
			@confirm="onRetire" />
	</div>
</template>

<script setup lang="ts">
import { mdiPlus } from '@mdi/js'
import { t } from '@nextcloud/l10n'
import NcIconSvgWrapper from '@nextcloud/vue/components/NcIconSvgWrapper'
import { computed, onMounted, ref } from 'vue'

import ConfirmDialog from '@/components/Common/ConfirmDialog.vue'
import GpLoader from '@/components/Common/GpLoader.vue'
import GpAlert from '@/components/ui/GpAlert.vue'
import GpBadge from '@/components/ui/GpBadge.vue'
import GpButton from '@/components/ui/GpButton.vue'
import GpCard from '@/components/ui/GpCard.vue'
import GpPagination from '@/components/ui/GpPagination.vue'
import GpTable from '@/components/ui/GpTable.vue'
import { useOfferAdminStore, type CreateDraftInput, type MutationOutcome, type PublishInput } from '@/store/offerAdmin'

import OfferCreateDialog from './OfferCreateDialog.vue'
import OfferDetailsDialog from './OfferDetailsDialog.vue'
import OfferVersionDialog from './OfferVersionDialog.vue'
import { describePricingRule, describeValidity, formatMinor, productLabel } from './offerTerms'

const PAGE_SIZE = 10

type View = null | 'create' | 'details' | 'version' | 'retire'
type Feedback = { tone: 'success' | 'danger' | 'warning', message: string }

const store = useOfferAdminStore()
const view = ref<View>(null)
const page = ref(1)
/** Page-level message, shown on the catalogue. */
const feedback = ref<Feedback | null>(null)
/** Message about the dialog in front of the administrator; a modal hides the page alert. */
const dialogFeedback = ref<Feedback | null>(null)
const createdOffer = ref<{ id: number, code: string } | null>(null)

const columns = [
	{ key: 'code', label: t('libresign', 'Code') },
	{ key: 'status', label: t('libresign', 'Status') },
	{ key: 'product', label: t('libresign', 'Product') },
	{ key: 'version', label: t('libresign', 'Live version') },
	{ key: 'terms', label: t('libresign', 'Terms') },
	{ key: 'validity', label: t('libresign', 'Valid') },
	{ key: 'actions', label: '', align: 'end' as const },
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
		product: productLabel(offer.productCode),
		version: offer.currentVersion ? `v${offer.currentVersion.version}` : '—',
		terms: offer.currentVersion
			? `${formatMinor(offer.currentVersion.unitAmount, offer.currentVersion.currency)} · ${describePricingRule(offer.currentVersion.pricingRule)}`
			: '—',
		validity: describeValidity(offer.startsAt, offer.endsAt),
	})))

onMounted(() => {
	void store.fetchOffers()
})

function showView(next: View) {
	// Feedback belongs to the dialog it was raised in.
	dialogFeedback.value = null
	view.value = next
}

function dismissFeedback() {
	feedback.value = null
	createdOffer.value = null
}

function openCreate() {
	dismissFeedback()
	showView('create')
}

async function openDetails(id: number) {
	dismissFeedback()
	store.closeOffer()
	showView('details')
	await store.openOffer(id)
}

function closeAll() {
	showView(null)
	store.closeOffer()
}

function outcomeFeedback(outcome: MutationOutcome, success: string): Feedback {
	if (outcome.ok) {
		return { tone: 'success', message: success }
	}
	return {
		tone: outcome.code === 'STALE_OFFER_VERSION' ? 'warning' : 'danger',
		message: outcome.error,
	}
}

async function onCreate(input: CreateDraftInput) {
	const outcome = await store.createDraft(input)
	if (!outcome.ok) {
		dialogFeedback.value = outcomeFeedback(outcome, '')
		return
	}
	// createDraft prepends the new offer, so it is the first row of the refreshed catalogue.
	const created = store.offers[0]
	createdOffer.value = created ? { id: created.id, code: created.code } : null
	feedback.value = { tone: 'success', message: t('libresign', 'Draft created. Open it to publish its first version.') }
	page.value = 1
	showView(null)
}

async function onPublish(terms: PublishInput) {
	if (!store.selected) {
		return
	}
	const outcome = await store.publish(store.selected.id, terms)
	dialogFeedback.value = outcomeFeedback(outcome, t('libresign', 'New version published.'))
	// On success the store has already refreshed the offer and the catalogue; go back to the refreshed offer.
	// On failure stay on the form, where the error (or the stale-version rebase notice) is visible.
	if (outcome.ok) {
		view.value = 'details'
	}
}

async function onRetire() {
	if (!store.selected) {
		return
	}
	const outcome = await store.retire(store.selected.id)
	dialogFeedback.value = outcomeFeedback(outcome, t('libresign', 'Offer retired.'))
	view.value = 'details'
}
</script>

<style scoped lang="scss">
.offer-management {
	display: grid;
	gap: 16px;
	max-width: 1100px;
	padding: 24px;
	margin: 0 auto;

	&__header { display: flex; align-items: flex-start; justify-content: space-between; gap: 16px; }
	&__title { margin: 0; font: 600 22px/1.2 'Space Grotesk', 'Inter', system-ui, sans-serif; }
	&__subtitle { margin: 4px 0 0; color: var(--color-text-maxcontrast); font-size: 14px; }
	&__pager { padding: 0 16px; }
}
</style>
