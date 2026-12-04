<!--
  - SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<template>
	<div class="uat-page roadmap">
		<header class="uat-page-head">
			<h1>{{ t('libresign', 'Roadmap') }}</h1>
			<p>{{ t('libresign', 'What the UAT Hub does now and what may come later. Only Phase 1 is available. The other phases are not promises or dates.') }}</p>
		</header>
		<ol class="road">
			<RoadmapPhase v-for="phase in phases" :key="phase.id" :phase="phase" />
		</ol>
	</div>
</template>

<script setup lang="ts">
import { t } from '@nextcloud/l10n'

import RoadmapPhase from '../components/RoadmapPhase.vue'

import { phases } from '../content/roadmap'
</script>

<style scoped>
.roadmap.uat-page { width: min(860px, 100%); }

.road { list-style: none; }
</style>
