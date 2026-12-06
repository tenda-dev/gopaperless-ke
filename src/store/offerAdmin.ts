/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
import axios from '@nextcloud/axios'
import { generateOcsUrl } from '@nextcloud/router'
import { defineStore } from 'pinia'
import { ref } from 'vue'

export type OfferStatus = 'draft' | 'active' | 'retired'
export type OfferClassification = 'CREDIT_PACK' | 'PROMOTIONAL'
export type QuantityModel = 'FIXED' | 'FLEXIBLE'

export interface OfferVersionDto {
	id: number
	offerId: number
	version: number
	quantityModel: QuantityModel
	minQuantity: number
	maxQuantity: number
	quantityStep: number
	unitAmount: number
	currency: string
	pricingRule: Record<string, unknown>
	productUsesPerUnit: number
	baseAmount: number | null
	discountAmount: number | null
	publishedAt: string
}

export interface OfferDto {
	id: number
	code: string
	classification: OfferClassification
	productCode: string
	status: OfferStatus
	currentVersionId: number | null
	startsAt: string | null
	endsAt: string | null
	createdAt: string
	updatedAt: string
	currentVersion: OfferVersionDto | null
}

export interface CreateDraftInput {
	code: string
	classification: OfferClassification
	productCode: string
	startsAt?: string | null
	endsAt?: string | null
}

export interface PublishInput {
	quantityModel: QuantityModel
	minQuantity: number
	maxQuantity: number
	quantityStep: number
	unitAmount: number
	currency: string
	pricingRule: string
}

export type MutationOutcome =
	| { ok: true }
	| { ok: false, code: string | null, error: string, currentVersionId: number | null }

const BASE = '/apps/libresign/api/v1/admin/offers'

interface OcsFailure {
	response?: { data?: { ocs?: { data?: { error?: string, code?: string, currentVersionId?: number } } } }
}

function failure(err: unknown, fallback: string): MutationOutcome & { ok: false } {
	const data = (err as OcsFailure)?.response?.data?.ocs?.data
	return {
		ok: false,
		code: data?.code ?? null,
		error: data?.error ?? fallback,
		currentVersionId: data?.currentVersionId ?? null,
	}
}

export const useOfferAdminStore = defineStore('offerAdmin', () => {
	const offers = ref<OfferDto[]>([])
	const loading = ref(false)
	const loadError = ref<string | null>(null)

	const selected = ref<OfferDto | null>(null)
	const versions = ref<OfferVersionDto[]>([])
	const detailLoading = ref(false)
	const detailError = ref<string | null>(null)

	const saving = ref(false)

	async function fetchOffers(): Promise<void> {
		loading.value = true
		loadError.value = null
		try {
			const { data } = await axios.get(generateOcsUrl(BASE))
			offers.value = data?.ocs?.data?.offers ?? []
		} catch (err) {
			loadError.value = failure(err, 'Offers could not be loaded.').error
		} finally {
			loading.value = false
		}
	}

	async function openOffer(id: number): Promise<void> {
		detailLoading.value = true
		detailError.value = null
		try {
			const { data } = await axios.get(generateOcsUrl(BASE + '/{id}', { id }))
			selected.value = data?.ocs?.data?.offer ?? null
			versions.value = data?.ocs?.data?.versions ?? []
		} catch (err) {
			detailError.value = failure(err, 'The offer could not be loaded.').error
		} finally {
			detailLoading.value = false
		}
	}

	function closeOffer(): void {
		selected.value = null
		versions.value = []
		detailError.value = null
	}

	async function createDraft(input: CreateDraftInput): Promise<MutationOutcome> {
		saving.value = true
		try {
			const { data } = await axios.post(generateOcsUrl(BASE), input)
			const offer = data?.ocs?.data?.offer as OfferDto
			offers.value = [offer, ...offers.value]
			return { ok: true }
		} catch (err) {
			return failure(err, 'The offer could not be created.')
		} finally {
			saving.value = false
		}
	}

	/**
	 * Always sends the version the admin was looking at, so a publication made
	 * in the meantime comes back as a conflict. On a conflict the offer is
	 * reloaded, so the form is rebased on what is actually current.
	 */
	async function publish(offerId: number, terms: PublishInput): Promise<MutationOutcome> {
		saving.value = true
		const expectedCurrentVersionId = selected.value?.id === offerId ? selected.value.currentVersionId : null
		try {
			await axios.post(generateOcsUrl(BASE + '/{id}/publish', { id: offerId }), {
				expectedCurrentVersionId,
				...terms,
			})
			await Promise.all([openOffer(offerId), fetchOffers()])
			return { ok: true }
		} catch (err) {
			const outcome = failure(err, 'The offer could not be published.')
			if (outcome.code === 'STALE_OFFER_VERSION') {
				await openOffer(offerId)
			}
			return outcome
		} finally {
			saving.value = false
		}
	}

	async function retire(offerId: number): Promise<MutationOutcome> {
		saving.value = true
		try {
			await axios.post(generateOcsUrl(BASE + '/{id}/retire', { id: offerId }))
			await Promise.all([openOffer(offerId), fetchOffers()])
			return { ok: true }
		} catch (err) {
			return failure(err, 'The offer could not be retired.')
		} finally {
			saving.value = false
		}
	}

	return {
		offers,
		loading,
		loadError,
		selected,
		versions,
		detailLoading,
		detailError,
		saving,
		fetchOffers,
		openOffer,
		closeOffer,
		createDraft,
		publish,
		retire,
	}
})
