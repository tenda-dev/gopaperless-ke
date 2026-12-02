<template>
	<div class="workflow-request-signature-tab" :aria-busy="isDetailLoading">
		<!-- ========================================= -->
		<!-- LOADING DETAIL (not animated out: it must never coexist with the body) -->
		<!-- ========================================= -->
		<div
			v-if="isDetailLoading"
			class="workflow-detail-loading"
			role="status"
			aria-live="polite">
			<NcLoadingIcon :size="20" />
			<span>{{ t('libresign', 'Loading document details...') }}</span>
		</div>

		<!-- ========================================= -->
		<!-- DETAIL FAILED: error + Retry only, no partial workflow -->
		<!-- ========================================= -->
		<Transition name="gp-reveal">
			<div
				v-if="hasDetailFailed"
				class="workflow-detail-error">
				<NcNoteCard type="error">
					{{ t('libresign', 'Document details could not be loaded.') }}
				</NcNoteCard>
				<NcButton variant="secondary" @click="retryDetail">
					{{ t('libresign', 'Retry') }}
				</NcButton>
			</div>
		</Transition>

		<!-- ========================================= -->
		<!-- DETAIL BODY: everything that depends on loaded details.
		     One wrapper so the reveal covers the whole cluster; children keep
		     their original order and their own conditions. -->
		<!-- ========================================= -->
		<Transition name="gp-reveal">
			<div v-if="isDetailReady" class="workflow-detail-body">
				<!-- HEADER -->
				<WorkflowHeaderCard
					v-if="!state.signers.value?.length"
					:file="state.file.value"
					:state="state.snapshot.value"
					:can-validate="state.canValidate.value"
					@open-file="openFile"
					@manage-files="openManageFiles"
					@validate-file="validationFile" />

				<!-- STEPPER -->
				<WorkflowStepper
					:steps="state.steps.value"
					:motion-key="currentFileId" />

				<!-- WARNINGS -->
				<div
					v-if="hasWarnings"
					class="workflow-warning-stack">
					<NcNoteCard
						v-if="state.showDocMdpWarning.value"
						type="warning">
						{{ t('libresign', 'This document has been certified with no changes allowed. You cannot add more signers to this document.') }}
					</NcNoteCard>

					<NcNoteCard
						v-if="state.isOriginalFileDeleted.value"
						type="warning">
						{{ t('libresign', 'The original file was deleted. You can no longer add signers or open it.') }}
					</NcNoteCard>

					<NcNoteCard
						v-if="state.hasSignersWithDisabledMethods.value"
						type="warning">
						{{ t('libresign', 'Some signers use identification methods that have been disabled. Please remove or update them before requesting signatures.') }}
					</NcNoteCard>
				</div>

				<!-- REQUESTER IDENTITY: only shown while the document is still a draft -->
				<div
					v-if="isDraft && requesterIdentityOptions.length > 1"
					class="workflow-requester-identity">
					<label for="workflow-requester-identity">{{ t('libresign', 'Request signatures as') }}</label>
					<NcSelect
						id="workflow-requester-identity"
						:model-value="selectedRequesterIdentity"
						:options="requesterIdentityOptions"
						label="email"
						:reduce="(option) => option.email"
						:clearable="false"
						@update:model-value="selectedRequesterIdentity = String($event)" />
					<p class="workflow-requester-identity__hint">
						{{ t('libresign', 'This identity will be recorded for this signing request.') }}
					</p>
				</div>


				<!-- SIGNERS -->
				<WorkflowSigners
					v-if="state.signers.value.length > 0"
					:can-manage-signers="canManageSigners"
					:signers="state.signers.value"
					:event="state.isOriginalFileDeleted.value ? '' : 'libresign:edit-signer'"
					:pending-actions="pendingSignerActions"
					:request-busy="isDeleteBlocked"
					:request-loading="hasLoading"
					:motion-key="currentFileId"
					@add-signer="addSigner"
					@edit-signer="editSigner"
					@delete-signer="deleteSigner"
					@request-signature="requestSignatureForSigner"
					@send-reminder="sendNotify"
					@send-whatsapp="sendWhatsApp"
					@toggle-sign-order="onPreserveOrderChange"
					@signing-order-changed="debouncedSave"
					@customize-message="customizeMessage" />

				<!-- Animates only when signature fields are introduced after the body mounts.
				Without `appear`, the initial body reveal remains the only animation. -->
				<Transition name="gp-reveal">
					<WorkflowSignatureSetup
						v-if="canManageSigners && state.hasSignaturePositions.value"
						:file="state.file.value"
						:is-loading="isRequestBusy"
						@edit-positions="save" />
				</Transition>

				<!-- SIGNING PROGRESS -->
				<SigningProgress
					v-if="state.showSigningProgress.value"
					:status="signingProgressStatus ?? FILE_STATUS.SIGNING_IN_PROGRESS"
					:status-text="signingProgressStatusText"
					:progress="signingProgress ?? undefined"
					:is-loading="hasLoading" />

				<!-- FILE ACTIONS -->
				<WorkflowFileActions
					:file="state.file.value"
					:is-envelope="state.isEnvelope.value"
					:can-validate="state.canValidate.value"
					@open-file="openFile"
					@manage-files="openManageFiles"
					@validate-file="validationFile" />

				<!-- PRIMARY ACTION -->
				<WorkflowActions
					:workflow="state.snapshot.value"
					:loading="isRequestBusy"
					:motion-key="currentFileId"
					@add-signer="addSigner"
					@setup-positions="save"
					@request-signatures="request"
					@sign-document="sign"
					@view-progress="validationFile"
					@secondary-action="showOrderDiagram = true" />
			</div>
		</Transition>

		<!-- ========================================= -->
		<!-- VISIBLE ELEMENTS (signature field editor) -->
		<!-- ========================================= -->
		<VisibleElements />

		<!-- ========================================= -->
		<!-- MODAL (iframe: sign / validate) -->
		<!-- ========================================= -->
		<NcModal
			v-if="modalSrc"
			size="full"
			:name="fileName"
			:close-button-contained="false"
			:close-button-outside="true"
			@close="closeModal">
			<iframe
				:src="modalSrc"
				class="workflow-iframe" />
		</NcModal>

		<!-- ========================================= -->
		<!-- DIALOG: identify / add signer -->
		<!-- ========================================= -->
		<NcDialog
			v-if="filesStore.identifyingSigner"
			id="request-signature-identify-signer"
			:size="size"
			:name="modalTitle"
			@closing="filesStore.disableIdentifySigner()">

			<NcNoteCard
				v-if="noEnabledMethods"
				type="warning">
				{{ t('libresign', 'No identification methods are enabled. Enable them in Administration settings.') }}
			</NcNoteCard>

			<IdentifySigner
				v-else
				:signer-to-edit="signerToEdit"
				:placeholder="searchPlaceholder"
				:method="searchMethod"
				:methods="methods"
				:disabled="isSignerMethodDisabled" />
		</NcDialog>

		<!-- ========================================= -->
		<!-- DIALOG: confirm bulk request -->
		<!-- ========================================= -->
		<NcDialog
			v-if="showConfirmRequest"
			:name="t('libresign', 'Confirm')"
			:message="t('libresign', 'Send signature request?')"
			@closing="showConfirmRequest = false">
			<template #actions>
				<NcButton @click="showConfirmRequest = false">
					{{ t('libresign', 'Cancel') }}
				</NcButton>

				<NcButton
					variant="primary"
					:disabled="isRequestBusy || requesterIdentitiesLoading"
					@click="confirmRequest">
					<template #icon>
						<NcLoadingIcon v-if="isRequestBusy" :size="20" />
						<NcIconSvgWrapper v-else :path="mdiSend" :size="20" />
					</template>
					{{ t('libresign', 'Send') }}
				</NcButton>
			</template>
		</NcDialog>

		<!-- ========================================= -->
		<!-- DIALOG: confirm per-signer request -->
		<!-- ========================================= -->
		<NcDialog
			v-if="showConfirmRequestSigner"
			:name="t('libresign', 'Confirm')"
			:message="t('libresign', 'Send signature request?')"
			@closing="showConfirmRequestSigner = false; selectedSigner = null">
			<template #actions>
				<NcButton @click="showConfirmRequestSigner = false; selectedSigner = null">
					{{ t('libresign', 'Cancel') }}
				</NcButton>

				<NcButton
					variant="primary"
					:disabled="isRequestBusy"
					@click="confirmRequestSigner">
					<template #icon>
						<NcLoadingIcon v-if="isRequestBusy" :size="20" />
						<NcIconSvgWrapper v-else :path="mdiSend" :size="20" />
					</template>
					{{ t('libresign', 'Send') }}
				</NcButton>
			</template>
		</NcDialog>

		<!-- ========================================= -->
		<!-- DIALOG: signing order diagram -->
		<!-- ========================================= -->
		<NcDialog
			v-if="showOrderDiagram"
			:name="t('libresign', 'Signing order diagram')"
			size="large"
			@closing="showOrderDiagram = false">
			<SigningOrderDiagram
				:signers="signingOrderDiagramSigners"
				:sender-name="currentUserDisplayName" />

			<template #actions>
				<NcButton @click="showOrderDiagram = false">
					{{ t('libresign', 'Close') }}
				</NcButton>
			</template>
		</NcDialog>

		<!-- ========================================= -->
		<!-- ENVELOPE FILES LIST -->
		<!-- ========================================= -->
		<EnvelopeFilesList
			:open="showEnvelopeFilesDialog"
			@close="showEnvelopeFilesDialog = false" />
	</div>
