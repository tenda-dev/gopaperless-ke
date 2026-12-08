<!--
  - SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<NcSettingsSection
		:name="t('libresign', 'Commercial')"
		:description="t('libresign', 'Manage commercial features for this instance. Configure Products, Offers and Campaigns from the Management menu in the left sidebar.')">
		<div class="commercial-row">
			<NcCheckboxRadioSwitch
				type="switch"
				:model-value="campaignsEnabled"
				:disabled="saving"
				@update:modelValue="saveCampaigns">
				{{ t('libresign', 'Enable Campaigns') }}
			</NcCheckboxRadioSwitch>
			<p class="commercial-row__help">
				{{ t('libresign', 'Enables campaign and referral functionality across this instance. When disabled, Campaign pages and actions are unavailable, new referral conversions cannot qualify, and pending-conversion recovery is paused. Previously earned rewards continue to be processed.') }}
			</p>
			<p class="commercial-row__help">
				{{ t('libresign', 'This controls availability, not permissions. Once enabled, campaign management is available to Nextcloud administrators and members of the campaign_managers group.') }}
			</p>
		</div>

		<div class="commercial-row">
			<NcCheckboxRadioSwitch
				type="switch"
				data-test="pricing-authority-switch"
				:model-value="pricingEngineAuthoritative"
				:disabled="saving"
				@update:modelValue="requestPricingAuthority">
				{{ t('libresign', 'Use Offer pricing for purchases') }}
			</NcCheckboxRadioSwitch>
			<div class="commercial-row__title">
				<span>{{ t('libresign', 'Pricing authority') }}</span>
				<GpBadge :tone="pricingEngineAuthoritative ? 'success' : 'neutral'">
					{{ pricingEngineAuthoritative ? t('libresign', 'Offer pricing') : t('libresign', 'Product pricing') }}
				</GpBadge>
			</div>
			<p class="commercial-row__help">
				{{ pricingEngineAuthoritative
					? t('libresign', 'Customers are charged using the published terms of the selected Offer. The pricing engine determines the applicable price, including any configured volume discounts.')
					: t('libresign', 'Customers are charged using the configured Product price. Offers can still be created and published, but their published prices are not used for purchases.') }}
			</p>
			<p class="commercial-row__help">
				{{ t('libresign', 'Changing this switches the backend pricing authority for purchase quotes and payment initiation. Only an administrator can change it, and it asks for your password.') }}
			</p>
		</div>

		<div class="commercial-row" data-test="credit-offer-section">
			<div class="commercial-row__title">
				<span>{{ t('libresign', 'Credit purchase pricing') }}</span>
			</div>
			<p class="commercial-row__help">
				{{ t('libresign', 'Choose the pricing model used for customer credit purchases. Customers will see the selected pricing model without being asked to choose between Offers.') }}
			</p>
			<NcCheckboxRadioSwitch
				v-for="option in creditOfferOptions"
				:key="option.code"
				type="radio"
				name="credit-purchase-offer"
				:data-test="`credit-offer-${option.code}`"
				:model-value="creditOfferCode"
				:value="option.code"
				:disabled="saving"
				@update:modelValue="selectCreditOffer(option.code)">
				{{ option.label }}
			</NcCheckboxRadioSwitch>
			<p v-if="!creditOfferIsCanonical" class="commercial-row__help" role="alert" data-test="credit-offer-invalid">
				{{ t('libresign', 'The stored pricing model is not recognised. Select one to repair it; until then credit purchases are unavailable while Offer pricing is enabled.') }}
			</p>
			<p class="commercial-row__help">
				{{ t('libresign', 'This controls what customers see and are charged in the GoPaperless credit purchase screen, and only while Offer pricing is enabled above. It does not change the Product API: requests that name a Product keep Product pricing. It does not turn Offer pricing on or off. Only Offers that exist, are active and have published terms can be selected.') }}
			</p>
		</div>

		<ConfirmDialog
			v-model="confirmingPricing"
			:title="pendingPricing ? t('libresign', 'Use Offer pricing?') : t('libresign', 'Return to Product pricing?')"
			:message="pendingPricing
				? t('libresign', 'Quotes and payment initiation will price purchases from published Offer terms, including volume discounts, and an explicit Offer will be charged as quoted. Payment providers, payment snapshots and entitlement fulfilment are unchanged. Enable this only after Offer pricing has been verified.')
				: t('libresign', 'Quotes and payment initiation will go back to the configured Product price. An explicit Offer will be refused rather than charged. Quotes already issued for Offers stop being accepted for payment.')"
			:confirm-text="pendingPricing ? t('libresign', 'Enable') : t('libresign', 'Disable')"
			:cancel-text="t('libresign', 'Cancel')"
			:loading="saving"
			:destructive="!pendingPricing"
			@confirm="savePricingAuthority" />
	</NcSettingsSection>
</template>

<script setup lang="ts">
import axios from '@nextcloud/axios'
import { showError, showSuccess } from '@nextcloud/dialogs'
import { loadState } from '@nextcloud/initial-state'
import { t } from '@nextcloud/l10n'
import { confirmPassword } from '@nextcloud/password-confirmation'
import { generateOcsUrl } from '@nextcloud/router'
import { computed, ref } from 'vue'

import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import NcSettingsSection from '@nextcloud/vue/components/NcSettingsSection'

