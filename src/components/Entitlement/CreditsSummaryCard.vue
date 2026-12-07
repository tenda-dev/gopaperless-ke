<template>
	<div class="credits-row">
		<template v-if="email">
			<button
				type="button"
				class="credits-profile"
				:disabled="!hasProfiles"
				:aria-label="hasProfiles ? `Switch profile. Working as ${email}` : undefined"
				@click="openSwitcher()">
				<span class="credits-stack" aria-hidden="true">
					<span v-if="other" class="credits-avatar credits-avatar--behind" :class="kindClass(other)">
						<NcIconSvgWrapper v-if="other.type === 'ASSOCIATED'" :path="mdiBriefcase" :size="12" />
						<template v-else>{{ letter(other) }}</template>
					</span>
					<span class="credits-avatar" :class="kindClass(activeIdentity)">
						<NcIconSvgWrapper v-if="isWork" :path="mdiBriefcase" :size="16" />
						<template v-else>{{ initial }}</template>
					</span>
					<span v-if="hasProfiles" class="credits-active-dot" />
				</span>

				<span class="credits-identity">
					<span class="credits-email">{{ email }}</span>

					<span class="credits-meta">
						<span v-if="isWork" class="credits-label credits-label--work">Credits managed by org admin</span>
						<template v-else>
							<span class="credits-count-wrap">
								<span class="credits-count" :class="countClass">
									{{ loading ? '—' : remainingUses }}
								</span>
							</span>

							<span class="credits-label">certified signatures</span>
						</template>
					</span>
				</span>
			</button>
		</template>

		<div v-else class="credits-identity credits-identity--standalone">
			<span class="credits-meta">
				<span class="credits-count-wrap">
					<span class="credits-count" :class="countClass">
						{{ loading ? '—' : remainingUses }}
					</span>
				</span>

				<span class="credits-label">certified signatures</span>
			</span>
		</div>

		<button
			v-if="!isWork"
			class="buy-pill"
			:disabled="loading"
			@click="showPurchaseFlow = true"
		>
			Top up
		</button>

		<NcDialog v-if="switcherOpen && !frameUrl" :name="step === 'list' ? 'Switch profile' : 'Confirm it\'s you'" size="small" @update:open="close">
			<div class="profiles-body">
			<template v-if="step === 'list'">
				<p class="profiles-hint">Choose who you're working as. Documents and new signing requests follow this profile.</p>
				<ul class="profiles">
					<li v-for="identity in identities" :key="identity.normalizedEmail">
						<button
							type="button"
							class="profiles__row"
							:class="kindClass(identity)"
							:aria-pressed="identity.email === email"
							@click="choose(identity.email)">
							<span class="credits-avatar" :class="kindClass(identity)">
								<NcIconSvgWrapper v-if="identity.type === 'ASSOCIATED'" :path="mdiBriefcase" :size="16" />
								<template v-else>{{ letter(identity) }}</template>
							</span>
							<span class="profiles__text">
								<span class="profiles__email">{{ identity.email }}</span>
								<span class="profiles__kind">
									{{ identity.type === 'ASSOCIATED' ? 'Work · credits managed by org admin' : 'Personal · uses your certified signatures' }}
								</span>
							</span>
							<span v-if="identity.email === email" class="profiles__on">Active</span>
						</button>
					</li>
				</ul>
			</template>

			<template v-else>
				<p class="profiles-hint">
					Confirm it's you to work as <strong>{{ target }}</strong>.
				</p>
				<p v-if="step === 'starting'" class="profiles-wait">One moment…</p>
				<p v-if="problem" class="profiles-problem" role="alert">{{ problem }}</p>
				<button v-if="problem" type="button" class="profiles-back" @click="reset">Back to profiles</button>
			</template>
			</div>
		</NcDialog>

		<!-- SecurySign's frame on its own: it sizes itself (max 440 px wide) and brings its own Cancel. -->
		<NcModal v-if="switcherOpen && frameUrl" size="small" :no-close="true" label-id="gp-sidv-title">
			<iframe
				id="gp-sidv-title"
				ref="frame"
				class="sidv-frame"
				:class="{ 'sidv-frame--busy': step === 'saving' }"
				title="Secure Identity Verification"
				:src="frameUrl"
				allow="publickey-credentials-get *"
				:style="{ height: `${frameHeight}px`, width: `${frameWidth}px` }" />
		</NcModal>

		<CreditPurchaseFlow
			v-if="showPurchaseFlow"
			:product-code="DEFAULT_PRODUCT_CODE"
			payment-purpose="credit_purchase"
			:allow-quantity-selection="true"
			:presentation="purchasePresentation"
			@success="handlePurchaseSuccess"
			@close="showPurchaseFlow = false"
		/>
	</div>
