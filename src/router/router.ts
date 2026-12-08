/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { createRouter, createWebHistory, type Router, type RouteRecordRaw } from 'vue-router'

import { loadState } from '@nextcloud/initial-state'
import { t } from '@nextcloud/l10n'
import { getRootUrl, generateUrl } from '@nextcloud/router'

import { initialActionCode } from '../helpers/ActionMapping'
import { isExternal } from '../helpers/isExternal'
import { selectAction } from '../helpers/SelectAction'
import { DPO_PAYMENT_RETURN_PARAMS } from '../payment/constants'

/**
 * Generate Vue Router base url
 */
function generateWebBasePath(): string {
	// if index.php is in the url AND we got this far, then it's working:
	// let's keep using index.php in the url
	const webRootWithIndexPHP = getRootUrl() + '/index.php'
	const doesURLContainIndexPHP = window.location.pathname.startsWith(webRootWithIndexPHP)
	return generateUrl('/apps/libresign', {}, {
		noRewrite: doesURLContainIndexPHP,
	})
}

const routes: RouteRecordRaw[] = [
	// public
	{
		// Anonymous marketing/upload landing. Named with the `External`
		// suffix so router.beforeEach renders it directly instead of
		// redirecting to a non-existent `PublicUploadExternal` variant
		// (isExternal() flags every /p/ path as external).
		path: '/p/upload',
		name: 'PublicUploadExternal',
		meta: {
			hideLeftSidebar: true,
		},
		component: () => import('../views/PublicUpload.vue'),
	},
	{
		// Canonical anonymous document-preparation workflow. The `External` suffix
		// ensures router.beforeEach handles this component correctly for /p/ routes.
		// Production access remains gated by PageController::publicWorkflow.
		path: '/p/workflow',
		name: 'PublicWorkflowExternal',
		meta: {
			hideLeftSidebar: true,
		},
		component: () => import('../components/PublicWorkflow/PublicWorkflowCurrentShell.vue'),
	},
	{
		// Preserves the previous anonymous document-preparation workspace at /p/workflow-next.
		// The route remains subject to the same server-side feature flag as /p/workflow.
		path: '/p/workflow-next',
		name: 'PublicWorkflowNextExternal',
		meta: {
			hideLeftSidebar: true,
		},
		component: () => import('../components/PublicWorkflow/PublicWorkflowNextShell.vue'),
	},
	{
		// A referral link. Opening it records nothing; the page asks the visitor
		// to confirm. The External suffix keeps /p/ routes out of the redirect.
		path: '/p/ref/:token',
		name: 'ReferralLandingExternal',
		meta: {
			hideLeftSidebar: true,
		},
		component: () => import('../views/Referral/ReferralLanding.vue'),
	},
	{
		// The Terms of Use and the Data Protection Policy, in the landing's look.
		path: '/p/:document(terms|privacy)',
		name: 'LegalExternal',
		meta: {
			hideLeftSidebar: true,
		},
		component: () => import('../views/PublicUpload.vue'),
		props: true,
	},
	{
		path: '/p/sign/:uuid',
		redirect: (to) => {
			const action = selectAction(loadState('libresign', 'action', 0), to, { path: '/' })
			if (action) {
				return {
					name: action,
					params: to.params as Record<string, string>,
				}
			}
			return {
				name: 'SignPDFExternal',
				params: to.params as Record<string, string>,
			}
		},
	},
	{
		path: '/p/sign/:uuid/pdf',
		name: 'SignPDFExternal',
		component: () => import('../views/SignPDF/SignPDF.vue'),
		props: true,
	},
	{
		path: '/p/sign/:uuid/sign-in',
		name: 'CreateAccountExternal',
		component: () => import('../views/CreateAccount.vue'),
		props: true,
	},
	{
		path: '/p/error',
		name: 'DefaultPageErrorExternal',
		component: () => import('../views/DefaultPageError.vue'),
		props: true,
	},
	{
		path: '/p/sign/:uuid/renew/email',
		name: 'RenewEmailExternal',
		component: () => import('../views/RenewEmail.vue'),
	},
	{
		path: '/p/validation/:uuid',
		name: 'ValidationFileExternal',
		component: () => import('../views/Validation.vue'),
		props: true,
	},
	{
		path: '/validation/:uuid',
		name: 'ValidationFileShortUrl',
		component: () => import('../views/Validation.vue'),
		props: true,
	},
	{
		path: '/p/incomplete',
		name: 'IncompleteExternal',
		meta: {
			hideLeftSidebar: true,
		},
		beforeEnter: (to, from, next) => {
			const action = selectAction(loadState('libresign', 'action', 0), to, from)
			if (action) {
				if (to.name !== 'IncompleteExternal') {
					next({
						name: action,
						params: to.params as Record<string, string>,
					})
					return
				}
			}
			next()
		},
		component: () => import('../views/IncompleteCertification.vue'),
	},

	// internal pages
	{
		path: '/f/',
		redirect: () => {
			const canRequestSign = loadState('libresign', 'can_request_sign', false)
			return { name: canRequestSign ? 'requestFiles' : 'fileslist' }
		},
	},
	{
		path: '/',
		redirect: () => {
			const canRequestSign = loadState('libresign', 'can_request_sign', false)
			return { name: canRequestSign ? 'requestFiles' : 'fileslist' }
		},
	},
	{
		path: '/f/incomplete',
		name: 'Incomplete',
		meta: {
			hideLeftSidebar: true,
		},
		beforeEnter: (to, from, next) => {
			const action = selectAction(loadState('libresign', 'action', 0), to, from)
			if (action) {
				if (to.name !== 'Incomplete') {
					next({
						name: action,
						params: to.params as Record<string, string>,
					})
					return
				}
			}
			next()
		},
		component: () => import('../views/IncompleteCertification.vue'),
	},
	{
		path: '/f/validation',
		name: 'validation',
		component: () => import('../views/Validation.vue'),
	},
	{
		path: '/f/validation/:uuid',
		name: 'ValidationFile',
		component: () => import('../views/Validation.vue'),
		props: true,
	},
	{
		path: '/f/filelist/sign',
		name: 'fileslist',
		// FilesListNext is opt-in via the files_list_next_enabled app config
		// flag (default false). Legacy FilesList remains the default.
		component: () => {
			const config = loadState('libresign', 'config', {}) as { files_list_next_enabled?: boolean }
			return config.files_list_next_enabled === true
				? import('../views/FilesListNext/FilesListNext.vue')
				: import('../views/FilesList/FilesList.vue')
		},
	},
	{
		// Previous Files list, kept available at a legacy route.
		path: '/f/filelist/legacy',
		name: 'fileslistLegacy',
		component: () => import('../views/FilesList/FilesList.vue'),
	},
	{
		path: '/f/request',
		name: 'requestFiles',
		beforeEnter: (to, from, next) => {
			if (!loadState('libresign', 'can_request_sign', false)) {
				return { path: '/' }
			}
			next()
		},
		component: () => import('../views/Request.vue'),
	},
	{
		path: '/f/sign/:uuid/pdf',
		name: 'SignPDF',
		component: () => import('../views/SignPDF/SignPDF.vue'),
		props: true,
	},
	{
		path: '/f/id-docs/approve/:uuid',
		name: 'IdDocsApprove',
		component: () => import('../views/SignPDF/SignPDF.vue'),
		props: true,
	},
	{
		path: '/f/account',
		name: 'Account',
		component: () => import('../views/Account/Account.vue'),
	},
	{
		path: '/f/docs/id-docs/validation',
		name: 'DocsIdDocsValidation',
		component: () => import('../views/Documents/IdDocsValidation.vue'),
	},
	{
		path: '/f/crl/management',
		name: 'CrlManagement',
		component: () => import('../views/CrlManagement/CrlManagement.vue'),
	},
	{
		path: '/f/create-password',
		name: 'CreatePassword',
		component: () => import('../views/CreatePassword.vue'),
	},
	{
		path: '/f/reset-password',
		name: 'ResetPassword',
		component: () => import('../views/ResetPassword.vue'),
	},
	{
		path: '/f/admin/products',
		name: 'AdminProducts',
		component: () => import('../views/ProductManagement/ProductManagement.vue'),
	},
	{
		path: '/f/admin/offers',
		name: 'AdminOffers',
		component: () => import('../views/OfferManagement/OfferManagement.vue'),
	},
	{
		path: '/f/admin/entitlements',
		name: 'AdminEntitlements',
		component: () => import('../views/EntitlementManagement/EntitlementManagement.vue'),
	},
	{
		path: '/f/payment/return',
		name: 'PaymentReturn',
		component: () => import('../views/PaymentReturn.vue'),
	},
	{
		path: '/f/dashboard',
		name: 'Dashboard',
		component: () => import('../views/Dashboard/Dashboard.vue'),
	},
	{
		// Visibility gate only; the campaign API enforces access server-side.
		path: '/f/admin/campaigns',
		name: 'AdminCampaigns',
		beforeEnter: () => {
			if (!loadState('libresign', 'campaigns_enabled', false)) {
				return { path: '/' }
			}
		},
		component: () => import('../views/CampaignManagement/CampaignManagement.vue'),
	},
	{
		// Visibility gate only; the referral API checks the flag server-side.
		path: '/f/referral',
		name: 'ReferralInvites',
		beforeEnter: () => {
			if (!loadState('libresign', 'referral_invites_enabled', false)) {
				return { path: '/' }
			}
		},
		component: () => import('../views/Referral/ReferralInvites.vue'),
	},
	{
		// Visibility gate only; the operations API enforces access server-side.
		path: '/f/operations',
		name: 'Operations',
		beforeEnter: () => {
			if (!loadState('libresign', 'operations_dashboard_enabled', false)) {
				return { path: '/' }
			}
		},
		component: () => import('../views/Operations/OperationsDashboard.vue'),
	},
]

