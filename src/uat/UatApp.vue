<!--
  - SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<template>
	<NcContent app-name="libresign">
		<NcAppContent>
			<div class="uat uat-shell">
				<a class="skip sr-only" href="#uat-main" @click.prevent="focusMain">{{ t('libresign', 'Skip to content') }}</a>

				<header class="bar" :class="{ 'bar--workspace': workspace }">
					<router-link class="brand" :to="{ name: 'uatHome' }" :aria-label="t('libresign', 'GoPaperless UAT Hub, home')">
						<img :src="logo" alt="" width="125" height="20">
						<span>{{ t('libresign', 'UAT Hub') }}</span>
					</router-link>
					<nav class="primary" :aria-label="t('libresign', 'UAT Hub')">
						<router-link v-for="item in navItems"
							:key="item.name"
							:to="{ name: item.name }"
							:aria-current="activeName === item.name ? 'page' : undefined">
							{{ item.label }}
						</router-link>
					</nav>
				</header>

				<main id="uat-main" ref="scroller" class="uat-main" tabindex="-1">
					<!-- Keyed per journey so local view state never leaks between journeys. -->
					<router-view v-slot="{ Component }">
						<component :is="Component" :key="viewKey" />
					</router-view>
				</main>

				<nav v-if="!workspace" class="tabs" :aria-label="t('libresign', 'UAT Hub')">
					<router-link v-for="item in navItems.slice(0, 4)"
						:key="item.name"
						:to="{ name: item.name }"
						:aria-current="activeName === item.name ? 'page' : undefined">
						<span class="tabs__icon"><UiIcon :path="item.icon" :size="22" /></span>{{ item.short }}
					</router-link>
					<button class="button-vue" type="button" aria-haspopup="dialog" :class="{ on: moreActive }" @click="moreOpen = true">
						<span class="tabs__icon"><UiIcon :path="mdiDotsHorizontal" :size="22" /></span>{{ t('libresign', 'More') }}
					</button>
				</nav>

				<Drawer v-if="moreOpen" :title="t('libresign', 'More')" @close="moreOpen = false">
					<router-link v-for="item in navItems.slice(4)"
						:key="item.name"
						class="more"
						:to="{ name: item.name }"
						@click="moreOpen = false">
						<UiIcon :path="item.icon" />{{ item.label }}
					</router-link>
				</Drawer>

				<!-- Offsets clear the workspace's own top bar, so a toast never covers its controls. -->
				<Toaster rich-colors
					position="top-right"
					:offset="{ top: '140px', right: '16px' }"
					:mobile-offset="{ top: '72px' }" />
			</div>
		</NcAppContent>
	</NcContent>
</template>

<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { Toaster } from 'vue-sonner'

import { t } from '@nextcloud/l10n'

import {
	mdiAccountGroupOutline,
	mdiBookOpenPageVariantOutline,
	mdiDotsHorizontal,
	mdiHomeOutline,
	mdiMapMarkerPath,
	mdiRoadVariant,
	mdiTrayArrowDown,
} from '@mdi/js'

import NcAppContent from '@nextcloud/vue/components/NcAppContent'
import NcContent from '@nextcloud/vue/components/NcContent'

import logo from '../../img/gopaperless-logo-ink.png'
import Drawer from './components/Drawer.vue'
import UiIcon from './components/UiIcon.vue'

import { journeyById } from './content'

import { useForceLightMode } from '@/composables/useForceLightMode'

defineOptions({ name: 'UatApp' })

useForceLightMode()

const route = useRoute()
const moreOpen = ref(false)
const scroller = ref<HTMLElement | null>(null)

const navItems = [
	{ name: 'uatHome', label: t('libresign', 'Home'), short: t('libresign', 'Home'), icon: mdiHomeOutline },
	{ name: 'uatJourneys', label: t('libresign', 'Testing Journeys'), short: t('libresign', 'Journeys'), icon: mdiMapMarkerPath },
	{ name: 'uatFeatures', label: t('libresign', 'Teams & Features'), short: t('libresign', 'Teams'), icon: mdiAccountGroupOutline },
	{ name: 'uatDownloads', label: t('libresign', 'Test Downloads'), short: t('libresign', 'Downloads'), icon: mdiTrayArrowDown },
	{ name: 'uatGuide', label: t('libresign', 'UAT Guide'), short: t('libresign', 'Guide'), icon: mdiBookOpenPageVariantOutline },
	{ name: 'uatRoadmap', label: t('libresign', 'Roadmap'), short: t('libresign', 'Roadmap'), icon: mdiRoadVariant },
]