</template>

<script setup lang="ts">
import { computed, defineAsyncComponent, onMounted, ref } from 'vue'

import { loadState } from '@nextcloud/initial-state'
import { t } from '@nextcloud/l10n'
import { mdiSend } from '@mdi/js'

// ── Nextcloud Vue components ─────────────────────────────────────────────────
import NcButton        from '@nextcloud/vue/components/NcButton'
import NcDialog        from '@nextcloud/vue/components/NcDialog'
import NcIconSvgWrapper from '@nextcloud/vue/components/NcIconSvgWrapper'
import NcLoadingIcon   from '@nextcloud/vue/components/NcLoadingIcon'
import NcModal         from '@nextcloud/vue/components/NcModal'
import NcNoteCard      from '@nextcloud/vue/components/NcNoteCard'
import NcSelect         from '@nextcloud/vue/components/NcSelect'

// ── Sub-components ───────────────────────────────────────────────────────────
import EnvelopeFilesList  from '../EnvelopeFilesList.vue'
import IdentifySigner     from '../../Request/IdentifySigner.vue'
import SigningOrderDiagram from '../../SigningOrder/SigningOrderDiagram.vue'
import SigningProgress     from '../../RequestSigningProgress.vue'
import WorkflowSignatureSetup from './WorkflowSignatureSetup.vue'