</template>

<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import CreditPurchaseFlow from '@/components/Payments/CreditPurchaseFlow.vue'
import { useEntitlementStore } from '@/store/entitlement'
import { CREDIT_PURCHASE_PRESENTATION } from '@/constants/purchasePresentation'
import { useUserContextStore } from '@/store/userContext'
import { DEFAULT_PRODUCT_CODE } from '@/constants/product'
import type { PaymentPresentation } from '@/payment'
import { useEntitlementSync } from '@/composables/useEntitlementSync'
import { openSwitcher, setActiveProfile, switcherOpen, switchTarget, useRequesterIdentities } from '@/composables/useRequesterIdentities'
import { confirmProfileSwitch, startProfileSwitch, type RequesterEmailIdentity } from '@/services/requesterIdentity'
import { useFilesStore } from '@/store/files.js'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcModal from '@nextcloud/vue/components/NcModal'
import NcIconSvgWrapper from '@nextcloud/vue/components/NcIconSvgWrapper'
import { mdiBriefcase } from '@mdi/js'

const entitlementStore = useEntitlementStore()
const userContext = useUserContextStore()

// Keeps displayed entitlement state up to date through visibility-aware
// polling and event-bus updates. This is simply a UI synchronization mechanism
useEntitlementSync(DEFAULT_PRODUCT_CODE)

const filesStore = useFilesStore()
const { identities, activeIdentity, fetchIdentities } = useRequesterIdentities()

const showPurchaseFlow = ref(false)
const countClass = ref('')
const email = computed(() => activeIdentity.value?.email ?? userContext.emailAddress ?? '')
const hasProfiles = computed(() => identities.value.length > 1)
const other = computed(() => hasProfiles.value ? identities.value.find(identity => identity.email !== email.value) ?? null : null)
// Work mode signs without the person's credits (SigningCoverageService). Who pays
// instead is FIP-009 M3; until then nobody is billed (TD-005).
const isWork = computed(() => activeIdentity.value?.type === 'ASSOCIATED')

/** Work is purple with a briefcase, personal is Tendaworld green with the initial. */
const kindClass = (identity: RequesterEmailIdentity | null) => identity?.type === 'ASSOCIATED' ? 'is-work' : 'is-personal'
const letter = (identity: RequesterEmailIdentity) => identity.email.charAt(0).toUpperCase()

// Switching: SecurySign's identity check (SIDV) in a frame, then the server reads
// SecurySign's answer itself before it changes the profile.
const step = ref<'list' | 'starting' | 'frame' | 'saving' | 'error'>('list')
const target = ref('')
const frameUrl = ref('')
// The frame's own size, from SIDV_RESIZE; the spec's minimum until it reports.
const frameHeight = ref(480)
const frameWidth = ref(440)
const problem = ref('')
const frame = ref<HTMLIFrameElement | null>(null)

function reset() {
	step.value = 'list'
	frameUrl.value = ''
	problem.value = ''
}

function close(open: boolean) {
	if (open) return
	switcherOpen.value = false
	switchTarget.value = null
	reset()
}

