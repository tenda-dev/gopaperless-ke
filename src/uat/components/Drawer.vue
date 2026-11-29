<!--
  - SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<!-- Native <dialog>: focus containment and Esc come from the platform.
     Centred on desktop, a bottom sheet on phones. -->
<template>
	<dialog ref="el" class="dialog" :aria-labelledby="titleId" @cancel.prevent="emit('close')"
		@click.self="emit('close')">
		<div class="dialog__panel">
			<header class="dialog__head">
				<h2 :id="titleId">{{ title }}</h2>
				<button type="button" class="button-vue uat-iconbtn" :aria-label="t('libresign', 'Close')"
					@click="emit('close')">
					<UiIcon :path="mdiClose" />
				</button>
			</header>
			<div class="dialog__body">
				<slot />
			</div>
		</div>
	</dialog>
</template>

<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref, useId } from 'vue'

import { t } from '@nextcloud/l10n'

import { mdiClose } from '@mdi/js'

import UiIcon from './UiIcon.vue'

defineProps<{ title: string }>()
const emit = defineEmits<{ close: [] }>()

const el = ref<HTMLDialogElement>()
const titleId = useId()
let opener: HTMLElement | null = null

onMounted(() => {
	opener = document.activeElement as HTMLElement | null
	el.value?.showModal()
})
onBeforeUnmount(() => {
	el.value?.close()
	if (opener?.isConnected) {
		opener.focus({ preventScroll: true })
	}
})
</script>

<style scoped>
/* margin: auto is explicit because core resets <dialog> to margin 0, which pins it top-left. */
.dialog {
	width: min(560px, calc(100vw - 32px));
	max-height: min(78dvh, 720px);
	margin: auto;
	padding: 0;
	border: 0;
	border-radius: 18px;
	background: var(--paper);
	color: var(--ink);
	box-shadow: var(--shadow-float);
}

.dialog[open] {
	display: flex;
	animation: uat-rise .22s var(--ease);
}

.dialog::backdrop {
	background: rgb(22 32 43 / .32);
	animation: uat-fade .22s var(--ease);
}

.dialog__panel {
	display: flex;
	flex-direction: column;
	width: 100%;
	min-height: 0;
}

.dialog__head {
	display: flex;
	align-items: center;
	justify-content: space-between;
	gap: 12px;
	padding: 18px 16px 8px 24px;
}

.dialog__head h2 {
	font-size: 19px;
}

.dialog__body {
	overflow: auto;
	padding: 4px 24px 24px;
	overscroll-behavior: contain;
}

@media (max-width: 719px) {
	.dialog {
		width: 100vw;
		max-width: 100vw;
		max-height: 86dvh;
		margin: auto 0 0;
		border-radius: 20px 20px 0 0;
	}

	.dialog[open] {
		animation: uat-sheet .28s var(--ease);
	}

	.dialog__body {
		padding-bottom: calc(24px + env(safe-area-inset-bottom));
	}
}
</style>
