<!--
  - SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<!-- The second half of the step: what the tester should see. -->
<template>
	<section class="half half--see">
		<span class="half__node" aria-hidden="true">
			<UiIcon :path="mdiEyeCheckOutline" :size="18" />
		</span>
		<h3>{{ t('libresign', 'You should see') }}</h3>
		<RichText class="half__text" :text="text" />
	</section>
</template>

<script setup lang="ts">
import { t } from '@nextcloud/l10n'

import { mdiEyeCheckOutline } from '@mdi/js'

import RichText from './RichText.vue'
import UiIcon from './UiIcon.vue'

defineProps<{ text: string }>()
</script>

<style scoped>
.half {
	position: relative;
	padding: 22px 26px 24px 74px;
	border-top: 1px solid var(--wash-line);
	background: var(--wash);
}

.half__node {
	position: absolute;
	z-index: 1;
	top: 18px;
	inset-inline-start: 22px;
	display: grid;
	place-items: center;
	width: 34px;
	height: 34px;
	border-radius: 50%;
	background: var(--go);
	color: #fff;
}

h3 {
	padding-top: 5px;
	color: var(--go-text);
	font: 600 13px/16px var(--body);
	letter-spacing: 0;
}

/* One size below the action, so the action leads. */
.half__text {
	max-width: 60ch;
	margin-top: 8px;
	font-size: 16px;
	line-height: 1.6;
}

.half__text :deep(strong) {
	font-weight: 600;
}

.half__text :deep(code) {
	border: 1px solid var(--line-strong);
	background: var(--paper);
}

@media (max-width: 599px) {
	.half {
		padding: 16px 16px 20px;
	}

	.half__node {
		position: static;
		float: inline-start;
		width: 28px;
		height: 28px;
		margin-inline-end: 10px;
	}

	h3 {
		display: flex;
		align-items: center;
		min-height: 28px;
		padding-top: 0;
	}

	.half__text {
		clear: both;
		padding-top: 4px;
		font-size: 15.5px;
	}
}
</style>