/** People see only that the switch didn't happen; the server logs why. */
function fail() {
	const work = identities.value.find(identity => identity.email === target.value)?.type === 'ASSOCIATED'
	frameUrl.value = ''
	problem.value = `We couldn't switch you to your ${work ? 'work' : 'personal'} profile. Try again later.`
	step.value = 'error'
}

async function choose(address: string) {
	if (address === email.value) {
		close(false)
		return
	}
	target.value = address
	problem.value = ''
	step.value = 'starting'
	const started = await startProfileSwitch(address)
	if (!started) return fail()
	frameUrl.value = started.frameUrl
	step.value = 'frame'
}

async function onFrameMessage(event: MessageEvent) {
	if (!frameUrl.value || event.origin !== new URL(frameUrl.value).origin || event.source !== frame.value?.contentWindow) return
	const message = (event.data ?? {}) as { type?: string; height?: number; width?: number; signedIn?: boolean }
	if (message.type === 'SIDV_RESIZE' && typeof message.height === 'number') {
		frameHeight.value = Math.ceil(message.height)
		if (typeof message.width === 'number') frameWidth.value = Math.min(Math.ceil(message.width), window.innerWidth)
	} else if (message.type === 'SIDV_CANCEL') {
		reset()
	} else if (message.type === 'SIDV_RESULT') {
		if (!message.signedIn) return fail()
		step.value = 'saving'
		const confirmed = await confirmProfileSwitch()
		if (!confirmed) return fail()
		await switched(confirmed)
		close(false)
	}
}

async function switched(address: string) {
	setActiveProfile(address)
	// Each profile lists what it sent, plus every request from others. The server
	// files documents from before work addresses under the personal profile.
	filesStore.setRequesterIdentity(address)
	// getAllFiles skips while a load is in flight, as the page's first load is when this runs.
	if (filesStore.loading) await new Promise<void>(done => { const stop = watch(() => filesStore.loading, busy => { if (!busy) { stop(); done() } }) })
	await filesStore.updateAllFiles()
}

// The header's account menu opens the dialog straight on one profile's check.
watch(switcherOpen, (open) => {
	if (open && switchTarget.value) void choose(switchTarget.value)
})

const BRIEFCASE = `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="14" height="14" aria-hidden="true"><path fill="currentColor" d="${mdiBriefcase}"/></svg>`
const briefcaseUrl = (colour: string) => `url("data:image/svg+xml,${encodeURIComponent(BRIEFCASE.replace('currentColor', colour))}")`

// Nextcloud core's header: the active profile is the front avatar (a purple
// briefcase over core's picture in work mode), the other one peeks out behind
// it, and the account menu lists both. The state sits on <body>: core's header
// menu re-renders #user-menu's classes each time it opens, which wiped them.
watch([hasProfiles, other, activeIdentity], ([multi, second, current]) => {
	const body = document.body
	body.classList.toggle('gp-multi-profile', multi)
	body.classList.toggle('gp-active-work', multi && current?.type === 'ASSOCIATED')
	body.classList.toggle('gp-other-work', second?.type === 'ASSOCIATED')
	body.style.setProperty('--gp-other-letter', JSON.stringify(second && second.type !== 'ASSOCIATED' ? letter(second) : ''))
	body.style.setProperty('--gp-briefcase', briefcaseUrl('#6d28d9'))
	body.style.setProperty('--gp-briefcase-white', briefcaseUrl('#ffffff'))
	addPicker()
}, { immediate: true })

