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
	/** The address the person works as, chosen after a SecurySign identity check; null means the primary. */
	active: string | null
}


const BASE = '/apps/libresign/api/v1/requester-identities'

type Ocs<T> = { ocs: { data: T } }

/** The person's active identities and the one they work as. OCS wraps the payload in ocs.data. */
export async function fetchRequesterIdentities(): Promise<RequesterIdentitiesResponse> {
	const { data } = await axios.get<Ocs<RequesterIdentitiesResponse>>(generateOcsUrl(BASE))
	const identities = data?.ocs?.data?.identities
	return { identities: Array.isArray(identities) ? identities : [], active: data?.ocs?.data?.active ?? null }
}

/** Start switching to `email`: the identity check frame for this person, or null. */
export async function startProfileSwitch(email: string): Promise<{ frameUrl: string } | null> {
	try {
		const { data } = await axios.post<Ocs<{ frameUrl: string }>>(generateOcsUrl(`${BASE}/switch`), { email })
		return { frameUrl: data.ocs.data.frameUrl }
	} catch {
		return null
	}
}

/** Finish the switch once the frame reports a sign-in; the server checks it itself. The new active address, or null. */
export async function confirmProfileSwitch(): Promise<string | null> {
	try {
		const { data } = await axios.post<Ocs<{ active: string }>>(generateOcsUrl(`${BASE}/switch/confirm`))
		return data.ocs.data.active
	} catch {
		return null
	}
}