const workspace = computed(() => route.name === 'uatRun' || route.name === 'uatSteps')
const activeName = computed(() => ['uatJourney', 'uatRun', 'uatSteps'].includes(String(route.name)) ? 'uatJourneys' : String(route.name))
const moreActive = computed(() => navItems.slice(4).some((item) => item.name === activeName.value))
// The step index and the query are left out, so neither remounts the view.
const viewKey = computed(() => `${String(route.name)}:${String(route.params.journeyId ?? '')}`)

function focusMain(): void {
	scroller.value?.focus()
}

watch(viewKey, () => {
	moreOpen.value = false
	if (scroller.value) {
		scroller.value.scrollTop = 0
	}
	const page = navItems.find((item) => item.name === activeName.value)
	const journey = journeyById(String(route.params.journeyId ?? ''))
	document.title = `${journey?.name ?? page?.label ?? t('libresign', 'UAT Hub')} · GoPaperless UAT`
}, { immediate: true })
</script>

<style lang="scss">
@use './uat.scss';
</style>

<style scoped lang="scss">
.uat-shell {
	--bar: 64px;
	display: flex;
	flex-direction: column;
	height: 100%;
	min-height: 0;
}

.uat-main {
	flex: 1;
	min-width: 0;
	min-height: 0;
	overflow: auto;
}

.skip:focus {
	position: fixed !important;
	z-index: 10020;
	top: 10px;
	inset-inline-start: 10px;
	width: auto;
	height: auto;
	margin: 0;
	padding: 8px 14px;
	clip-path: none;
	border-radius: 8px;
	background: var(--ink);
	color: #fff;
}

.bar {
	display: flex;
	flex: none;
	align-items: center;
	gap: 28px;
	height: var(--bar);
	padding: 0 24px;
	border-bottom: 1px solid var(--line);
	background: var(--paper);
}

.brand {
	display: flex;
	align-items: center;
	gap: 10px;

	img { width: 125px; height: 20px; }

	span {
		padding-inline-start: 10px;
		border-inline-start: 1px solid var(--line-strong);
		font: 600 14px var(--display);
		white-space: nowrap;
	}
}

.primary {
	display: flex;
	align-self: stretch;
	gap: 4px;

	a {
		position: relative;
		display: flex;
		align-items: center;
		padding: 0 12px;
		color: var(--slate);
		font-size: 14px;
		font-weight: 500;
		white-space: nowrap;

		&::after {
			content: '';
			position: absolute;
			inset-inline: 12px;
			bottom: -1px;
			height: 2px;
			border-radius: 2px;
			background: var(--signal);
			transform: scaleX(0);
			transition: transform 0.22s var(--ease);
		}

		&:hover { color: var(--ink); }
		&:hover::after { background: var(--line-strong); transform: scaleX(1); }
		&[aria-current] { color: var(--ink); font-weight: 600; }
		&[aria-current]::after { background: var(--signal); transform: scaleX(1); }
	}
}

.tabs { display: none; }

.more {
	display: flex;
	align-items: center;
	gap: 12px;
	min-height: 52px;
	border-top: 1px solid var(--line);
	font-weight: 600;

	&:first-child { border-top: 0; }
}

@media (max-width: 1099px) {
	.bar { gap: 16px; padding: 0 16px; }
	.brand span { display: none; }

	.primary a {
		padding: 0 8px;
		font-size: 13.5px;

		&::after { inset-inline: 8px; }
	}
}

@media (max-width: 859px) {
	.uat-shell { --bar: 54px; }
	.primary { display: none; }
	.brand span { display: block; }
	.bar--workspace { display: none; }

	.tabs {
		display: grid;
		grid-template-columns: repeat(5, 1fr);
		flex: none;
		padding: 6px 4px calc(6px + env(safe-area-inset-bottom));
		border-top: 1px solid var(--line);
		background: var(--paper);

		a, button {
			display: grid;
			justify-items: center;
			gap: 2px;
			min-height: 48px;
			color: var(--slate);
			font: 500 11px/1.3 var(--body);
			cursor: pointer;
		}

		a[aria-current], button.on { color: var(--go-text); font-weight: 700; }
		a[aria-current] .tabs__icon, button.on .tabs__icon { background: var(--wash); }
	}

	.tabs__icon {
		display: grid;
		place-items: center;
		width: 48px;
		height: 28px;
		border-radius: 14px;
		transition: background 0.2s var(--ease);
	}
}
</style>