/** The profiles section in core's account menu, rebuilt whenever the menu opens. */
function addPicker() {
	const list = document.querySelector('#header-menu-user-menu .account-menu__list')
	if (!list || !hasProfiles.value) return
	list.querySelector('.gp-picker')?.remove()
	const section = document.createElement('li')
	section.className = 'gp-picker'
	section.innerHTML = '<p class="gp-picker__title">Profiles</p>'
	for (const identity of identities.value) {
		const work = identity.type === 'ASSOCIATED'
		const row = document.createElement('button')
		row.type = 'button'
		row.className = `gp-picker__row ${work ? 'is-work' : 'is-personal'}`
		row.setAttribute('aria-pressed', String(identity.email === email.value))
		const avatar = document.createElement('span')
		avatar.className = 'gp-picker__avatar'
		avatar.innerHTML = work ? BRIEFCASE : ''
		if (!work) avatar.textContent = letter(identity)
		const text = document.createElement('span')
		text.className = 'gp-picker__text'
		text.textContent = identity.email
		row.append(avatar, text)
		if (identity.email === email.value) {
			const on = document.createElement('span')
			on.className = 'gp-picker__on'
			on.textContent = 'Active'
			row.append(on)
		}
		row.addEventListener('click', () => {
			document.querySelector<HTMLElement>('#user-menu .header-menu__trigger')?.click()
			if (identity.email !== email.value) openSwitcher(identity.email)
		})
		section.append(row)
	}
	list.firstElementChild?.after(section)
}

const menuWatcher = new MutationObserver(() => {
	if (!document.querySelector('#header-menu-user-menu .gp-picker')) addPicker()
})

onMounted(() => {
	window.addEventListener('message', onFrameMessage)
	const menu = document.querySelector('#header #user-menu')
	if (menu) menuWatcher.observe(menu, { childList: true, subtree: true })
})

onBeforeUnmount(() => {
	window.removeEventListener('message', onFrameMessage)
	menuWatcher.disconnect()
})

const loading = entitlementStore.isLoading(DEFAULT_PRODUCT_CODE)
const entitlement = entitlementStore.getEntitlement(DEFAULT_PRODUCT_CODE)

const remainingUses = computed(() => entitlement.value?.remainingUses ?? 0)

const initial = computed(() => email.value.charAt(0).toUpperCase() || '?')

const purchasePresentation = CREDIT_PURCHASE_PRESENTATION

watch(remainingUses, () => {
	countClass.value = 'flip-out'
    setTimeout(() => {
		countClass.value = 'flip-in'
		requestAnimationFrame(() =>
			requestAnimationFrame(() => (countClass.value = ''))
		)
	}, 160)
})

async function handlePurchaseSuccess() {
	showPurchaseFlow.value = false
	await entitlementStore.refresh(DEFAULT_PRODUCT_CODE)
}

onMounted(async () => {
	await userContext.initialise()
	// The profile the server says the person works as also filters their documents.
	void fetchIdentities().then(() => { if (hasProfiles.value) { void switched(email.value) } })
	await entitlementStore.initialise(DEFAULT_PRODUCT_CODE)
})
</script>

<style scoped lang="scss">
.credits-row {
	margin: 16px 0;
	display: flex;
	align-items: center;
	gap: 10px;
	padding: 0 0 16px;
	border-bottom: 1px solid var(--color-border-dark);

	&:hover .credits-avatar {
		transform: scale(1.08);
	}
}

.credits-avatar {
	width: 32px;
	height: 32px;
	border-radius: 50%;
	background: #059669;
	color: #fff;
	font-size: 13px;
	font-weight: 500;
	display: flex;
	align-items: center;
	justify-content: center;
	flex-shrink: 0;
	user-select: none;
	transition: transform 200ms cubic-bezier(0.34, 1.56, 0.64, 1);
}

.credits-identity {
	display: flex;
	flex-direction: column;
	min-width: 0;
	flex: 1;

	&--standalone {
		justify-content: center;
	}
}

.credits-email {
	font-size: 13px;
	font-weight: 500;
	color: var(--color-main-text);
	white-space: nowrap;
	overflow: hidden;
	text-overflow: ellipsis;
	line-height: 1.3;
}

.credits-meta {
	display: flex;
	align-items: center;
	gap: 3px;
	font-size: 11px;
	color: var(--color-text-maxcontrast);
	line-height: 1.3;
	margin-top: 1px;
}

