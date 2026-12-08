import { defineStore } from 'pinia'
import { ref } from 'vue'
import type { QuoteResponse } from '@/payment/quote'

export enum PaymentFlowType {
	ONE_TIME = 'ONE_TIME',
	CREDIT_PACK = 'CREDIT_PACK',
	SUBSCRIPTION = 'SUBSCRIPTION',
}

export const usePaymentContextStore = defineStore(
	'paymentContext',
	() => {

		const flowType = ref<PaymentFlowType>(
			PaymentFlowType.ONE_TIME,
		)

		/**
		 * Latest backend quote for the purchase in progress. Presentation state
		 * only: the backend re-resolves the price at /payment/start and the token
		 * is a comparison baseline, never the source of the charged amount.
		 */
		const quote = ref<QuoteResponse | null>(null)

		function setQuote(next: QuoteResponse | null): void {
			quote.value = next
		}

		function setFlowType(
			type: PaymentFlowType,
		): void {
			flowType.value = type
		}

		function reset(): void {
			flowType.value =
				PaymentFlowType.ONE_TIME
			quote.value = null
		}

		return {
			flowType,
			quote,
			setQuote,
			setFlowType,
			reset,
		}
	},
)
