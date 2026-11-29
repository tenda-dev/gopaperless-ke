<!--
  - SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<!-- An owner mark. The owner's name always appears beside it. -->
<template>
	<span class="avatar" :class="`avatar--${id}`" aria-hidden="true">{{ INITIALS[id] }}</span>
</template>

<script setup lang="ts">
import type { OwnerId } from '../types'

defineProps<{ id: OwnerId }>()
const INITIALS: Record<OwnerId, string> = { bruno: 'B', nelson: 'N', shared: 'BN', unconfirmed: '?' }
</script>

<style scoped>
.avatar {
	display: inline-grid;
	flex: none;
	place-items: center;
	width: 34px;
	height: 34px;
	border-radius: 50%;
	font: 600 13px var(--display);
}

.avatar--bruno {
	background: #e3f1ea;
	color: #0b5b37;
}

.avatar--nelson {
	background: #e6ecf8;
	color: #26497f;
}

.avatar--shared {
	background: linear-gradient(135deg, #e3f1ea 50%, #e6ecf8 50%);
	color: var(--ink);
	font-size: 11px;
}

.avatar--unconfirmed {
	border: 1.5px dashed var(--faint);
	color: var(--slate);
}
</style>