.credits-label {
	min-width: 0;
	overflow: hidden;
	text-overflow: ellipsis;
	white-space: nowrap;
	font-size: 11px;
	font-weight: 400;
	color: var(--color-text-maxcontrast);
}

.credits-count-wrap {
	display: inline-block;
	overflow: hidden;
	height: 1.3em;
	vertical-align: middle;
	flex-shrink: 0;
}

.credits-count {
	display: inline-block;
	font-weight: 700;
	color: var(--color-main-text);
	transition:
		transform 160ms cubic-bezier(0.4, 0, 0.2, 1),
		opacity 160ms ease;

	&.flip-out {
		transform: translateY(-100%);
		opacity: 0;
	}

	&.flip-in {
		transform: translateY(100%);
		opacity: 0;
	}
}

.buy-pill {
	display: inline-flex;
	align-items: center;
	padding: 5px 11px;
	background: rgba(5, 150, 105, 0.1);
	border: 1px solid rgba(5, 150, 105, 0.2);
	border-radius: 999px;
	color: #059669;
	font-size: 11px;
	font-weight: 500;
	cursor: pointer;
	flex-shrink: 0;
	outline: none;
	transition:
		background 160ms ease,
		border-color 160ms ease,
		transform 160ms cubic-bezier(0.34, 1.56, 0.64, 1),
		box-shadow 160ms ease;

	&:hover {
		background: rgba(5, 150, 105, 0.16);
		border-color: rgba(5, 150, 105, 0.35);
		transform: translateY(-1px);
		box-shadow: 0 2px 8px rgba(5, 150, 105, 0.15);
	}

	&:active {
		transform: scale(0.96);
		box-shadow: none;
		background: rgba(5, 150, 105, 0.22);
	}

	&:focus-visible {
		box-shadow: 0 0 0 2px rgba(5, 150, 105, 0.4);
	}

	&:disabled {
		opacity: 0.4;
		cursor: default;
		pointer-events: none;
	}
}

.credits-profile {
	all: unset;
	display: flex;
	align-items: center;
	gap: 10px;
	flex: 1;
	min-width: 0;
	padding: 4px;
	margin: -4px;
	border-radius: 10px;
	cursor: pointer;
	transition: background 160ms ease;

	&:hover:not(:disabled) {
		background: rgba(5, 150, 105, 0.08);
	}

	&:focus-visible {
		box-shadow: 0 0 0 2px rgba(5, 150, 105, 0.4);
	}

	&:disabled {
		cursor: default;
	}
}

.credits-stack {
	position: relative;
	display: inline-flex;
	flex-shrink: 0;
}

// The other profile peeks out behind the active one.
.credits-avatar--behind {
	position: absolute;
	inset-inline-start: -11px;
	top: -3px;
	width: 24px;
	height: 24px;
	font-size: 10px;
	background: #a7d8c4;
	color: #065f46;
	box-shadow: 0 0 0 2px var(--color-main-background);
}

.credits-stack .credits-avatar:not(.credits-avatar--behind) {
	position: relative;
	box-shadow: 0 0 0 2px var(--color-main-background);
}

.credits-active-dot {
	position: absolute;
	top: -1px;
	inset-inline-end: -1px;
	width: 9px;
	height: 9px;
	border-radius: 50%;
	background: #00c853;
	box-shadow: 0 0 0 2px var(--color-main-background);
}

.profiles-hint {
	margin: 0 0 16px;
	line-height: 1.5;
	color: var(--color-text-maxcontrast);
	font-size: 13px;
}

.profiles {
	display: flex;
	flex-direction: column;
	gap: 10px;
	margin: 0;
	padding: 0;
	list-style: none;
}