const router: Router = createRouter({
	history: createWebHistory(generateWebBasePath()),
	linkActiveClass: 'active',
	routes,
})

router.beforeEach((to, from, next) => {
	const actionElement = document.querySelector('#initial-state-libresign-action')
	let action

	// DPO appends payment response parameters to browser redirect URLs.
	// PaymentReturn consumes them; other routes should not retain them.
	if (to.name !== 'PaymentReturn') {
		const query = { ...to.query }
		let hasDpoParams = false

		for (const param of DPO_PAYMENT_RETURN_PARAMS) {
			if (param in query) {
				delete query[param]
				hasDpoParams = true
			}
		}

		if (hasDpoParams) {
			next({
				path: to.path,
				query,
				hash: to.hash,
			})
			return
		}
	}

	if (actionElement) {
		const actionValue = loadState('libresign', 'action', 0)
		initialActionCode.value = actionValue
		action = selectAction(actionValue, to, from)
		document.querySelector('#initial-state-libresign-action')?.remove()
	}
	if (Object.hasOwn(to, 'name') && typeof to.name === 'string' && !to.name.endsWith('External') && isExternal(to, from)) {
		next({
			name: to.name + 'External',
			params: to.params as Record<string, string>,
		})
	} else if (action) {
		next({
			name: action,
			params: to.params as Record<string, string>,
		})
	} else {
		next()
	}
})

