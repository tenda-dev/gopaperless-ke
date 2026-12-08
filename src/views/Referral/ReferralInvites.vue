<!--
  - SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div class="referral-invites">
		<header>
			<h2 class="referral-invites__title">{{ t('libresign', 'Invite people') }}</h2>
			<p class="referral-invites__subtitle">{{ current ? rewardSentence(current) : t('libresign', 'Invite your friends and family.') }}</p>
		</header>

		<GpAlert v-if="feedback" :tone="feedback.tone" dismissible :dismiss-label="t('libresign', 'Dismiss')" @dismiss="feedback = null">
			{{ feedback.message }}
		</GpAlert>

		<GpLoader v-if="store.loading && store.campaigns.length === 0" />
		<GpLoader v-else-if="store.loadError" state="error" :label="store.loadError" @retry="store.fetchCampaigns()" />
		<GpCard v-else-if="store.campaigns.length === 0">
			<p class="referral-invites__empty">{{ t('libresign', 'There is no referral campaign running right now.') }}</p>
		</GpCard>
		<template v-else>
			<GpCard :title="t('libresign', 'Your link')">
				<GpFormRow v-if="store.campaigns.length > 1" :label="t('libresign', 'Campaign')" for-id="referral-campaign">
					<GpSelect id="referral-campaign" v-model="campaignUuid" :options="campaignOptions" />
				</GpFormRow>
				<p v-if="current && isInviterSideAction(current.qualifyingAction)" class="referral-invites__reward">
					{{ t('libresign', 'Only an invitation sent by email earns the reward. A link you share yourself does not.') }}
				</p>
				<div class="referral-invites__buttons">
					<GpButton variant="primary" :disabled="store.busy || !current" @click="dialogOpen = true">{{ t('libresign', 'Invite by email') }}</GpButton>
					<GpButton :loading="store.busy" @click="onCreate">{{ t('libresign', 'Create invitation link') }}</GpButton>
				</div>

				<div v-if="store.freshLink" class="referral-invites__fresh" role="status">
					<p>{{ t('libresign', 'Copy this link now. For your security it is not shown again.') }}</p>
					<input class="referral-invites__link" readonly :value="store.freshLink" :aria-label="t('libresign', 'Invitation link')" @focus="($event.target as HTMLInputElement).select()">
					<GpButton size="sm" @click="copy">{{ copied ? t('libresign', 'Copied') : t('libresign', 'Copy link') }}</GpButton>
				</div>
			</GpCard>

			<InviteByEmailDialog v-if="current" v-model="dialogOpen" :campaign="current" />

			<GpCard :title="t('libresign', 'Your invitations')" flush>
				<GpTable
					:columns="columns"
					:rows="rows"
					:caption="t('libresign', 'Your invitations')"
					:empty-text="t('libresign', 'You have not created an invitation yet.')">
					<template #cell-status="{ row }">
						<GpBadge :tone="row.tone as 'neutral' | 'success' | 'warning'">{{ row.statusLabel }}</GpBadge>
					</template>
					<template #cell-actions="{ row }">
						<GpButton v-if="row.revocable" size="sm" variant="ghost" :disabled="store.busy" @click="onRevoke(Number(row.id))">
							{{ t('libresign', 'Revoke') }}
						</GpButton>
					</template>
				</GpTable>
			</GpCard>
		</template>
	</div>
</template>

<script setup lang="ts">
import { t } from '@nextcloud/l10n'
import { computed, onMounted, ref, watch } from 'vue'

import GpLoader from '@/components/Common/GpLoader.vue'
import GpAlert from '@/components/ui/GpAlert.vue'
import GpBadge from '@/components/ui/GpBadge.vue'
import GpButton from '@/components/ui/GpButton.vue'
import GpCard from '@/components/ui/GpCard.vue'
import GpFormRow from '@/components/ui/GpFormRow.vue'
import GpSelect from '@/components/ui/GpSelect.vue'
import GpTable from '@/components/ui/GpTable.vue'
import { useReferralStore } from '@/store/referral'

import InviteByEmailDialog from './InviteByEmailDialog.vue'
import { isInviterSideAction, rewardSentence } from './referralRewardCopy'

const store = useReferralStore()
const campaignUuid = ref<string | null>(null)
const feedback = ref<{ tone: 'success' | 'danger', message: string } | null>(null)
const copied = ref(false)
const dialogOpen = ref(false)

const campaignOptions = computed(() => store.campaigns.map(c => ({ value: c.uuid, label: c.name })))
const current = computed(() => store.campaigns.find(c => c.uuid === campaignUuid.value) ?? null)

const columns = [
	{ key: 'created', label: t('libresign', 'Created') },
	{ key: 'expires', label: t('libresign', 'Link expires') },
	{ key: 'status', label: t('libresign', 'Status') },
	{ key: 'actions', label: '' },
]
const statusLabels = {
	active: t('libresign', 'Active'),
	expired: t('libresign', 'Expired'),
	revoked: t('libresign', 'Revoked'),
} as const
const statusTones = { active: 'success', expired: 'neutral', revoked: 'warning' } as const

const rows = computed(() => store.invitations.map(invitation => ({
	id: invitation.id,
	created: invitation.createdAt.slice(0, 10),
	expires: invitation.tokenExpiresAt.slice(0, 10),
	statusLabel: statusLabels[invitation.status],
	tone: statusTones[invitation.status],
	revocable: invitation.status === 'active',
})))

onMounted(async () => {
	await store.fetchCampaigns()
	campaignUuid.value = store.campaigns[0]?.uuid ?? null
})

watch(campaignUuid, (uuid) => {
	if (uuid) {
		void store.fetchInvitations(uuid)
	}
})

async function onCreate() {
	if (!campaignUuid.value) {
		return
	}
	copied.value = false
	const outcome = await store.createInvitation(campaignUuid.value)
	if (!outcome.ok) {
		feedback.value = { tone: 'danger', message: outcome.error }
	}
}

async function onRevoke(id: number) {
	const outcome = await store.revokeInvitation(id)
	feedback.value = outcome.ok
		? { tone: 'success', message: t('libresign', 'Invitation revoked. The link no longer works.') }
		: { tone: 'danger', message: outcome.error }
}

async function copy() {
	try {
		await navigator.clipboard.writeText(store.freshLink ?? '')
		copied.value = true
	} catch {
		// Clipboard access can be refused; the link stays selectable in the field.
		feedback.value = { tone: 'danger', message: t('libresign', 'Could not copy. Select the link and copy it manually.') }
	}
}
</script>

<style scoped lang="scss">
.referral-invites {
	display: grid;
	gap: 16px;
	max-width: 760px;
	padding: 24px;

	&__title { margin: 0; font: 600 22px/1.2 'Space Grotesk', 'Inter', system-ui, sans-serif; }
	&__subtitle, &__reward, &__empty { margin: 4px 0 12px; color: var(--color-text-maxcontrast); font-size: 14px; }
	&__buttons { display: flex; flex-wrap: wrap; gap: 8px; }
	&__fresh { display: grid; gap: 8px; margin-top: 16px; }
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
