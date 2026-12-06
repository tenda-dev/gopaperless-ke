<!--
  - SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<section v-if="changes.length > 0" class="gp-unsaved" :aria-label="title">
		<div class="gp-unsaved__summary">
			<strong class="gp-unsaved__title">{{ title }}</strong>
			<ul class="gp-unsaved__list">
				<li v-for="change in changes" :key="change">{{ change }}</li>
			</ul>
		</div>
		<div class="gp-unsaved__actions">
			<GpButton :disabled="saving" @click="emit('discard')">{{ discardLabel }}</GpButton>
			<GpButton variant="primary" :loading="saving" :disabled="saveDisabled" @click="emit('save')">
				{{ saveLabel }}
			</GpButton>
		</div>
	</section>
</template>

<script setup lang="ts">
import GpButton from './GpButton.vue'

withDefaults(defineProps<{
	changes: string[]
	saving?: boolean
	saveDisabled?: boolean
	title?: string
	saveLabel?: string
	discardLabel?: string
}>(), {
	saving: false,
	saveDisabled: false,
	title: 'Unsaved changes',
	saveLabel: 'Save',
	discardLabel: 'Discard',
})

const emit = defineEmits<{
	(e: 'save'): void
	(e: 'discard'): void
}>()
</script>

<style scoped lang="scss">
@use './tokens' as ui;

.gp-unsaved {
	@include ui.gp-ui-tokens;
	display: flex;
	align-items: center;
	justify-content: space-between;
	gap: 16px;
	flex-wrap: wrap;
	padding: 12px 16px;
	background: var(--gp-ui-surface);
	color: var(--gp-ui-fg);
	border: 1px solid var(--gp-ui-border-strong);
	border-radius: var(--gp-ui-radius-md);
	font: 400 13px/1.4 var(--gp-ui-font);

	&__title { display: block; margin-bottom: 4px; }
	&__list { margin: 0; padding-left: 18px; color: var(--gp-ui-fg-muted); }
	&__actions { display: flex; gap: 8px; }
}
</style>