.profiles__row {
	all: unset;
	box-sizing: border-box;
	display: flex;
	align-items: center;
	gap: 12px;
	width: 100%;
	padding: 14px 16px;
	border: 1px solid var(--color-border);
	border-radius: 16px;
	cursor: pointer;
	transition: border-color 160ms ease, background 160ms ease;

	&:hover {
		border-color: rgba(5, 150, 105, 0.35);
	}

	&[aria-pressed='true'] {
		border-color: #059669;
		background: rgba(5, 150, 105, 0.06);
	}

	&:focus-visible {
		box-shadow: 0 0 0 2px rgba(5, 150, 105, 0.4);
	}
}

.profiles__text {
	display: flex;
	flex-direction: column;
	min-width: 0;
	flex: 1;
}

.profiles__email {
	font-size: 14px;
	font-weight: 500;
	overflow: hidden;
	text-overflow: ellipsis;
	white-space: nowrap;
}

.profiles__kind {
	font-size: 12px;
	color: var(--color-text-maxcontrast);
}

.profiles__on {
	font-size: 11px;
	font-weight: 600;
}

// Work is purple with a briefcase; personal is Tendaworld green.
.credits-avatar.is-personal { background: #00c853; }

.credits-avatar.is-work { background: #7c3aed; }

.credits-avatar--behind.is-personal { background: #c8f5da; color: #00703a; }

.credits-avatar--behind.is-work { background: #ede9fe; color: #6d28d9; }

.credits-label--work { color: #6d28d9; font-weight: 500; }

.profiles__row.is-personal {
	&:hover { border-color: rgba(0, 200, 83, 0.45) !important; }
	&[aria-pressed='true'] { border-color: #00c853; background: rgba(0, 200, 83, 0.07); }
	.profiles__on { color: #00a344; }
}

.profiles__row.is-work {
	&:hover { border-color: rgba(124, 58, 237, 0.45); }
	&[aria-pressed='true'] { border-color: #7c3aed; background: #f5f3ff; }
	&:focus-visible { box-shadow: 0 0 0 2px rgba(124, 58, 237, 0.4); }
	.profiles__kind, .profiles__on { color: #6d28d9; }
}

.profiles-wait {
	margin: 8px 0;
	color: var(--color-text-maxcontrast);
	font-size: 13px;
}

.sidv-frame {
	display: block;
	max-width: 100vw;
	border: 0;

	&--busy { opacity: 0.4; pointer-events: none; }
}

.profiles-problem {
	margin: 12px 0 0;
	padding: 14px 16px;
	border-radius: 14px;
	background: var(--color-error-light, #fdecea);
	color: var(--color-error-text, #b3261e);
	font-size: 13px;
	line-height: 1.45;
}

.profiles-back {
	all: unset;
	box-sizing: border-box;
	display: inline-flex;
	align-items: center;
	margin-top: 16px;
	padding: 10px 20px;
	border-radius: 999px;
	border: 1px solid rgba(0, 200, 83, 0.35);
	background: rgba(0, 200, 83, 0.08);
	color: #00873a;
	font-size: 13px;
	font-weight: 600;
	cursor: pointer;
	transition: background 160ms ease, transform 160ms ease;

	&:hover { background: rgba(0, 200, 83, 0.16); }
	&:active { transform: scale(0.97); }
	&:focus-visible { box-shadow: 0 0 0 3px rgba(0, 200, 83, 0.35); }
}

// Core styles every button's hover and focus grey and black; rows keep their own tint.
.profiles .profiles__row {
	outline: none !important;

	&.is-personal:hover, &.is-personal:focus-visible { background: rgba(0, 200, 83, 0.06); border-color: rgba(0, 200, 83, 0.45) !important; }
	&.is-work:hover, &.is-work:focus-visible { background: #f5f3ff; border-color: rgba(124, 58, 237, 0.45) !important; }
	&.is-personal:focus-visible { box-shadow: 0 0 0 3px rgba(0, 200, 83, 0.3); }
	&.is-work:focus-visible { box-shadow: 0 0 0 3px rgba(124, 58, 237, 0.3); }
}

// More room than core's dialog gives, so it doesn't read as stock Nextcloud.
.profiles-body {
	padding: 4px 8px 16px;
}

</style>

<style lang="scss">
// The modal around SecurySign's frame is exactly the frame: no padding, no width of its own.
.modal-container:has(.sidv-frame) {
	width: auto !important;
	max-width: 100vw;
	padding: 0 !important;
	border-radius: 16px;
	overflow: hidden;
}

// Nextcloud core's header avatar: the other profile stacked behind, a green dot on the active one.
body.gp-multi-profile #header #user-menu {
	position: relative;

	&::before {
		content: var(--gp-other-letter, '');
		position: absolute;
		top: 50%;
		inset-inline-start: -2px;
		transform: translateY(-62%);
		width: 22px;
		height: 22px;
		border-radius: 50%;
		background: #c8f5da;
		color: #00703a;
		font-size: 10px;
		font-weight: 600;
		line-height: 22px;
		text-align: center;
		box-shadow: 0 0 0 2px #fff;
		pointer-events: none;
	}

	.header-menu__trigger {
		position: relative;
		z-index: 1;
	}

	&::after {
		content: '';
		position: absolute;
		// On the avatar's top-right corner: core draws a 32 px avatar 9 px in from a 50 px trigger.
		top: 7px;
		inset-inline-end: 7px;
		z-index: 2;
		width: 9px;
		height: 9px;
		border-radius: 50%;
		background: #00c853;
		box-shadow: 0 0 0 2px #fff;
		pointer-events: none;
	}
}

body.gp-multi-profile.gp-other-work #header #user-menu::before {
	background: #ede9fe var(--gp-briefcase) center / 12px no-repeat;
}

// Work mode: the front avatar is the work profile, as on the sidebar card.
body.gp-active-work #header #user-menu .account-menu__avatar {
	background: #7c3aed var(--gp-briefcase-white) center / 16px no-repeat !important;

	img,
	.avatardiv__initials-wrapper {
		visibility: hidden;
	}
}

// The profiles section inside core's account menu.
#header-menu-user-menu .gp-picker {
	display: flex;
	flex-direction: column;
	gap: 2px;
	padding: 6px 4px 8px;
	margin-bottom: 4px;
	border-bottom: 1px solid var(--color-border);

	.gp-picker__title {
		margin: 0 8px 4px;
		font-size: 11px;
		font-weight: 600;
		text-transform: uppercase;
		letter-spacing: 0.04em;
		color: var(--color-text-maxcontrast);
	}

	.gp-picker__row {
		all: unset;
		box-sizing: border-box;
		display: flex;
		align-items: center;
		gap: 10px;
		width: 100%;
		padding: 6px 8px;
		border-radius: var(--border-radius-large, 10px);
		cursor: pointer;
		font-size: 13px;

		&:hover { background: var(--color-background-hover); }
		&:focus-visible { box-shadow: 0 0 0 2px var(--color-primary-element); }
		&[aria-pressed='true'] { cursor: default; }
	}

	.gp-picker__avatar {
		width: 24px;
		height: 24px;
		border-radius: 50%;
		flex-shrink: 0;
		display: flex;
		align-items: center;
		justify-content: center;
		font-size: 11px;
		font-weight: 600;
		color: #fff;
	}

	.is-personal .gp-picker__avatar { background: #00c853; }
	.is-work .gp-picker__avatar { background: #7c3aed; }
	.is-work[aria-pressed='true'] { background: #f5f3ff; }
	.is-personal[aria-pressed='true'] { background: rgba(0, 200, 83, 0.07); }

	.gp-picker__text {
		flex: 1;
		min-width: 0;
		overflow: hidden;
		text-overflow: ellipsis;
		white-space: nowrap;
	}

	.gp-picker__on {
		font-size: 11px;
		font-weight: 600;
	}

	.is-personal .gp-picker__on { color: #00a344; }
	.is-work .gp-picker__on { color: #6d28d9; }
}
</style>