// ── New workflow UI components ───────────────────────────────────────────────
import WorkflowActions    from './WorkflowActions.vue'
import WorkflowFileActions from './WorkflowFileActions.vue'
import WorkflowHeaderCard from './WorkflowHeader.vue'
import WorkflowSigners    from './WorkflowSigners.vue'
import WorkflowStepper    from './WorkflowStepper.vue'

// ── Composables / stores ─────────────────────────────────────────────────────
import { useWorkflowController } from '../../../composables/useWorkflowController'
import { useFilesStore }         from '../../../store/files'
import { fetchRequesterIdentities, type RequesterEmailIdentity } from '../../../services/requesterIdentity'
import { FILE_STATUS }           from '../../../constants'

// ────────────────────────────────────────────────────────────────────────────

defineOptions({ name: 'WorkflowRequestSignatureTab' })

const props = withDefaults(defineProps<{
	useModal?: boolean
}>(), {
	useModal: false,
})

const requesterIdentityOptions = ref<RequesterEmailIdentity[]>([])
const selectedRequesterIdentity = ref<string | null>(null)
const requesterIdentitiesLoading = ref(true)

/* ── Controller (owns all side-effects, exposes state proxy) ─────────────────
 *
 * We destructure every ref / computed we need in the template so the
 * template stays readable and doesn't reach into nested objects.
 * ─────────────────────────────────────────────────────────────────────────── */
