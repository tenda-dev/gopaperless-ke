<!--
  - SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<!-- The Test ID links this screen to one row of the test workflow. -->
<template>
	<button type="button"
		class="button-vue testid"
		:aria-label="t('libresign', 'Copy Test ID {id}', { id })"
		:title="t('libresign', 'Copy Test ID')"
		@click="copy">
		<code>{{ id }}</code>
		<UiIcon :path="copied ? mdiCheck : mdiContentCopy" :size="16" />
	</button>
</template>

<script setup lang="ts">
import { ref, watch } from 'vue'
import { toast } from 'vue-sonner'

import { t } from '@nextcloud/l10n'

import { mdiCheck, mdiContentCopy } from '@mdi/js'

import UiIcon from './UiIcon.vue'

const props = defineProps<{ id: string }>()
const copied = ref(false)
watch(() => props.id, () => { copied.value = false })

async function copy(): Promise<void> {
	try {
		// The clipboard is unavailable on plain HTTP, which lands in the catch.
		await navigator.clipboard.writeText(props.id)
		copied.value = true
		toast.success(t('libresign', 'Test ID copied'), { description: props.id })
		setTimeout(() => { copied.value = false }, 1800)
	} catch {
		toast.error(t('libresign', 'Could not copy'), { description: t('libresign', 'Select and copy it yourself: {id}', { id: props.id }, { escape: false }) })
	}
}
</script>

<style scoped>
.testid {
	display: inline-flex;
	align-items: center;
	gap: 8px;
	max-width: 100%;
	min-height: 34px;
	padding: 0 10px;
	border: 1px solid var(--line-strong);
	border-radius: 8px;
	background: var(--paper);
	color: var(--ink);
	cursor: pointer;
	transition: border-color .15s, background .15s;
}

.testid:hover {
	border-color: var(--go-text);
	background: var(--wash);
}

.testid code {
	padding: 0;
	background: none;
	font-size: 13px;
}

.testid .uat-icon {
	color: var(--slate);
}

.testid .uat-icon {
	color: var(--slate);
}
</style>
