<!--
  - SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<template>
	<svg class="uat-icon" :width="size" :height="size" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path :d="path" fill="currentColor" /></svg>
</template>

<script setup lang="ts">
withDefaults(defineProps<{ path: string, size?: number }>(), { size: 20 })
</script>
