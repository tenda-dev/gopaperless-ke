<!--
  - SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div class="gp-form-row">
		<label class="gp-form-row__label" :for="forId">{{ label }}</label>
		<slot :described-by="describedBy" :invalid="!!error" />
		<p v-if="hint" :id="`${forId}-hint`" class="gp-form-row__hint">{{ hint }}</p>
		<p v-if="error" :id="`${forId}-error`" class="gp-form-row__error" role="alert">{{ error }}</p>
	</div>
</template>

<script setup lang="ts">
import { computed } from 'vue'

const props = defineProps<{
	label: string
	forId: string
	hint?: string
	error?: string | null
}>()

// Handed to the control through the slot so it can point aria-describedby at
// whichever of the hint and error messages are currently rendered.
const describedBy = computed(() => {
	const ids: string[] = []
	if (props.hint) ids.push(`${props.forId}-hint`)
	if (props.error) ids.push(`${props.forId}-error`)
	return ids.length ? ids.join(' ') : undefined
})
</script>

<style scoped lang="scss">
@use './tokens' as ui;

.gp-form-row {
	@include ui.gp-ui-tokens;
	display: flex;
	flex-direction: column;
	gap: 6px;

	&__label { font: 500 13px/1.3 var(--gp-ui-font); color: var(--gp-ui-fg); }
	&__hint { margin: 0; font: 400 12px/1.4 var(--gp-ui-font); color: var(--gp-ui-fg-muted); }
	&__error { margin: 0; font: 400 12px/1.4 var(--gp-ui-font); color: var(--gp-ui-danger); }
}
</style>
