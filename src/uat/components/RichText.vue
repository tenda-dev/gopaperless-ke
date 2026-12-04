<!--
  - SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<!-- The one way authored Markdown reaches the screen. NcRichText builds elements
     from the Markdown tree and does not inject HTML; text such as <SAF-A> stays text. -->
<template>
	<NcRichText class="uat-md" :text="text" :use-markdown="true" />
</template>

<script setup lang="ts">
import NcRichText from '@nextcloud/vue/components/NcRichText'

defineProps<{ text: string }>()
</script>

<style scoped lang="scss">
.uat-md {
	overflow-wrap: anywhere;

	:deep(p) {
		margin: 0;
	}

	:deep(p + p),
	:deep(ul),
	:deep(ol) {
		margin-top: 10px;
	}

	:deep(ul) {
		padding-inline-start: 20px;
		list-style: disc;
	}

	:deep(ol) {
		padding-inline-start: 20px;
		list-style: decimal;
	}

	:deep(li) {
		margin-bottom: 6px;
	}

	:deep(a) {
		color: var(--go-text);
		font-weight: 600;
		text-decoration: underline;
		text-underline-offset: 3px;
	}
}
</style>
