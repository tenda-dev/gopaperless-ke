<!--
  - SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<NcSettingsSection
		:name="t('libresign', 'Referral abuse controls')"
		:description="t('libresign', 'Global daily limits that protect the referral programme from abuse. They apply to every inviter and every Campaign, are enforced on the server, and count in UTC days. Only Nextcloud administrators can change them.')">
		<GpAlert v-if="loadFailed" tone="danger" data-test="load-failed">
			{{ t('libresign', 'The current limits could not be loaded. Nothing below reflects what is stored, so saving is disabled. Reload the page to try again.') }}
		</GpAlert>

		<div
			v-for="setting in settings"
			:key="setting.key"
			class="abuse-row"
			:data-test="`row-${setting.key}`">
			<GpFormRow
				:label="setting.label"
				:for-id="`abuse-${setting.key}`"
				:hint="setting.hint"
				:error="errors[setting.key]">
				<template #default="{ describedBy, invalid }">
					<div class="abuse-row__control">
						<NcCheckboxRadioSwitch
							type="switch"
							:data-test="`limit-${setting.key}`"
							:model-value="draft[setting.key].limited"
							:disabled="disabled"
							@update:modelValue="toggleLimited(setting.key, $event)">
							{{ draft[setting.key].limited ? t('libresign', 'Limited') : t('libresign', 'No limit') }}
						</NcCheckboxRadioSwitch>
						<GpInput
							v-if="draft[setting.key].limited"
							:id="`abuse-${setting.key}`"
							type="number"
							:model-value="draft[setting.key].value"
							:invalid="invalid"
							:described-by="describedBy"
							:disabled="disabled"
							@update:modelValue="setValue(setting.key, $event)" />
					</div>
				</template>
			</GpFormRow>
			<p class="abuse-row__help">{{ setting.counts }}</p>
			<p class="abuse-row__help">{{ setting.consequence }}</p>
		</div>

		<p class="abuse-note">
			{{ t('libresign', '"No limit" means the control is not enforced; this is how every control starts. Entering 0 is a real limit that admits nothing. A Campaign\'s own reward cap, where it has one, takes precedence over the reward budget here.') }}
		</p>

		<GpUnsavedBar
			:changes="changes"
			:saving="saving"
			:save-disabled="hasErrors || loadFailed"
			:title="t('libresign', 'Unsaved changes')"
			:save-label="t('libresign', 'Save')"
			:discard-label="t('libresign', 'Discard')"
			@save="save"
			@discard="discard" />
	</NcSettingsSection>
</template>

<script setup lang="ts">
import axios from '@nextcloud/axios'
import { showError, showSuccess } from '@nextcloud/dialogs'
import { t } from '@nextcloud/l10n'
import { confirmPassword } from '@nextcloud/password-confirmation'
import { generateOcsUrl } from '@nextcloud/router'
import { computed, onMounted, reactive, ref } from 'vue'

import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import NcSettingsSection from '@nextcloud/vue/components/NcSettingsSection'

import GpAlert from '@/components/ui/GpAlert.vue'
import GpFormRow from '@/components/ui/GpFormRow.vue'
import GpInput from '@/components/ui/GpInput.vue'
import GpUnsavedBar from '@/components/ui/GpUnsavedBar.vue'

import '@nextcloud/password-confirmation/style.css'

defineOptions({
	name: 'ReferralAbuseControls',
})

type SettingKey = 'dailyInvitationAttempts' | 'dailyHandoffs' | 'dailyRewardableInvitations' | 'campaignRewardBudget'
type Policy = Record<SettingKey, number | null>
interface Draft { limited: boolean, value: number | null }

const ENDPOINT = generateOcsUrl('apps/libresign/api/v1/admin/referral-policy')
const MAX = 1000000

const settings: { key: SettingKey, label: string, hint: string, counts: string, consequence: string }[] = [
	{
		key: 'dailyInvitationAttempts',
		label: t('libresign', 'Daily invitation attempts per inviter'),
		hint: t('libresign', 'How many invitations one person may start in a day.'),
		counts: t('libresign', 'Counts every attempt to create or send an invitation, including ones whose email then fails. Checked before anything is created or sent.'),
		consequence: t('libresign', 'Once reached, further attempts that day are refused and nothing is created. No limit: attempts are unrestricted. 0: nobody can invite.'),
	},
	{
		key: 'dailyHandoffs',
		label: t('libresign', 'Daily email hand-offs per inviter'),
		hint: t('libresign', 'How many invitation emails one person may send in a day.'),
		counts: t('libresign', 'Counts emails accepted by the mail server. A slot is held while an email is being sent and returned if the send fails.'),
		consequence: t('libresign', 'Once reached, no more emails go out that day; the invitation link can still be shared by the inviter. No limit: emails are unrestricted. 0: no invitation emails are sent.'),
	},
	{
		key: 'dailyRewardableInvitations',
		label: t('libresign', 'Daily rewardable invitations per inviter'),
		hint: t('libresign', 'How many invitations per day can earn the inviter a reward.'),
		counts: t('libresign', 'Counts successful email hand-offs that qualify for the reward, by the day the hand-off happened. Independent of the two limits above.'),
		consequence: t('libresign', 'Once reached, the email still goes out but no reward is created for it. No limit: every qualifying hand-off earns a reward. 0: no hand-off earns a reward.'),
	},
	{
		key: 'campaignRewardBudget',
		label: t('libresign', 'Campaign reward budget'),
		hint: t('libresign', 'The most rewards one Campaign may issue in total.'),
		counts: t('libresign', 'Counts rewards issued by the Campaign, in the same unit as a Campaign\'s own maximum-rewards cap. It applies only to Campaigns without their own cap.'),
		consequence: t('libresign', 'Once reached, qualifying activity issues no further rewards for that Campaign. No limit: Campaigns without their own cap are unrestricted. 0: such Campaigns issue no rewards.'),
	},
]

