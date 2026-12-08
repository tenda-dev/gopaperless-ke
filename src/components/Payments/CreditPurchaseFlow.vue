<template>
	<NcDialog
	:name="presentation.modalTitle || 'Complete Payment'"
	size="normal"
	:no-close="isPaymentActive"
	@closing="handleClose"
>

    <!-- Recovery loading -->
	<div
		v-if="isLoading"
		class="payment-modal-loading"
	>
		{{ loadingMessage }}
	</div>

	<!-- Recovery -->
	<PaymentRecoveryCard
		v-else-if="
			hasRecovery &&
			recoveryPayment &&
			!hasAcceptedRecovery
		"
		:payment="recoveryPayment"
		@resume="handleResume"
		@start-over="handleStartOver"
	/>

	<!-- Offer pricing is authoritative but the configured Offer is unusable: nothing is substituted. -->
	<div
		v-else-if="isMisconfigured && !hydratedPayment"
		class="payment-modal-error"
		role="alert"
		data-test="pricing-misconfigured"
	>
		{{ OFFER_CONFIGURATION_MESSAGE }}
	</div>

	<!-- Quantity selection -->
	<CreditQuantitySelector
		v-else-if="step === 'quantity'"
		:pricing="pricing"
		:min-quantity="minQuantity"
		:offer-code="offerCode"
		@selected="handleQuantitySelected"
	/>

	<!-- Payment execution -->
    <PaymentStep
	  v-else-if="step === 'payment'"
	  :payment-purpose="paymentPurpose || 'credit_purchase'"
      :sign-request-id="signRequestId"
      :sign-uuid="signUuid"
      :sponsorship-workflow-file-uuid="props.sponsorshipWorkflowFileUuid"
      :product-code="productCode"
	  :offer-code="offerCode"
	  :pricing="pricing"
	  :initial-payment="hydratedPayment"
	  :quantity="quantity"
	  :presentation="props.presentation"
      @payment-success="onSuccess"
      @state-change="onStateChange"
	  @payment-runtime-invalid="onPaymentRuntimeInvalid"
    />

</NcDialog>
</template>

<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import PaymentStep from '@/components/Payments/PaymentStep.vue'
import PaymentRecoveryCard from '@/components/Payments/PaymentRecoveryCard.vue'
import CreditQuantitySelector from './CreditQuantitySelector.vue'
import { OFFER_CONFIGURATION_MESSAGE } from '@/payment/quote'
import { useConfiguredCreditOffer } from '@/payment/useConfiguredCreditOffer'
import { usePaymentRecovery } from '@/payment/usePaymentRecovery'
import { type PaymentState } from '@/payment/usePayment'
import type { HydratedPayment, PaymentPresentation, PaymentPurpose } from '@/payment/types'
import { notifyInfo } from '@/services/toast'
import { useProductPricing } from '@/composables/useProductPricing';
import { emitAppEvent } from '@/events/appEvents'
import { DEFAULT_SIGN_PRODUCT_CODE } from '@/constants/product'
import { usePaymentContextStore } from '@/store/paymentContext'
import type { QuoteResponse } from '@/payment/quote'

type CreditPurchaseStep =
	| 'quantity'
	| 'payment'

const props = defineProps<{
	productCode: string

	paymentPurpose?: PaymentPurpose

	signUuid?: string
	signRequestId?: number
	sponsorshipWorkflowFileUuid?: string

	quantity?: number
	allowQuantitySelection: boolean
	minQuantity?: number

	presentation: PaymentPresentation
}>()

const paymentContext = usePaymentContextStore()

const step = ref<CreditPurchaseStep>(
	props.allowQuantitySelection
		? 'quantity'
		: 'payment',
)

const quantity = ref(
	props.quantity ?? 1,
)

const signUuid = computed(() =>
	props.signUuid,
)

const signRequestId = computed(() =>
	props.signRequestId,
)

const hasPreselectedQuantity = computed(
	() => !props.allowQuantitySelection
)

const emit = defineEmits([
	'close',
	'success'
])

const hydratedPayment = ref<HydratedPayment | null>(
	null
)

const {
	isChecking,
	hasRecovery,
	recoveryPayment,
	checkRecovery,
	resumeRecovery,
	discardRecovery,
} = usePaymentRecovery()

const pricing = useProductPricing(
	props.productCode
)

