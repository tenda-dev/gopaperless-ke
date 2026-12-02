/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
import { ref } from 'vue'

import {
	fetchRequesterIdentities as fetchRequesterIdentitiesFromApi,
	type RequesterEmailIdentity,
} from '../services/requesterIdentity'

const identities = ref<RequesterEmailIdentity[]>([])
const loading = ref(false)
const error = ref<Error | null>(null)

let inFlightRequest: Promise<RequesterEmailIdentity[]> | null = null
let hasLoaded = false

/**
 * Shares requester-identity data/loading state across consumers, while keeping
 * selection local to each composable instance.
 */
export function useRequesterIdentities() {
	const selectedIdentity = ref<string | null>(null)

	async function fetchIdentities(force = false): Promise<RequesterEmailIdentity[]> {
		if (!force && hasLoaded) {
			applyDefaultSelection()
			return identities.value
		}

		if (inFlightRequest) {
			try {
				const result = await inFlightRequest
				applyDefaultSelection()
				return result
			} catch {
				return identities.value
			}
		}

		loading.value = true
		error.value = null
		inFlightRequest = fetchRequesterIdentitiesFromApi()
			.then((result) => {
				identities.value = result
				hasLoaded = true
				return result
			})
			.catch((cause: unknown) => {
				error.value = cause instanceof Error ? cause : new Error(String(cause))
				throw error.value
			})
			.finally(() => {
				loading.value = false
				inFlightRequest = null
			})

		try {
			const result = await inFlightRequest
			applyDefaultSelection()
			return result
		} catch {
			// Identity loading is optional; consumers can continue their workflow.
			return identities.value
		}
	}

	function applyDefaultSelection(): void {
		if (selectedIdentity.value !== null) {
			return
		}
		selectedIdentity.value = identities.value.find(identity => identity.type === 'PRIMARY')?.email
			?? identities.value[0]?.email
			?? null
	}

	function selectIdentity(email: string | null): void {
		selectedIdentity.value = email || null
	}

	return {
		identities,
		selectedIdentity,
		loading,
		error,
		fetchIdentities,
		selectIdentity,
	}
}
