<!--
  - SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<NcDialog v-if="modelValue" :name="t('libresign', 'Invite by email')" size="normal" :close-on-click-outside="!store.busy" @update:open="onOpenChange">
		<div v-if="step === 'sent'" class="invite" data-test="invite-sent">
			<GpAlert tone="success" data-test="invite-sent-message">
				{{ sentMessage }}
			</GpAlert>
			<p class="invite__reward">{{ rewardSentence(campaign) }}</p>
			<div class="invite__actions">
				<GpButton variant="ghost" @click="close">{{ t('libresign', 'Done') }}</GpButton>
				<GpButton variant="primary" @click="another">{{ t('libresign', 'Invite someone else') }}</GpButton>
			</div>
		</div>

		<form v-else class="invite" novalidate @submit.prevent="submit">
			<p class="invite__headline">{{ rewardHeadline(campaign) }}</p>
			<p class="invite__reward" data-test="invite-reward">{{ rewardSentence(campaign) }}</p>

			<GpFormRow :label="t('libresign', 'Friend’s email address')" for-id="invite-email" :error="error">
				<template #default="{ describedBy, invalid }">
					<GpInput
						id="invite-email"
						v-model="email"
						:invalid="invalid"
						:described-by="describedBy"
						:disabled="store.busy" />
				</template>
			</GpFormRow>

			<GpAlert v-if="failure" tone="danger" data-test="invite-failure">
				{{ failure.message }}
			</GpAlert>
			<div v-if="renewId !== null" class="invite__actions">
				<GpButton variant="secondary" data-test="invite-renew" :loading="store.busy" :disabled="store.busy" @click="renew">
					{{ t('libresign', 'Renew and send') }}
				</GpButton>
			</div>
			<div v-if="failure?.link" class="invite__fallback">
				<p>{{ t('libresign', 'The invitation was still created. You can share this link yourself; it is not shown again.') }}</p>
				<input class="invite__link" readonly :value="failure.link" :aria-label="t('libresign', 'Invitation link')" @focus="($event.target as HTMLInputElement).select()">
			</div>

			<div class="invite__actions">
				<GpButton variant="ghost" :disabled="store.busy" @click="close">{{ t('libresign', 'Cancel') }}</GpButton>
				<GpButton variant="primary" type="submit" :loading="store.busy" :disabled="store.busy">
					{{ store.busy ? t('libresign', 'Sending…') : t('libresign', 'Send invitation') }}
				</GpButton>
			</div>
		</form>
	</NcDialog>
</template>

<script setup lang="ts">
import { t } from '@nextcloud/l10n'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import { ref, watch } from 'vue'

import GpAlert from '@/components/ui/GpAlert.vue'
import GpButton from '@/components/ui/GpButton.vue'
import GpFormRow from '@/components/ui/GpFormRow.vue'
import GpInput from '@/components/ui/GpInput.vue'
import { useReferralStore, type EmailFailureCode, type EmailInviteOutcome, type ReferralCampaignDto } from '@/store/referral'

import { rewardHeadline, rewardSentence } from './referralRewardCopy'

const props = defineProps<{
	modelValue: boolean
	campaign: ReferralCampaignDto
}>()

const emit = defineEmits<{
	(e: 'update:modelValue', value: boolean): void
}>()

const store = useReferralStore()

const step = ref<'form' | 'sent'>('form')
const email = ref<string | number | null>('')
const error = ref<string | undefined>(undefined)
const failure = ref<{ message: string, link: string | null } | null>(null)
const sentMessage = ref('')
/** The inviter's own expired invitation, offered for renewal; null otherwise. */
const renewId = ref<number | null>(null)

/** Only a plausibility check; the server validates the address for real. */
const EMAIL_PATTERN = /^[^\s@]+@[^\s@]+\.[^\s@]+$/

const FAILURE_MESSAGES: Record<EmailFailureCode, () => string> = {
	INVALID_RECIPIENT: () => t('libresign', 'Enter a valid email address.'),
	// One wording for every cause: it must not reveal whether the address has an account or was invited by someone else.
	RECIPIENT_UNAVAILABLE: () => t('libresign', 'This address can’t be invited. Try a different email address.'),
	RENEWAL_REQUIRED: () => t('libresign', 'Your earlier invitation to this address has expired. Renew it to send it again.'),
	SEND_COOLDOWN: () => t('libresign', 'This invitation was sent moments ago. Wait a few minutes before sending it again.'),
	DAILY_ATTEMPT_LIMIT: () => t('libresign', 'You have reached today’s invitation limit. Try again tomorrow.'),
	DAILY_HANDOFF_LIMIT: () => t('libresign', 'You have reached today’s email limit. No email was sent. Try again tomorrow.'),
	SEND_FAILED: () => t('libresign', 'The email could not be sent.'),
	RATE_LIMITED: () => t('libresign', 'Too many requests. Wait a moment and try again.'),
	UNKNOWN: () => t('libresign', 'The invitation could not be sent. Try again.'),
}

watch(() => props.modelValue, (open) => {
	if (open) {
		reset()
	}
})

function reset() {
	step.value = 'form'
	email.value = ''
	error.value = undefined
	failure.value = null
	renewId.value = null
	sentMessage.value = ''
}

function another() {
	reset()
}

function close() {
	if (!store.busy) {
		emit('update:modelValue', false)
	}
}

function onOpenChange(open: boolean) {
	if (!open) {
		close()
	}
}

async function submit() {
	// One request at a time: a second Enter or click while one is in flight does nothing.
	if (store.busy) {
		return
	}
	const address = String(email.value ?? '').trim()
	failure.value = null
	if (address === '' || address.length > 254 || !EMAIL_PATTERN.test(address)) {
		error.value = t('libresign', 'Enter a valid email address.')
		return
	}
	error.value = undefined

	handle(await store.sendInvitationEmail(props.campaign.uuid, address))
}

async function renew() {
	if (store.busy || renewId.value === null) {
		return
	}
	failure.value = null
	handle(await store.renewInvitation(renewId.value))
}

function handle(outcome: EmailInviteOutcome) {
	if (outcome.ok) {
		renewId.value = null
		sentMessage.value = outcome.renewed
			? t('libresign', 'Invitation renewed and sent. We handed the email to the mail server.')
			: outcome.resent
				? t('libresign', 'Invitation sent again. We handed the email to the mail server.')
				: t('libresign', 'Invitation sent. We handed the email to the mail server.')
		step.value = 'sent'
		return
	}
	renewId.value = outcome.code === 'RENEWAL_REQUIRED' ? (outcome.invitationId ?? null) : null
	failure.value = {
		message: FAILURE_MESSAGES[outcome.code](),
		link: outcome.hasLink ? store.freshLink : null,
	}
}
</script>

<style scoped lang="scss">
.invite {
	display: grid;
	gap: 14px;
	padding: 4px 0 8px;

	&__headline { margin: 0; font: 600 18px/1.3 'Space Grotesk', 'Inter', system-ui, sans-serif; }
	&__reward { margin: 0; color: var(--color-text-maxcontrast); font-size: 14px; }
	&__actions { display: flex; justify-content: flex-end; gap: 8px; }
	&__fallback { display: grid; gap: 8px; font-size: 13px; color: var(--color-text-maxcontrast); }
	&__link {
		width: 100%;
		padding: 8px 10px;
		border: 1px solid var(--color-border-maxcontrast);
		border-radius: var(--border-radius-element, 8px);
		background: var(--color-main-background);
		color: var(--color-main-text);
		font: 13px/1.4 'IBM Plex Mono', ui-monospace, monospace;
	}
}
</style>
