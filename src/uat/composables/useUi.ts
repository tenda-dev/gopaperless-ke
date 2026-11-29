/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { WritableComputedRef } from 'vue'

import type { RouteLocationRaw } from 'vue-router'

import { computed, onBeforeUnmount, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'

import { t } from '@nextcloud/l10n'

import { showError, showSuccess } from '../../services/toast'

/** A filter held in the URL query, so Back returns to the same view. Defaults stay out of the URL. */
export function useQuery(key: string, fallback: string): WritableComputedRef<string> {
	const route = useRoute()
	const router = useRouter()
	return computed({
		get: () => typeof route.query[key] === 'string' ? route.query[key] as string : fallback,
		set: (value) => {
			// Read the live query, so two writes in one tick do not overwrite each other.
			const query = { ...router.currentRoute.value.query }
			if (value === fallback) {
				delete query[key]
			} else {
				query[key] = value
			}
			router.replace({ query })
		},
	})
}

export function useMedia(media: string) {
	const list = window.matchMedia(media)
	const matches = ref(list.matches)
	const update = () => { matches.value = list.matches }
	list.addEventListener('change', update)
	onBeforeUnmount(() => list.removeEventListener('change', update))
	return matches
}

export function prefersReducedMotion(): boolean {
	return window.matchMedia('(prefers-reduced-motion: reduce)').matches
}

/**
 * Copy a canonical in-app link to the clipboard. Builds an absolute URL from the
 * router (so it carries the Hub base path) and uses the existing toast infra.
 * Public links within the Hub's own access context — no auth or persistence.
 */
export function useShare() {
	const router = useRouter()
	return {
		linkFor(to: RouteLocationRaw): string {
			return new URL(router.resolve(to).href, window.location.origin).href
		},
		async copyLink(to: RouteLocationRaw): Promise<void> {
			const href = new URL(router.resolve(to).href, window.location.origin).href
			try {
				await navigator.clipboard.writeText(href)
				showSuccess(t('libresign', 'Link copied to the clipboard'))
			} catch {
				showError(t('libresign', 'Could not copy the link'))
			}
		},
	}
}
