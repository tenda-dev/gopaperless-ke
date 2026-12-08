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
	response?: { status?: number, data?: { ocs?: { data?: { error?: string, code?: string, invitation?: InvitationDto, link?: string, resent?: boolean, renewed?: boolean } } } }
}

/** Why an emailed invitation was not handed off; the dialog words each itself. */
export type EmailFailureCode =
	| 'INVALID_RECIPIENT'
	| 'RECIPIENT_UNAVAILABLE'
	| 'RENEWAL_REQUIRED'
	| 'SEND_COOLDOWN'
	| 'DAILY_ATTEMPT_LIMIT'
	| 'DAILY_HANDOFF_LIMIT'
	| 'SEND_FAILED'
	| 'RATE_LIMITED'
	| 'UNKNOWN'

export type EmailInviteOutcome =
	/** `resent`: an existing invitation went out again; `renewed`: its link was rotated first. */
	| { ok: true, resent: boolean, renewed: boolean }
	/** `invitationId` is the inviter's own invitation, present when it must be renewed. */
	| { ok: false, code: EmailFailureCode, hasLink: boolean, invitationId?: number }

const KNOWN_FAILURES: readonly EmailFailureCode[] = ['INVALID_RECIPIENT', 'RECIPIENT_UNAVAILABLE', 'RENEWAL_REQUIRED', 'SEND_COOLDOWN', 'DAILY_ATTEMPT_LIMIT', 'DAILY_HANDOFF_LIMIT', 'SEND_FAILED']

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

	/**
	 * Creates an invitation and emails it to one recipient. The server sends
	 * the email and reports whether the transport accepted it; on a failure
	 * after creation it returns the invitation and its link so the inviter can
	 * still share it, and that link is kept as the fresh link.
	 */
	async function sendInvitationEmail(campaignUuid: string, recipientEmail: string): Promise<EmailInviteOutcome> {
		return postEmailInvitation(BASE + '/invitations', { campaignUuid, recipientEmail })
	}

	/**
	 * Renews the inviter's own expired invitation (new link, same invitation)
	 * and sends it again. The reward conditions do not change: renewing never
	 * earns anything a second time.
	 */
	async function renewInvitation(invitationId: number): Promise<EmailInviteOutcome> {
		return postEmailInvitation(BASE + '/invitations/' + invitationId + '/renew', {})
	}

	async function postEmailInvitation(path: string, payload: Record<string, unknown>): Promise<EmailInviteOutcome> {
		if (busy.value) {
			return { ok: false, code: 'UNKNOWN', hasLink: false }
		}
		busy.value = true
		try {
			const { data } = await axios.post(generateOcsUrl(path), payload)
			const body = data?.ocs?.data
			const invitation = body?.invitation as InvitationDto | undefined
			if (invitation) {
				// A resend or renewal returns an invitation already listed: replace it.
				invitations.value = [invitation, ...invitations.value.filter(i => i.id !== invitation.id)]
			}
			// The link went out in the email; it is not offered again.
			freshLink.value = null
			return { ok: true, resent: body?.resent === true, renewed: body?.renewed === true }
		} catch (err) {
			const failure = err as OcsFailure
			const body = failure.response?.data?.ocs?.data
			const hasLink = typeof body?.link === 'string' && body.link !== ''
			const kept = body?.invitation
			if (hasLink && kept) {
				invitations.value = [kept, ...invitations.value.filter(i => i.id !== kept.id)]
				freshLink.value = body?.link ?? null
			}
			const code = KNOWN_FAILURES.find(c => c === body?.code)
				?? (failure.response?.status === 429 ? 'RATE_LIMITED' : 'UNKNOWN')
			const invitationId = code === 'RENEWAL_REQUIRED' ? body?.invitation?.id : undefined
			return { ok: false, code, hasLink, ...(typeof invitationId === 'number' ? { invitationId } : {}) }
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

	return { campaigns, invitations, loading, loadError, busy, freshLink, fetchCampaigns, fetchInvitations, createInvitation, sendInvitationEmail, renewInvitation, revokeInvitation }
})