const {
	// state proxy
	state,

	// local UI refs
	hasLoading,
	pendingSignerActions,
	isRequestBusy,
	isDeleteBlocked,
	signerToEdit,
	modalSrc,
	methods,
	showConfirmRequest,
	showConfirmRequestSigner,
	selectedSigner,
	preserveOrder,
	showOrderDiagram,
	showEnvelopeFilesDialog,
	signingProgress,
	signingProgressStatus,
	signingProgressStatusText,

	// controller-only computeds
	currentUserDisplayName,
	size,
	modalTitle,
	fileName,
	enabledMethods,
	isSignerMethodDisabled,
	signingOrderDiagramSigners,
	canManageSigners,

	// actions
	addSigner,
	editSigner,
	customizeMessage,
	onPreserveOrderChange,
	updateSigningOrder,
	confirmSigningOrder,
	save,
	request,
	confirmRequest,
	sign,
	validationFile,
	openFile,
	openManageFiles,
	sendNotify,
	sendWhatsApp,
	deleteSigner,
	requestSignatureForSigner,
	confirmRequestSigner,
	closeModal,
	ensureCurrentFileDetail,

	// helpers
	debouncedSave,
} = useWorkflowController({ useModal: props.useModal, requestedAs: selectedRequesterIdentity })

const isDraft = computed(() => state.file.value?.status === FILE_STATUS.DRAFT)

onMounted(async () => {
	try {
		const identities = await fetchRequesterIdentities()
		requesterIdentityOptions.value = identities
		selectedRequesterIdentity.value = identities.find(identity => identity.type === 'PRIMARY')?.email
			?? identities[0]?.email
	} catch (error) {
		// Identity loading is optional for existing workflows; the backend remains
		// authoritative and the request can continue without requestedAs.
		console.warn('Failed to load requester identities', error)
	} finally {
		requesterIdentitiesLoading.value = false
	}
})

/* ── Store (needed for deleteSigner and identifyingSigner) ───────────────────
 *
 * The controller wraps everything else; these two usages are the only direct
 * store accesses required in the template.
 * ─────────────────────────────────────────────────────────────────────────── */
const filesStore = useFilesStore()

/* ── Signature positions editor (feature-flagged) ────────────────────────────
 *
 * VisibleElementsNext is opt-in via the visible_elements_next_enabled app
 * config flag (default false). The legacy editor remains the default.
 * ─────────────────────────────────────────────────────────────────────────── */
const visibleElementsNextEnabled = (
	loadState('libresign', 'config', {}) as { visible_elements_next_enabled?: boolean }
).visible_elements_next_enabled === true

const VisibleElements = visibleElementsNextEnabled
	? defineAsyncComponent(() => import('../../Request/VisibleElementsNext/VisibleElementsNext.vue'))
	: defineAsyncComponent(() => import('../../Request/VisibleElements.vue'))

/* Document-detail presentation
 *
 * Presentation reflects store state only; fetching, deduplication and caching
 * remain owned by the files store.
 *
 * Every persisted document without loaded details requires detail data.
 * Do not use state.shouldLoadDetail here: list payloads contain `signers: []`,
 * which the store normalises into a zero signers count. This makes the
 * workflow appear to have no signers until the detail request resolves,
 * causing shouldLoadDetail to remain false during the initial load.
 * */
const currentFileId = computed(() => state.file.value?.id)

const isDetailRequired = computed(() =>
	typeof currentFileId.value === 'number'
	&& currentFileId.value > 0
	&& !state.isCurrentFileDetailed.value,
)

const isDetailLoading = computed(() =>
	isDetailRequired.value
	&& filesStore.isLoadingDetail(currentFileId.value as number),
)

const hasDetailFailed = computed(() =>
	isDetailRequired.value && !isDetailLoading.value,
)

const isDetailReady = computed(() => !isDetailRequired.value)

/** Same forced path the controller already uses; the store dedups against an in-flight request. */
function retryDetail(): void {
	void ensureCurrentFileDetail(true)
}

/* ── Derived template helpers ─────────────────────────────────────────────── */

const hasWarnings = computed(() =>
	state.showDocMdpWarning.value
	|| state.isOriginalFileDeleted.value
	|| state.hasSignersWithDisabledMethods.value,
)

/**
 * PR#3 unified signer search dispatches to the backend using method='all'.
 * The backend then returns results only for the identification methods that
 * are enabled in Administration → LibreSign → Identification factors.
 */
const searchMethod = computed(() => enabledMethods.value.length > 0 ? 'all' : '')

