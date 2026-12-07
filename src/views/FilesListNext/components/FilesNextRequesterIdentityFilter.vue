<!--
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 -->
<template>
	<select v-if="identities.length > 1" class="fn-identity-select" :value="modelValue ?? ''" :disabled="loading"
		:aria-label="t('libresign', 'Show documents sent from')" @change="onChange">
		<option value="">{{ t('libresign', 'All profiles') }}</option>
		<option v-for="identity in identities" :key="identity.normalizedEmail" :value="identity.email">
			{{ identity.type === 'ASSOCIATED' ? t('libresign', 'Work') : t('libresign', 'Personal') }} · {{ identity.email }}
		</option>
	</select>
</template>

<script setup lang="ts">
import { onMounted } from 'vue'
import { t } from '@nextcloud/l10n'

import { useRequesterIdentities } from '../../../composables/useRequesterIdentities'

const props = defineProps<{ modelValue: string | null; loading?: boolean }>()
const emit = defineEmits<{ (e: 'update:modelValue', value: string | null): void }>()
const { identities, fetchIdentities } = useRequesterIdentities()


function onChange(event: Event) {
	const value = (event.target as HTMLSelectElement).value
	emit('update:modelValue', value || null)
}

onMounted(() => {
	void fetchIdentities()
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
