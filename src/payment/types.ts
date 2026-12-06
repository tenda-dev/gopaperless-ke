export type PaymentProvider = 'daraja' | 'dpo';
export type PaymentStatus =
  | 'PENDING'
  | 'SUCCESS'
  | 'FAILED'
  | 'INITIATION_FAILED'
  | 'CANCELLED'

export type PaymentTerminalStatus = 'SUCCESS' | 'FAILED' | 'CANCELLED'

export type PaymentReason =
	| 'pending'
	| 'paid'
	| 'failed'
	| 'initiation_failed'
	| 'cancelled'

export type PaymentPurpose =
	| 'sign_request'
	| 'credit_purchase'
	| 'certificate_purchase'

export type PaymentConfidence = 'high' | 'ambiguous' | 'unknown'

export type PaymentMobileFlow = 'mobile_direct' | 'callback'
export type PaymentFlow = 'redirect' | PaymentMobileFlow
export type PaymentMethod = 'mobile' | 'card'

export type ProviderExecutionState =
	'initiated'
	| 'requires_selection'
	| 'executing'
	| 'reconciling'
	| 'success'
	| 'failed'
	| 'expired'
	| 'cancelled'
	| 'invalid_request'

export interface CreatePaymentRequest {
  signRequestId: string;
  signUuid: string;
  phoneNumber: string;
  provider: PaymentProvider;
  redirectUrl: string;
  userEmail: string;
  userId: string;
  productCode: string;
}

export interface MnoOption {
	provider: string;
	country: string;
	countryCode?: string;
	prefix?: string;
	currency?: string;
	instructions?: string;
	logo?: string;
}

export interface SelectedMno {
	mno: string
	country: string
}

export interface AutoCharge {
	enabled: boolean
	provider: string | null
	providerMnoKey: string | null
	mno: string | null
	country: string | null
}

export interface PaymentResponse {
  updatedAt?: string;
  paymentId?: number;
  signRequestId: number;
  signUuid: string;
  reference: string;
  provider: PaymentProvider;
  status: PaymentStatus;
  flow: PaymentFlow;
  method: PaymentMethod;
  redirectUrl?: string;
  alreadyCharged?: boolean;
  autoCharge?: AutoCharge;
  instructions?: string;
  message?: string;
  confidence?: PaymentConfidence;
  mno?: string;
  country?: string;
  selected?: SelectedMno;
  /**
   * @Deprecated
   */
  region?: string;
  requiresProviderSelection?: boolean;
  options?: MnoOption[];
  failureReason?: string
  phoneNumber?: string
  phoneNumberRegion?: string
  phoneNumberCountry?: string
  displayAmount?: any
  displayAmountFormatted?: string
  displayCurrency?: string
  providerExecutionState?: ProviderExecutionState
  paymentPurpose?: PaymentPurpose
  quantity?: number
  unitAmount?: number
}


export interface InitiateResponse extends PaymentResponse {}

export interface ResumeResponse extends PaymentResponse {}

export interface HydratedPayment extends ResumeResponse {}

export interface ChargedPaymentResponse extends PaymentResponse {}

export interface ApiResumeResponse {
	success: boolean
	result: ResumeResponse | null
}

export interface VerifyPaymentResponse {
	status: PaymentStatus;
	reason?: string;
	/**
	 * Canonical sign request UUID returned by the backend.
	 * Used after redirect flows to route the user back to the correct document.
	 */
	signRequestUuid?: string;
	/**
	 * Original application URL to return the user to
	 * after payment verification.
	 */
	returnUrl?: string;
	/**
	 * Draft file UUID recovered from the verified payment's sponsorship-workflow
	 * context. Present only for card sponsorship credit-purchase payments that
	 * carried it. Used to navigate the user back to the document after verified
	 * success; it does not authorize access on its own.
	 */
	sponsorshipWorkflowFileUuid?: string | null;
}

export type SupportedRegion = 'KE' | 'TZ' | 'UG' | 'RW' | 'MW' | 'ZM' | 'ZW'


export interface ResolvedPaymentRoute {
	provider: string
	country: string
	logo?: string
	currency?: string
	instructions?: string
	flow: PaymentMobileFlow
	source:
		| 'daraja'
		| 'dpo-detected'
		| 'dpo-selected'
}

export interface MobilePaymentContext {
	displayAmount?: number
	displayAmountFormatted?: string
	displayCurrency?: string
	phoneNumber?: string
}

export interface StartPaymentPayload {
	userEmail: string
	userId: string
	/**
	 * Monetisation / entitlement strategy key.
	 */
	productCode: string

	purpose: PaymentPurpose


	signUuid?: string
	signRequestId?: number

	/**
	 * Draft file UUID for a sponsorship-workflow card credit purchase.
	 * Sent only for the card flow so the backend can persist a navigation
	 * pointer and the user can resume the request-signature workflow after
	 * the DPO redirect. Never treated as authorization. The backend ignores it
	 * for any other purpose/method.
	 */
	sponsorshipWorkflowFileUuid?: string | null

	/**
	 * Used for redirect/card payment flows.
	 * Backend may ignore this for mobile flows.
	 */
	redirectUrl?: string | null

	/**
	 * Used for redirect/card payment flows.
	 * Where user will return after payment is completed or cancelled.
	 * Backend may ignore this for mobile flows.
	 */
	returnUrl?: string | null

	/**
	 * Optional client-generated attempt lineage identifier.
	 * Useful for retries/restarts/idempotency later.
	 */
	paymentAttemptId?: string | null

	/**
	 * Optional provider hint.
	 *
	 * Backend remains authoritative and may override
	 * based on:
	 * - provider availability
	 * - routing capabilities
	 * - region support
	 * - failover strategy
	 */
	provider?: PaymentProvider | null

	/**
	 * Required for mobile payment flows.
	 */
	phoneNumber?: string | null

	/**
	 * Optional async callback/deep-link override.
	 */
	callbackUrl?: string | null

	/**
	 * Desired payment method.
	 */
	paymentMethod?: PaymentMethod

	quantity?: number

	/**
	 * Offer identity. Presence selects the Offer flow, which requires
	 * `quoteToken`; a productCode-only request is the legacy, token-free flow.
	 */
	offerId?: number | null
	offerCode?: string | null

	/** Opaque token from /payment/quote. Echoed back, never interpreted. */
	quoteToken?: string | null
}

export interface PaymentPresentation {
	modalTitle: string
    summary: {
		title: string
		subtitle: string
	}
}
export interface PaymentSessionContext {
	signUuid?: string
	signRequestId?: number
	sponsorshipWorkflowFileUuid?: string
	productCode: string
	quantity: number
	purpose: PaymentPurpose
	/** Offer purchases only; absent for the legacy product flow. */
	offerCode?: string
	/** Current quote token; read live so a re-quote is picked up. */
	quoteToken?: string
}
