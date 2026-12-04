<!--
  - SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<!-- Shape and word together, so status never depends on colour alone:
     filled check = Ready, half ring = Draft, dashed ring = Planned. -->
<template>
	<span class="status" :class="`status--${status}`">
		<svg viewBox="0 0 16 16" width="14" height="14" aria-hidden="true">
			<template v-if="status === 'ready'">
				<circle cx="8" cy="8" r="7" fill="currentColor" />
				<path d="M4.8 8.2l2.2 2.2 4.2-4.6" fill="none" stroke="#fff" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" />
			</template>
			<template v-else-if="status === 'draft'">
				<circle cx="8" cy="8" r="6.2" fill="none" stroke="currentColor" stroke-width="1.6" />
				<path d="M8 4.2a3.8 3.8 0 0 1 0 7.6z" fill="currentColor" />
			</template>
			<circle v-else cx="8" cy="8" r="6.2" fill="none" stroke="currentColor" stroke-width="1.6" stroke-dasharray="2.6 2.27" />
		</svg>
		<span>{{ STATUS_LABELS[status] }}</span>
	</span>
</template>

<script setup lang="ts">
import type { JourneyStatus } from '../types'

import { STATUS_LABELS } from '../lib/gating'

defineProps<{ status: JourneyStatus }>()
</script>

<style scoped>
.status {
	display: inline-flex;
	align-items: center;
	gap: 6px;
	font-size: 13px;
	font-weight: 600;
	white-space: nowrap;
}

.status--ready {
	color: var(--go-text);
}

.status--draft {
	color: var(--amber-text);
}

.status--planned {
	color: var(--slate);
}
</style>