const hasAcceptedRecovery = ref(false)

// Credit purchases of the signing Product are sold by the Offer the administrator
// configured while Offer pricing is authoritative; customers are never asked to
// choose. When it is not authoritative nothing here applies and the existing
// Product path runs unchanged. The backend still validates every quote and payment.
const configuredPricing = computed(() =>
	(props.paymentPurpose ?? 'credit_purchase') === 'credit_purchase'
	&& props.productCode === DEFAULT_SIGN_PRODUCT_CODE
		? useConfiguredCreditOffer()
		: ({ mode: 'product' } as const),
)
const offerCode = computed(() =>
	configuredPricing.value.mode === 'offer' ? configuredPricing.value.offerCode : undefined,
)
const isMisconfigured = computed(() => configuredPricing.value.mode === 'misconfigured')

// track PaymentStep state to prevent closing during critical phases
const currentState = ref<PaymentState>('idle')

// Prevent dismissal while payment is in progress. Allowing NcDialog to close
// itself without updating the host's visibility state can leave the flow stuck
// closed, preventing it from being reopened if the payment attempt needs retrying.
const isPaymentActive = computed(() =>
  currentState.value === 'processing'
  || currentState.value === 'initiating'
  || currentState.value === 'requesting'
  || currentState.value === 'hydrating',
)


const isLoading = computed(() =>
	isChecking.value ||
	pricing.loadingProduct.value
)

const canRenderFlow = computed(() =>
	!isLoading.value &&
	pricing.isReady.value
)

const loadingMessage = computed(() => {

	if (isChecking.value) {
		return 'Checking payment session...'
	}

	if (pricing.loadingProduct.value) {
		return 'Loading pricing...'
	}

	return ''
})

const isQuantityLocked = computed(
	() => props.quantity !== undefined,
)

function handleQuantitySelected(
	payload: { quantity: number, quote?: QuoteResponse }
) {
	quantity.value = payload.quantity

	if (payload.quote) {
		paymentContext.setQuote(payload.quote)
	}

	step.value = 'payment'
}

onMounted(async () => {
	if (hasPreselectedQuantity.value) {
		handleQuantitySelected({
			quantity: quantity.value,
		})
	}
})

function handleClose() {
  // CRITICAL: block closing during payment execution
   if (
	currentState.value === 'processing' ||
	currentState.value === 'initiating' ||
	currentState.value === 'requesting' ||
	currentState.value === 'hydrating'
   ) {
	notifyInfo({
		message: `You are in the middle of an active payment session`
	})
	return
   }

  emit('close')
}

function handleResume() {
	const payment = resumeRecovery()

	if (!payment) {
		return
	}

	hydratedPayment.value = payment

	hasAcceptedRecovery.value = true

	step.value = 'payment'
}

function handleStartOver() {
	discardRecovery()

	hydratedPayment.value = null

	hasAcceptedRecovery.value = true

	step.value = hasPreselectedQuantity.value
		? 'payment'
		: 'quantity'
}


// called when payment completes successfully
function onSuccess() {
  discardRecovery()

  // Signals that payment completed so the coordinator can refresh entitlement
  // state. No entitlement data is refreshed directly here; the coordinator
  // performs the authoritative read.
  emitAppEvent('payment:verified', {
    context: 'purchase',
    productCode: DEFAULT_SIGN_PRODUCT_CODE,
  })

  emit('success')
}

// receive state updates from PaymentStep
function onStateChange(state: typeof currentState.value) {
  currentState.value = state
}

function onPaymentRuntimeInvalid() {
   emit('close')
}

</script>


<style lang="scss" scoped>
.payment-modal-error {
	padding: 24px 8px;
	text-align: center;
	font-size: 14px;
	color: var(--color-text-maxcontrast);
}

.payment-modal-loading {
	display: flex;
	align-items: center;
	justify-content: center;
	gap: 10px;

	min-height: 220px;

	font-size: 13px;
	font-weight: 500;
	letter-spacing: 0.01em;

	color: #64748b;

	&::before {
		content: '';

		width: 16px;
		height: 16px;

		border-radius: 50%;
		border: 2px solid rgba(100, 116, 139, 0.2);
		border-top-color: #64748b;

		animation: payment-modal-spin 0.7s linear infinite;
	}
}

@keyframes payment-modal-spin {
	to {
		transform: rotate(360deg);
	}
}
</style>