import ConfirmDialog from '@/components/Common/ConfirmDialog.vue'
import GpBadge from '@/components/ui/GpBadge.vue'
import { CANONICAL_SIGN_OFFER_CODES, DISCOUNTED_SIGN_OFFER_CODE, isCanonicalOfferCode, STANDARD_SIGN_OFFER_CODE } from '@/constants/offer'
import type { AdminInitialState } from '../../types'

import '@nextcloud/password-confirmation/style.css'

defineOptions({
	name: 'CommercialSettings',
})

const ENDPOINT = generateOcsUrl('apps/libresign/api/v1/admin/campaigns/config')
const PRICING_ENDPOINT = generateOcsUrl('apps/libresign/api/v1/admin/pricing/authority')
const CREDIT_OFFER_ENDPOINT = generateOcsUrl('apps/libresign/api/v1/admin/pricing/credit-offer')

// The raw administrator switch, not the effective access the main app receives.
const campaignsEnabled = ref(loadState<AdminInitialState['campaigns_admin_enabled']>('libresign', 'campaigns_admin_enabled', false))
// Changed only through the dedicated endpoint, after a confirmation and a password.
const pricingEngineAuthoritative = ref(loadState<AdminInitialState['pricing_engine_authoritative']>('libresign', 'pricing_engine_authoritative', false))
// Which canonical Offer customer credit purchases sell. Independent of the switch above.
const creditOfferCode = ref(loadState<AdminInitialState['credit_purchase_offer_code']>('libresign', 'credit_purchase_offer_code', STANDARD_SIGN_OFFER_CODE))
const creditOfferOptions = CANONICAL_SIGN_OFFER_CODES.map(code => ({
	code,
	label: code === STANDARD_SIGN_OFFER_CODE
		? t('libresign', 'Standard pricing')
		: code === DISCOUNTED_SIGN_OFFER_CODE
			? t('libresign', 'Volume-discounted pricing')
			: code,
}))
const creditOfferIsCanonical = computed(() => isCanonicalOfferCode(creditOfferCode.value))
const saving = ref(false)
const confirmingPricing = ref(false)
/** The value the administrator asked for; applied only if the server accepts it. */
const pendingPricing = ref(false)

function readError(err: unknown): string | undefined {
	return (err as { response?: { data?: { ocs?: { data?: { message?: string } } } } })?.response?.data?.ocs?.data?.message
}

/**
 * The switch only changes after the server accepted it, so what the page shows
 * is what is stored. A cancelled password prompt leaves it where it was.
 */
async function saveCampaigns(next: boolean) {
	if (saving.value) {
		return
	}
	saving.value = true
	try {
		await confirmPassword()
		await axios.post(ENDPOINT, { enabled: next })
		campaignsEnabled.value = next
		showSuccess(t('libresign', 'Campaigns setting saved'))
	} catch (err) {
		showError(readError(err) ?? t('libresign', 'Could not save the Campaigns setting'))
	} finally {
		saving.value = false
	}
}

function requestPricingAuthority(next: boolean) {
	if (saving.value || next === pricingEngineAuthoritative.value) {
		return
	}
	pendingPricing.value = next
	confirmingPricing.value = true
}

/**
 * The displayed state changes only after the server confirmed it. A cancelled
 * password prompt or a refusal leaves the switch exactly where it was.
 */
async function savePricingAuthority() {
	if (saving.value) {
		return
	}
	const next = pendingPricing.value
	saving.value = true
	try {
		await confirmPassword()
		await axios.post(PRICING_ENDPOINT, { authoritative: next })
		pricingEngineAuthoritative.value = next
		showSuccess(next
			? t('libresign', 'Offer pricing is now authoritative')
			: t('libresign', 'Product pricing is now authoritative'))
	} catch (err) {
		showError(readError(err) ?? t('libresign', 'Could not save the pricing authority'))
	} finally {
		saving.value = false
		confirmingPricing.value = false
	}
}

/**
 * The selection only changes after the server accepted it (it checks that the
 * Offer is canonical, active and published), so what the page shows is what
 * customers are sold. A cancelled password prompt or a refusal keeps the
 * previous choice. The pricing authority switch is never touched.
 */
async function selectCreditOffer(code: string) {
	if (saving.value || code === creditOfferCode.value) {
		return
	}
	saving.value = true
	try {
		await confirmPassword()
		await axios.post(CREDIT_OFFER_ENDPOINT, { offerCode: code })
		creditOfferCode.value = code
		showSuccess(t('libresign', 'Credit purchase pricing saved'))
	} catch (err) {
		showError(readError(err) ?? t('libresign', 'Could not save the credit purchase pricing'))
	} finally {
		saving.value = false
	}
}

defineExpose({
	creditOfferCode,
	creditOfferIsCanonical,
	selectCreditOffer,
	campaignsEnabled,
	pricingEngineAuthoritative,
	saving,
	confirmingPricing,
	pendingPricing,
	saveCampaigns,
	requestPricingAuthority,
	savePricingAuthority,
})
</script>

<style scoped lang="scss">
.commercial-row {
	margin: 4px 0 20px;
	max-width: 640px;

	&__title {
		display: flex;
		align-items: center;
		gap: 8px;
		font-weight: 600;
	}

	&__help {
		margin: 6px 0 0;
		font-size: 0.9em;
		color: var(--color-text-maxcontrast);
	}
}
</style>