const enabledMethodNames = computed(() => enabledMethods.value.map((m) => m.friendly_name || m.name))

const searchPlaceholder = computed(() => {
	if (enabledMethodNames.value.length === 0) {
		return t('libresign', 'Search signer')
	}
	return t('libresign', 'Search signer by {methods}', {
		methods: enabledMethodNames.value.join(', '),
	})
})

const noEnabledMethods = computed(() => enabledMethods.value.length === 0)
</script>

<style lang="scss" scoped>
.workflow-requester-identity {
	display: flex;
	flex-direction: column;
	gap: 8px;
	margin: 12px 0;

	&__hint {
		margin: 0;
		color: var(--color-text-maxcontrast);
		font-size: 0.9em;
	}
}

.workflow-request-signature-tab {
   /*
	* Shared motion tokens for this tab and its child components. The reduced-
	* motion override below disables token-driven transitions throughout the
	* component tree. Keyframe animations are not covered because the animation
	* property does not inherit; they must define their own reduced-motion rules.
	*/
	--gp-motion-fast: 120ms;
	--gp-motion-base: 180ms;
	--gp-motion-slow: 260ms;
	--gp-ease: cubic-bezier(0.2, 0, 0, 1);

	display: flex;
	flex-direction: column;
	gap: 24px;
}

@media (prefers-reduced-motion: reduce) {
	.workflow-request-signature-tab {
		--gp-motion-fast: 0.001ms;
		--gp-motion-base: 0.001ms;
		--gp-motion-slow: 0.001ms;
	}
}

/* Preserves the spacing of the tab's original direct children. */
.workflow-detail-body {
	display: flex;
	flex-direction: column;
	gap: 24px;
}

/*
 * Reveal incoming content only. Removing outgoing content immediately avoids
 * overlapping it with the loader or error state that replaces it.
 */
.gp-reveal-enter-active {
	transition:
		opacity var(--gp-motion-base) var(--gp-ease),
		transform var(--gp-motion-base) var(--gp-ease);
}

.gp-reveal-enter-from {
	opacity: 0;
	transform: translateY(4px);
}

/*
 * Vue retains leaving elements briefly even without a leave transition.
 * Hide them immediately to prevent a transient overlap with the replacement.
 */
.gp-reveal-leave-active {
	display: none;
}

/*
 * Leave a small scroll clearance after the final action and account for
 * the device's bottom safe area. The previous 100px padding compensated
 * for the mobile sidebar's content-driven sizing, which prevented internal
 * scrolling. With that fixed in RightSidebar.vue, only modest clearance
 * is needed.
 */
@media (max-width: 512px) {
	.workflow-request-signature-tab {
		padding-bottom: calc(24px + env(safe-area-inset-bottom, 0px));
	}
}

.workflow-detail-loading {
	display: flex;
	align-items: center;
	gap: 10px;
	padding: 12px 14px;
	border: 1px solid var(--color-border);
	border-radius: 14px;
	font-size: 13px;
	color: var(--color-text-maxcontrast);
}

.workflow-detail-error {
	display: flex;
	flex-direction: column;
	align-items: flex-start;
	gap: 8px;
}

.workflow-detail-loading {
	display: flex;
	align-items: center;
	gap: 10px;
	padding: 12px 14px;
	border: 1px solid var(--color-border);
	border-radius: 14px;
	font-size: 13px;
	color: var(--color-text-maxcontrast);
}

.workflow-detail-error {
	display: flex;
	flex-direction: column;
	align-items: flex-start;
	gap: 8px;
}

.workflow-warning-stack {
	display: flex;
	flex-direction: column;
	gap: 8px;
}

.workflow-iframe {
	width: 100%;
	height: 100%;
	border: none;
}

/* ── Identify-signer dialog overrides (matches legacy) ───────────────────── */
#request-signature-identify-signer {
	:deep(.app-sidebar-header) {
		display: none;
	}

	:deep(aside) {
		border-left: unset;
	}

	:deep(.app-sidebar__close) {
		display: none;
	}

	:deep(.app-sidebar__tab) {
		box-sizing: border-box;
	}

	@media (min-width: 513px) {
		:deep(#app-sidebar-vue) {
			width: unset;
		}
	}
}
</style>
