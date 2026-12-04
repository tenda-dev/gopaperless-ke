<!--
  - SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<!-- What the three statuses mean. -->
<template>
	<Drawer :title="t('libresign', 'What the journey statuses mean')" @close="emit('close')">
		<dl class="meanings">
			<div v-for="status in STATUSES" :key="status">
				<dt><StatusBadge :status="status" /></dt>
				<dd>{{ STATUS_MEANING[status] }}</dd>
			</div>
		</dl>
	</Drawer>
</template>

<script setup lang="ts">
import type { JourneyStatus } from '../types'

import { t } from '@nextcloud/l10n'

import Drawer from './Drawer.vue'
import StatusBadge from './StatusBadge.vue'

import { STATUS_MEANING } from '../lib/catalogue'

const emit = defineEmits<{ close: [] }>()
const STATUSES: JourneyStatus[] = ['ready', 'draft', 'planned']
</script>

<style scoped>
.meanings {
	margin: 0;
}

.meanings>div {
	display: grid;
	grid-template-columns: 92px 1fr;
	gap: 12px;
	padding: 14px 0;
	border-top: 1px solid var(--line);
}

.meanings>div:first-child {
	border-top: 0;
}

dd {
	margin: 0;
}
</style>