const KEYS = settings.map(setting => setting.key)

function toDraft(policy: Policy): Record<SettingKey, Draft> {
	const result = {} as Record<SettingKey, Draft>
	for (const key of KEYS) {
		result[key] = { limited: policy[key] !== null, value: policy[key] }
	}
	return result
}

const saved = ref<Policy>({ dailyInvitationAttempts: null, dailyHandoffs: null, dailyRewardableInvitations: null, campaignRewardBudget: null })
const draft = reactive<Record<SettingKey, Draft>>(toDraft(saved.value))
const loadFailed = ref(false)
const loading = ref(true)
const saving = ref(false)
const disabled = computed(() => saving.value || loading.value || loadFailed.value)

function readError(err: unknown): string | undefined {
	return (err as { response?: { data?: { ocs?: { data?: { message?: string } } } } })?.response?.data?.ocs?.data?.message
}

function applyPolicy(policy: Policy) {
	saved.value = { ...policy }
	Object.assign(draft, toDraft(policy))
}

/** What the draft would store: null for "no limit". */
function draftValue(key: SettingKey): number | null {
	return draft[key].limited ? draft[key].value : null
}

function describe(value: number | null): string {
	return value === null ? t('libresign', 'No limit') : String(value)
}

const errors = computed<Partial<Record<SettingKey, string>>>(() => {
	const result: Partial<Record<SettingKey, string>> = {}
	for (const key of KEYS) {
		if (!draft[key].limited) {
			continue
		}
		const value = draft[key].value
		if (value === null || !Number.isInteger(value) || value < 0 || value > MAX) {
			result[key] = t('libresign', 'Enter a whole number from 0 to {max}, or switch to "No limit".', { max: String(MAX) })
		}
	}
	return result
})
const hasErrors = computed(() => Object.keys(errors.value).length > 0)

const changes = computed(() => settings
	.filter(setting => draftValue(setting.key) !== saved.value[setting.key] && !errors.value[setting.key])
	.map(setting => t('libresign', '{setting}: {from} → {to}', {
		setting: setting.label,
		from: describe(saved.value[setting.key]),
		to: describe(draftValue(setting.key)),
	})))

function toggleLimited(key: SettingKey, limited: boolean) {
	draft[key].limited = limited
	if (limited && draft[key].value === null) {
		// Starting a limit never invents a number: the field starts empty and the
		// administrator must choose one before it can be saved.
		draft[key].value = null
	}
}

function setValue(key: SettingKey, value: string | number | null) {
	draft[key].value = value === null || value === '' ? null : Number(value)
}

function discard() {
	Object.assign(draft, toDraft(saved.value))
}

async function load() {
	try {
		const response = await axios.get(ENDPOINT)
		applyPolicy(response.data.ocs.data.policy as Policy)
		loadFailed.value = false
	} catch (err) {
		loadFailed.value = true
		showError(readError(err) ?? t('libresign', 'Could not load the referral limits'))
	} finally {
		loading.value = false
	}
}

async function save() {
	if (saving.value || hasErrors.value || loadFailed.value) {
		return
	}
	const policy = {} as Policy
	for (const key of KEYS) {
		policy[key] = draftValue(key)
	}
	saving.value = true
	try {
		await confirmPassword()
		const response = await axios.post(ENDPOINT, { policy })
		// Show what the server stored, not what was typed.
		applyPolicy(response.data.ocs.data.policy as Policy)
		showSuccess(t('libresign', 'Referral abuse controls saved'))
	} catch (err) {
		showError(readError(err) ?? t('libresign', 'Could not save the referral abuse controls'))
	} finally {
		saving.value = false
	}
}

onMounted(load)

defineExpose({ draft, saved, errors, hasErrors, changes, loadFailed, saving, toggleLimited, setValue, discard, save, load })
</script>

<style scoped lang="scss">
.abuse-row {
	margin: 4px 0 24px;
	max-width: 640px;

	&__control {
		display: flex;
		align-items: center;
		gap: 16px;
		flex-wrap: wrap;
	}

	&__help {
		margin: 6px 0 0;
		font-size: 0.9em;
		color: var(--color-text-maxcontrast);
	}
}

.abuse-note {
	max-width: 640px;
	margin: 0 0 16px;
	font-size: 0.9em;
	color: var(--color-text-maxcontrast);
}
</style>
