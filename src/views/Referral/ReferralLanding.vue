<!--
  - SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<main class="referral-landing">
		<GpCard class="referral-landing__card">
			<h1 class="referral-landing__title">{{ heading }}</h1>
			<p class="referral-landing__body">{{ body }}</p>
			<GpAlert v-if="failed" tone="danger">{{ t('libresign', 'Something went wrong. Please try again.') }}</GpAlert>
			<!-- Opening the page records nothing. Only this deliberate click does. -->
			<GpButton v-if="usable" variant="primary" block :loading="busy" @click="confirm">
				{{ t('libresign', 'Continue') }}
			</GpButton>
			<GpButton v-else block @click="goHome">{{ t('libresign', 'Go to GoPaperless') }}</GpButton>
		</GpCard>
	</main>
</template>

<script setup lang="ts">
import axios from '@nextcloud/axios'
import { loadState } from '@nextcloud/initial-state'
import { t } from '@nextcloud/l10n'
import { generateOcsUrl, generateUrl } from '@nextcloud/router'
import { computed, ref } from 'vue'
import { useRoute } from 'vue-router'

import GpAlert from '@/components/ui/GpAlert.vue'
import GpButton from '@/components/ui/GpButton.vue'
import GpCard from '@/components/ui/GpCard.vue'

const route = useRoute()
const state = loadState<{ usable: boolean }>('libresign', 'referral_landing', { usable: false })
const usable = ref(state.usable)
const busy = ref(false)
const failed = ref(false)
const done = ref(false)

const heading = computed(() => usable.value
	? t('libresign', 'You have been invited to GoPaperless')
	: t('libresign', 'This invitation is no longer available'))
const body = computed(() => usable.value
	? t('libresign', 'GoPaperless is a simple, secure way to sign documents online. Continue to get started.')
	: t('libresign', 'The link may have expired or been withdrawn. You can still use GoPaperless.'))

function goHome() {
	window.location.assign(generateUrl('/apps/libresign/p/upload'))
}

async function confirm() {
	busy.value = true
	failed.value = false
	try {
		const { data } = await axios.post(generateOcsUrl('/apps/libresign/api/v1/referral/confirm'), {
			token: String(route.params.token ?? ''),
		})
		const status = data?.ocs?.data?.status
		if (status === 'invalid' || status === 'expired' || status === 'inactive') {
			usable.value = false
			return
		}
		done.value = true
		goHome()
	} catch {
		failed.value = true
	} finally {
		busy.value = false
	}
}
</script>

<style scoped lang="scss">
.referral-landing {
	display: grid;
	place-items: center;
	min-height: 100vh;
	padding: 24px;
	background: var(--color-main-background);

	&__card { width: min(440px, 100%); text-align: center; }
	&__title { margin: 0 0 8px; font: 600 24px/1.2 'Space Grotesk', 'Inter', system-ui, sans-serif; color: var(--color-main-text); }
	&__body { margin: 0 0 20px; color: var(--color-text-maxcontrast); font-size: 15px; }
}
</style>
