/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
import axios from '@nextcloud/axios'
import { generateOcsUrl } from '@nextcloud/router'
import { defineStore } from 'pinia'
import { ref } from 'vue'

export interface ReferralCampaignDto {
	uuid: string
	name: string
	rewardProductCode: string
	rewardUses: number
	qualifyingAction: string
}

export interface InvitationDto {
	id: number
	status: 'active' | 'expired' | 'revoked'
	tokenExpiresAt: string
	createdAt: string
}

const BASE = '/apps/libresign/api/v1/referral'

interface OcsFailure {
	response?: { data?: { ocs?: { data?: { error?: string } } } }
}

const message = (err: unknown, fallback: string): string =>
	(err as OcsFailure)?.response?.data?.ocs?.data?.error ?? fallback

export const useReferralStore = defineStore('referral', () => {
	const campaigns = ref<ReferralCampaignDto[]>([])
	const invitations = ref<InvitationDto[]>([])
	const loading = ref(false)
	const loadError = ref<string | null>(null)
	const busy = ref(false)
	/**
	 * The link of the invitation just created. The server keeps only a hash of
	 * its token, so this is the one time the link can be shown; it is dropped
	 * as soon as the invitations are listed again.
	 */
	const freshLink = ref<string | null>(null)

	async function fetchCampaigns(): Promise<void> {
		loading.value = true
		loadError.value = null
		try {
			const { data } = await axios.get(generateOcsUrl(BASE + '/campaigns'))
			campaigns.value = data?.ocs?.data?.campaigns ?? []
		} catch (err) {
			loadError.value = message(err, 'Referral programmes could not be loaded.')
		} finally {
			loading.value = false
		}
	}

	async function fetchInvitations(campaignUuid: string): Promise<void> {
		freshLink.value = null
		try {
			const { data } = await axios.get(generateOcsUrl(BASE + '/invitations'), { params: { campaignUuid } })
			invitations.value = data?.ocs?.data?.invitations ?? []
		} catch (err) {
			loadError.value = message(err, 'Your invitations could not be loaded.')
		}
	}

	async function createInvitation(campaignUuid: string): Promise<{ ok: true } | { ok: false, error: string }> {
		busy.value = true
		try {
			const { data } = await axios.post(generateOcsUrl(BASE + '/invitations'), { campaignUuid })
			invitations.value = [data?.ocs?.data?.invitation as InvitationDto, ...invitations.value]
			freshLink.value = data?.ocs?.data?.link ?? null
			return { ok: true }
		} catch (err) {
			return { ok: false, error: message(err, 'The invitation could not be created.') }
		} finally {
			busy.value = false
		}
	}

	async function revokeInvitation(id: number): Promise<{ ok: true } | { ok: false, error: string }> {
		busy.value = true
		try {
			const { data } = await axios.post(generateOcsUrl(BASE + '/invitations/{id}/revoke', { id }))
			const updated = data?.ocs?.data?.invitation as InvitationDto
			invitations.value = invitations.value.map(i => i.id === updated.id ? updated : i)
			return { ok: true }
		} catch (err) {
			return { ok: false, error: message(err, 'The invitation could not be revoked.') }
		} finally {
			busy.value = false
		}
	}

	return { campaigns, invitations, loading, loadError, busy, freshLink, fetchCampaigns, fetchInvitations, createInvitation, revokeInvitation }
})
