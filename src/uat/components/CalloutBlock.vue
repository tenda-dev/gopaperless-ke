<!--
  - SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<!-- One authored note. Its Markdown is rendered, never shown raw. -->
<template>
	<div class="uat-callout" :class="`uat-callout--${tone}`">
		<RichText :text="text" />
	</div>
</template>

<script setup lang="ts">
import RichText from './RichText.vue'

defineProps<{ tone: 'tip' | 'warning' | 'checkpoint' | 'troubleshooting', text: string }>()
</script>

<style scoped>
.uat-callout+.uat-callout {
	margin-top: 8px;
}

.uat-callout--troubleshooting {
	margin-bottom: 12px;
	padding: 10px 14px;
	border-radius: var(--r-control);
	background: var(--mist);
}

.uat-callout--checkpoint,
.uat-callout--tip {
	margin-top: 3px;
	color: var(--slate);
}
</style>
