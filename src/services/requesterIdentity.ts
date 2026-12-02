/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
import axios from '@nextcloud/axios'
import { generateOcsUrl } from '@nextcloud/router'


export type RequesterEmailIdentity = {
	id: number
	email: string
	normalizedEmail: string
	type: 'PRIMARY' | 'ASSOCIATED'
	source: string
	lastVerifiedAt: string | null
}


export type RequesterIdentitiesResponse = {
	identities: RequesterEmailIdentity[]
}


const BASE = '/apps/libresign/api/v1/requester-identities'


/** Fetch the current active identities for the authenticated requester. */
export async function fetchRequesterIdentities(): Promise<RequesterEmailIdentity[]> {
	const { data } = await axios.get<RequesterIdentitiesResponse>(generateOcsUrl(BASE))
	return Array.isArray(data?.identities) ? data.identities : []
}


export const requesterIdentityService = {
	fetchRequesterIdentities,
}
