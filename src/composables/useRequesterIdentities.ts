/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
import { computed, ref } from 'vue'

import {
	fetchRequesterIdentities as fetchRequesterIdentitiesFromApi,
	type RequesterEmailIdentity,
} from '../services/requesterIdentity'

const identities = ref<RequesterEmailIdentity[]>([])
const loading = ref(false)
const error = ref<Error | null>(null)

// The profile the person works as. The server keeps it and changes it only after
// SecurySign's identity check (POST requester-identities/switch).
const activeProfile = ref<string | null>(null)
const activeIdentity = computed(() => identities.value.find(identity => identity.email === activeProfile.value)
	?? identities.value.find(identity => identity.type === 'PRIMARY')
	?? identities.value[0]
	?? null)

export function setActiveProfile(email: string): void {
	activeProfile.value = email
}

// The switch dialog, opened from the sidebar card or the header's account menu.
// `switchTarget` set means: start the identity check for that address at once.
export const switcherOpen = ref(false)
export const switchTarget = ref<string | null>(null)
export function openSwitcher(target: string | null = null): void {
	switchTarget.value = target
	switcherOpen.value = true
}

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
				identities.value = result.identities
				activeProfile.value = result.active
				hasLoaded = true
				return result.identities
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
		selectedIdentity.value = activeIdentity.value?.email ?? null
	}

	function selectIdentity(email: string | null): void {
		selectedIdentity.value = email || null
	}

	return {
		identities,
		activeIdentity,
		selectedIdentity,
		loading,
		error,
		fetchIdentities,
		selectIdentity,
	}
}
