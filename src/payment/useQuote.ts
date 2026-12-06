/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
import { computed, onBeforeUnmount, ref, watch, type Ref } from 'vue'

import {
	requestQuote,
	toQuoteError,
	type QuoteError,
	type QuoteIntent,
	type QuoteResponse,
} from './quote'

export type QuoteStatus = 'idle' | 'loading' | 'ready' | 'error'

interface UseQuoteOptions {
	/** Reactive intent. A null intent clears the quote and requests nothing. */
	intent: () => QuoteIntent | null
	/** Debounce for rapid intent changes (slider drags). */
	debounceMs?: number
	/** Injectable for tests. */
	fetchQuote?: typeof requestQuote
}

/**
 * Keeps one backend quote in sync with the purchase intent.
 *
 * - Re-quotes whenever the intent changes (quantity, method, phone).
 * - Debounces bursts and ignores any response that is no longer the latest
 *   (a slow earlier request can never overwrite a newer quote).
 * - The previous quote stays visible while a new one loads, so the UI can
 *   dim it instead of flashing empty; `isCurrent` says whether the shown
 *   quote still matches the requested quantity.
 */
export function useQuote(options: UseQuoteOptions) {
	const debounceMs = options.debounceMs ?? 250
	const fetchQuote = options.fetchQuote ?? requestQuote

	const quote: Ref<QuoteResponse | null> = ref(null)
	const status = ref<QuoteStatus>('idle')
	const error: Ref<QuoteError | Error | null> = ref(null)
	const nowSeconds = ref(Math.floor(Date.now() / 1000))

	let timer: ReturnType<typeof setTimeout> | null = null
	let clock: ReturnType<typeof setInterval> | null = null
	let seq = 0
	let controller: AbortController | null = null

	function cancelInFlight() {
		if (timer) {
			clearTimeout(timer)
			timer = null
		}
		controller?.abort()
		controller = null
	}

	async function run(intent: QuoteIntent) {
		const mine = ++seq
		controller?.abort()
		controller = new AbortController()
		status.value = 'loading'
		error.value = null
		try {
			const res = await fetchQuote(intent, { signal: controller.signal })
			if (mine !== seq) {
				return
			}
			quote.value = res
			status.value = 'ready'
		} catch (err) {
			if (mine !== seq) {
				return
			}
			error.value = toQuoteError(err) ?? (err instanceof Error ? err : new Error('Quote failed'))
			status.value = 'error'
		}
	}

	function schedule(immediate: boolean) {
		cancelInFlight()
		const intent = options.intent()
		if (!intent) {
			seq++
			quote.value = null
			status.value = 'idle'
			error.value = null
			return
		}
		status.value = 'loading'
		if (immediate || debounceMs <= 0) {
			void run(intent)
			return
		}
		timer = setTimeout(() => {
			timer = null
			void run(intent)
		}, debounceMs)
	}

	/** Force a fresh quote now (e.g. after QUOTE_CHANGED / QUOTE_EXPIRED). */
	function refresh() {
		schedule(true)
	}

	watch(() => options.intent(), () => schedule(false), { deep: true, immediate: true })

	const expiresAt = computed(() => quote.value?.quoteExpiresAt ?? null)

	// Tick only while a token exists, to expose expiry without polling the server.
	watch(expiresAt, (at) => {
		if (clock) {
			clearInterval(clock)
			clock = null
		}
		if (at !== null) {
			nowSeconds.value = Math.floor(Date.now() / 1000)
			clock = setInterval(() => {
				nowSeconds.value = Math.floor(Date.now() / 1000)
			}, 1000)
		}
	}, { immediate: true })

	const isExpired = computed(() => expiresAt.value !== null && nowSeconds.value >= expiresAt.value)

	/** The shown quote answers the quantity currently requested. */
	const isCurrent = computed(() => {
		const intent = options.intent()
		return status.value === 'ready'
			&& quote.value !== null
			&& (intent?.quantity === undefined || quote.value.pricing.quantity === intent.quantity)
	})

	onBeforeUnmount(() => {
		cancelInFlight()
		if (clock) {
			clearInterval(clock)
		}
	})

	return {
		quote,
		pricing: computed(() => quote.value?.pricing ?? null),
		route: computed(() => quote.value?.quote ?? null),
		offer: computed(() => quote.value?.offer ?? null),
		quoteToken: computed(() => quote.value?.quoteToken ?? null),
		expiresAt,
		status,
		error,
		isLoading: computed(() => status.value === 'loading'),
		isExpired,
		isCurrent,
		refresh,
	}
}