/**
 * Browser tab title per route.
 *
 * Nextcloud composes the server-side <title> as `{nav name} - {instance name}`,
 * and since both are "GoPaperless" that doubles up. We set document.title on the
 * client instead: JS runs after page load, so this fully overrides the server
 * title and we own the whole string. Keys are route names with any `External`
 * suffix stripped. Missing routes fall back to the brand alone.
 */
const BRAND = 'GoPaperless'
const ROUTE_TITLES: Record<string, string> = {
	Dashboard: t('libresign', 'Dashboard'),
	requestFiles: t('libresign', 'Request signature'),
	fileslist: t('libresign', 'Documents'),
	validation: t('libresign', 'Validate'),
	ValidationFile: t('libresign', 'Validate'),
	ValidationFileShortUrl: t('libresign', 'Validate'),
	SignPDF: t('libresign', 'Sign document'),
	IdDocsApprove: t('libresign', 'Sign document'),
	Account: t('libresign', 'Account'),
	DocsIdDocsValidation: t('libresign', 'Documents validation'),
	CrlManagement: t('libresign', 'CRL management'),
	AdminProducts: t('libresign', 'Product management'),
	AdminEntitlements: t('libresign', 'Entitlement grants'),
	AdminCampaigns: t('libresign', 'Campaigns'),
	ReferralInvites: t('libresign', 'Invite people'),
	ReferralLanding: t('libresign', 'Invitation'),
	CreatePassword: t('libresign', 'Create password'),
	ResetPassword: t('libresign', 'Reset password'),
	CreateAccount: t('libresign', 'Create account'),
	RenewEmail: t('libresign', 'Renew email'),
	Incomplete: t('libresign', 'Complete your certification'),
	PaymentReturn: t('libresign', 'Payment'),
	DefaultPageError: t('libresign', 'Error'),
}

router.afterEach((to) => {
	const name = typeof to.name === 'string' ? to.name.replace(/External$/, '') : ''
	const page = ROUTE_TITLES[name]
	document.title = page ? `${page} - ${BRAND}` : BRAND
})

export default router
