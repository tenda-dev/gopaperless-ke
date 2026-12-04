<!--
  - SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<template>
	<div class="uat-page guidepage">
		<header class="uat-page-head">
			<h1>{{ t('libresign', 'UAT Guide') }}</h1>
			<p>{{ t('libresign', 'How to choose, run and report a test.') }}</p>
		</header>
		<div class="guide">
			<nav class="toc" :aria-label="t('libresign', 'Guide sections')">
				<a v-for="part in parts"
					:key="part.id"
					:href="`#${part.id}`"
					:aria-current="active === part.id ? 'true' : undefined"
					@click.prevent="go(part.id, true)">
					<span v-if="part.number">{{ part.number }}</span>{{ part.title }}
				</a>
			</nav>
			<article>
				<section v-for="part in parts" :id="part.id" :key="part.id" :class="{ checklist: !part.number }">
					<h2 tabindex="-1"><span v-if="part.number" aria-hidden="true">{{ part.number }}</span>{{ part.title }}</h2>
					<RichText :text="part.body" />
				</section>
			</article>
		</div>
	</div>
</template>

<script setup lang="ts">
import { nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'

import { t } from '@nextcloud/l10n'

import RichText from '../components/RichText.vue'

import { prefersReducedMotion } from '../composables/useUi'
import guide from '../content/guide.md?raw'
import { guideSections } from '../lib/guide'

const parts = guideSections(guide)
const route = useRoute()
const router = useRouter()
const active = ref(parts[0]?.id ?? '')
let scroller: HTMLElement | null = null

function onScroll(): void {
	if (!scroller) {
		return
	}
	const top = scroller.getBoundingClientRect().top
	let found = parts[0].id
	for (const part of parts) {
		if ((document.getElementById(part.id)?.getBoundingClientRect().top ?? Infinity) - top < 140) {
			found = part.id
		}
	}
	const atEnd = scroller.scrollHeight > scroller.clientHeight && scroller.scrollTop + scroller.clientHeight >= scroller.scrollHeight - 4
	active.value = atEnd ? parts[parts.length - 1].id : found
}

function go(id: string, focus = false): void {
	const el = document.getElementById(id)
	if (!el) {
		return
	}
	el.scrollIntoView({ behavior: prefersReducedMotion() ? 'auto' : 'smooth' })
	if (focus) {
		el.querySelector('h2')?.focus({ preventScroll: true })
	}
	active.value = id
	if (route.query.s !== id) {
		router.replace({ query: { s: id } })
	}
}

onMounted(async () => {
	scroller = document.querySelector<HTMLElement>('.uat-main')
	scroller?.addEventListener('scroll', onScroll, { passive: true })
	if (typeof route.query.s === 'string') {
		await nextTick()
		setTimeout(() => go(String(route.query.s)), 220)
	}
})
onBeforeUnmount(() => scroller?.removeEventListener('scroll', onScroll))
watch(() => route.query.s, () => onScroll())
</script>

<style scoped>
.uat-page { width: min(1000px, 100%); }

.guide { display: grid; grid-template-columns: 220px minmax(0, 1fr); align-items: start; gap: 56px; }

.toc { position: sticky; top: 24px; display: grid; border-inline-start: 2px solid var(--line); }

.toc a { display: flex; gap: 10px; margin-inline-start: -2px; padding: 8px 14px; border-inline-start: 2px solid transparent; color: var(--slate); font-size: 13.5px; line-height: 1.4; text-decoration: none; transition: color .15s, border-color .2s; }

.toc a span { width: 10px; font-variant-numeric: tabular-nums; }

.toc a:hover { color: var(--ink); }

.toc a[aria-current] { border-color: var(--go); color: var(--ink); font-weight: 600; }

article section { position: relative; max-width: 66ch; padding: 0 0 34px 50px; scroll-margin-top: 20px; }

h2 { margin-bottom: 10px; line-height: 30px; }

h2 span { position: absolute; inset-inline-start: 0; display: grid; place-items: center; width: 30px; height: 30px; border-radius: 50%; background: var(--sunken); font-size: 14px; }

section:not(.checklist):not(:nth-last-child(2))::before { content: ''; position: absolute; top: 36px; bottom: 6px; inset-inline-start: 14px; width: 2px; background: var(--sunken); }

section.checklist { margin-top: 6px; padding: 22px 26px; border-radius: var(--r-stage); background: var(--mist); }
@media (max-width: 859px) {
	.guide { grid-template-columns: 1fr; gap: 22px; }
	.toc { position: sticky; z-index: 5; top: 0; display: flex; gap: 4px; margin: 0 -18px; padding: 8px 18px; overflow-x: auto; border: 0; border-bottom: 1px solid var(--line); background: var(--paper); scrollbar-width: none; }
	.toc a { flex: none; margin: 0; padding: 7px 12px; border: 0; border-radius: var(--r-control); white-space: nowrap; }
	.toc a span { display: none; }
	.toc a[aria-current] { background: var(--wash); color: var(--go-text); }
	article section { padding-inline-start: 42px; scroll-margin-top: 66px; }
	section.checklist { padding: 18px; }
}

.guidepage.uat-page { width: min(1000px, 100%); }

article .uat-md :deep(ul) { margin: 10px 0 0; }

article .uat-md :deep(p + p) { margin-top: 10px; }
</style>
