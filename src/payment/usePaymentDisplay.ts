import { computed, type Ref } from 'vue'
import type { MobilePaymentContext, PaymentPurpose } from '@/payment/types'
import type { QuoteResponse } from '@/payment/quote'

interface PaymentDisplayOptions {
	/** Backend quote for the current intent. The only source of amounts. */
	quote: Ref<QuoteResponse | null>
	mobilePaymentContext: Ref<MobilePaymentContext | null>
	paymentPurpose: Ref<PaymentPurpose>
}

/**
 * Presentation only. Every amount shown here is a string formatted by the
 * backend (pricing engine / FX), so the frontend never multiplies, discounts
 * or converts anything.
 */
export function usePaymentDisplay(options: PaymentDisplayOptions) {
	const displayAmount = computed(() => {
		const pricing = options.quote.value?.pricing

		if (!pricing) {
			return null
		}

		// Post-initiation: the amount actually locked for this payment.
		const context = options.mobilePaymentContext.value
		// Pre-initiation: the routed preview from the quote, when a method/phone is known.
		const route = options.quote.value?.quote

		const fxPrimary = context?.displayAmountFormatted && context?.displayCurrency
			? { formatted: context.displayAmountFormatted, currency: context.displayCurrency }
			: route?.displayAmountFormatted && route?.displayCurrency
				? { formatted: route.displayAmountFormatted, currency: route.displayCurrency }
				: null

		if (fxPrimary) {
			return {
				primary: fxPrimary.formatted,
				currency: fxPrimary.currency,
				secondary: pricing.finalAmountFormatted,
				hasFx: fxPrimary.currency !== pricing.currency,
			}
		}

		return {
			primary: pricing.finalAmountFormatted,
			currency: pricing.currency,
			secondary: null,
			hasFx: false,
		}
	})

	const paymentDisplayLabel = computed(() =>
		displayAmount.value?.primary
		?? options.quote.value?.pricing.finalAmountFormatted
		?? null,
	)

	return {
		displayAmount,
		paymentDisplayLabel,
	}
}
