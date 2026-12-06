/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
import axios from '@nextcloud/axios'
import { generateOcsUrl } from '@nextcloud/router'
import { defineStore } from 'pinia'
import { ref } from 'vue'

export type CampaignStatus = 'draft' | 'active' | 'retired'

export interface CampaignDto {
	id: number
	uuid: string
	code: string
	name: string
	status: CampaignStatus
	startsAt: string | null
	endsAt: string | null
	createdBy: string
	createdAt: string
	updatedAt: string
}

export interface ReferralConfigDto {
	campaignId: number
	qualifyingAction: string
	beneficiary: string
	rewardProductCode: string
	rewardUses: number
	/** Seconds. */
	referralTokenTtl: number
	/** Seconds. */
	attributionWindow: number
	maxConversionsPerInvitation: number | null
	maxRewardsPerCampaign: number | null
	updatedAt: string
}

export type ReferralConfigInput = Omit<ReferralConfigDto, 'campaignId' | 'beneficiary' | 'updatedAt'>

export interface CampaignOfferDto {
	offerId: number
	offerCode: string
	sort: number
}

export type Outcome = { ok: true } | { ok: false, code: string | null, error: string }

const BASE = '/apps/libresign/api/v1/admin/campaigns'

interface OcsFailure {
	response?: { data?: { ocs?: { data?: { error?: string, code?: string } } } }
}

function failure(err: unknown, fallback: string): Outcome & { ok: false } {
	const data = (err as OcsFailure)?.response?.data?.ocs?.data
	return { ok: false, code: data?.code ?? null, error: data?.error ?? fallback }
}

export const useCampaignAdminStore = defineStore('campaignAdmin', () => {
	const campaigns = ref<CampaignDto[]>([])
	const loading = ref(false)
	const loadError = ref<string | null>(null)

	const selected = ref<CampaignDto | null>(null)
	const referralConfig = ref<ReferralConfigDto | null>(null)
	const offers = ref<CampaignOfferDto[]>([])
	const detailLoading = ref(false)
	const detailError = ref<string | null>(null)

	const saving = ref(false)

	async function fetchCampaigns(): Promise<void> {
		loading.value = true
		loadError.value = null
		try {
			const { data } = await axios.get(generateOcsUrl(BASE))
			campaigns.value = data?.ocs?.data?.campaigns ?? []
		} catch (err) {
			loadError.value = failure(err, 'Campaigns could not be loaded.').error
		} finally {
			loading.value = false
		}
	}

	async function openCampaign(id: number): Promise<void> {
		detailLoading.value = true
		detailError.value = null
		try {
			const { data } = await axios.get(generateOcsUrl(BASE + '/{id}', { id }))
			selected.value = data?.ocs?.data?.campaign ?? null
			referralConfig.value = data?.ocs?.data?.referralConfig ?? null
			offers.value = data?.ocs?.data?.offers ?? []
		} catch (err) {
			detailError.value = failure(err, 'The campaign could not be loaded.').error
		} finally {
			detailLoading.value = false
		}
	}

	function closeCampaign(): void {
		selected.value = null
		referralConfig.value = null
		offers.value = []
		detailError.value = null
	}

	/** Replaces the campaign in the list after a lifecycle or edit response. */
	function applyCampaign(campaign: CampaignDto): void {
		campaigns.value = campaigns.value.map(c => c.id === campaign.id ? campaign : c)
		if (selected.value?.id === campaign.id) {
			selected.value = campaign
		}
	}

	async function createDraft(input: { code: string, name: string, startsAt?: string | null, endsAt?: string | null }): Promise<Outcome> {
		saving.value = true
		try {
			const { data } = await axios.post(generateOcsUrl(BASE), input)
			campaigns.value = [data?.ocs?.data?.campaign as CampaignDto, ...campaigns.value]
			return { ok: true }
		} catch (err) {
			return failure(err, 'The campaign could not be created.')
		} finally {
			saving.value = false
		}
	}

	async function transition(id: number, action: 'activate' | 'retire', fallback: string): Promise<Outcome> {
		saving.value = true
		try {
			const { data } = await axios.post(generateOcsUrl(BASE + '/{id}/' + action, { id }))
			applyCampaign(data?.ocs?.data?.campaign as CampaignDto)
			return { ok: true }
		} catch (err) {
			return failure(err, fallback)
		} finally {
			saving.value = false
		}
	}

	const activate = (id: number) => transition(id, 'activate', 'The campaign could not be activated.')
	const retire = (id: number) => transition(id, 'retire', 'The campaign could not be retired.')

	async function saveReferralConfig(id: number, input: ReferralConfigInput): Promise<Outcome> {
		saving.value = true
		try {
			const { data } = await axios.put(generateOcsUrl(BASE + '/{id}/referral-config', { id }), input)
			referralConfig.value = data?.ocs?.data?.referralConfig ?? null
			return { ok: true }
		} catch (err) {
			return failure(err, 'The referral programme could not be saved.')
		} finally {
			saving.value = false
		}
	}

	async function associateOffer(id: number, offerId: number): Promise<Outcome> {
		saving.value = true
		try {
			await axios.post(generateOcsUrl(BASE + '/{id}/offers', { id }), { offerId })
			await openCampaign(id)
			return { ok: true }
		} catch (err) {
			return failure(err, 'The offer could not be added.')
		} finally {
			saving.value = false
		}
	}

	async function dissociateOffer(id: number, offerId: number): Promise<Outcome> {
		saving.value = true
		try {
			await axios.delete(generateOcsUrl(BASE + '/{id}/offers/{offerId}', { id, offerId }))
			offers.value = offers.value.filter(o => o.offerId !== offerId)
			return { ok: true }
		} catch (err) {
			return failure(err, 'The offer could not be removed.')
		} finally {
			saving.value = false
		}
	}

	return {
		campaigns, loading, loadError,
		selected, referralConfig, offers, detailLoading, detailError, saving,
		fetchCampaigns, openCampaign, closeCampaign, createDraft, activate, retire,
		saveReferralConfig, associateOffer, dissociateOffer,
	}
})
