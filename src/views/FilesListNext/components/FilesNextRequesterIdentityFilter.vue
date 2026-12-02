<!--
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 -->
<template>
	<select v-if="identities.length > 1" class="fn-identity-select" :value="modelValue ?? ''" :disabled="loading"
		:aria-label="t('libresign', 'Filter documents by requester identity')" @change="onChange">
		<option value="">{{ t('libresign', 'All identities') }}</option>
		<option v-for="identity in identities" :key="identity.normalizedEmail" :value="identity.email">
			{{ identity.email }}{{ identity.type === 'PRIMARY' ? ` (${t('libresign', 'Primary')})` : '' }}
		</option>
	</select>
</template>

<script setup lang="ts">
import { onMounted, ref } from 'vue'
import axios from '@nextcloud/axios'
import { generateOcsUrl } from '@nextcloud/router'
import { t } from '@nextcloud/l10n'


type RequesterIdentity = { email: string; normalizedEmail: string; type: string }
const props = defineProps<{ modelValue: string | null; loading?: boolean }>()
const emit = defineEmits<{ (e: 'update:modelValue', value: string | null): void }>()
const identities = ref<RequesterIdentity[]>([])


function onChange(event: Event) {
	const value = (event.target as HTMLSelectElement).value
	emit('update:modelValue', value || null)
}

onMounted(async () => {
	try {
		const response = await axios.get(generateOcsUrl('/apps/libresign/api/v1/requester-identities'))
		const payload = response?.data?.ocs?.data ?? response?.data
		identities.value = Array.isArray(payload?.identities) ? payload.identities : []
	} catch (error) {
		// Identity filtering is optional; keep My Documents usable if this API fails.
		identities.value = []
	}
})
</script>
<style scoped>
.fn-identity-select {
	min-width: 180px;
	max-width: 260px;
	height: 34px;
	padding: 0 10px;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-pill, 18px);
	background: var(--color-main-background);
	color: var(--color-main-text);
}
</style>
