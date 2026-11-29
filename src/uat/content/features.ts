/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Feature } from '../types'

export const features: Feature[] = [
	{ id: 'F-01', name: 'Mobile money payment (M-Pesa / Daraja)', description: 'Pay by mobile money. Safaricom M-Pesa payments use a Daraja STK push.', category: 'Payments & Credits', ownerId: 'bruno', teamId: 'core-ux-billing', status: 'Implemented, gated' },
	{ id: 'F-02', name: 'Card payment (DPO)', description: 'Pay by card through DPO.', category: 'Payments & Credits', ownerId: 'bruno', teamId: 'core-ux-billing', status: 'Implemented' },
	{ id: 'F-03', name: 'Mobile network detection & routing', description: 'The backend decides which payment provider and flow handle a phone number, including admin per-number overrides.', category: 'Payments & Credits', ownerId: 'bruno', teamId: 'core-ux-billing', status: 'Implemented' },
	{ id: 'F-04', name: 'Entitlement credits', description: 'The credit balance that pays for signing actions.', category: 'Payments & Credits', ownerId: 'bruno', teamId: 'core-ux-billing', status: 'Implemented' },
	{ id: 'F-05', name: 'Requester sponsorship', description: 'A requester covers the signing costs of chosen signers.', category: 'Payments & Credits', ownerId: 'bruno', teamId: 'core-ux-billing', status: 'Implemented, gated' },
	{ id: 'F-06', name: 'Personal certificate gate / readiness', description: 'A one-time fee unlocks a personal signing certificate; readiness is checked before signing.', category: 'Signing', ownerId: 'nelson', teamId: 'sso-signing', status: 'Implemented, gated' },
	{ id: 'F-07', name: 'Request signatures', description: 'Send a document to other people to sign.', category: 'Signing', ownerId: 'shared', teamId: 'core-ux-billing', status: 'Implemented' },
	{ id: 'F-08', name: 'Signing integration', description: 'Apply a signature to a document. In-browser signing is Core UX; the signing engines (SecurySign, MIMI, WhatsApp) are SSO & Signing — so the feature is shared.', category: 'Signing', ownerId: 'shared', teamId: 'sso-signing', sharedTeamId: 'core-ux-billing', status: 'Implemented' },
	{ id: 'F-09', name: 'Public upload workflow', description: 'A guest uploads and prepares a document before signing in.', category: 'Public', ownerId: 'bruno', teamId: 'core-ux-billing', status: 'Implemented, gated; runtime-unverified' },
	{ id: 'F-10', name: 'Onboarding context recovery', description: 'Returns a signer to their document after onboarding interrupts them. Navigation only.', category: 'Security & Recovery', ownerId: 'bruno', teamId: 'core-ux-billing', status: 'Implemented, gated' },
	{ id: 'F-11', name: 'SecurySign / MIMI authentication', description: 'Login into GoPaperless, which authenticates through mimi.ke (the Tendaworld identity provider) and the MIMI passkey.', category: 'Accounts & Access', ownerId: 'nelson', teamId: 'sso-signing', status: 'Implemented, gated' },
	{ id: 'F-12', name: 'Document validation', description: 'Check the signatures on a signed document.', category: 'Signing', ownerId: 'unconfirmed', teamId: 'sso-signing', status: 'Implemented' },
	{ id: 'F-13', name: 'Signature-position editor', description: 'Choose where signatures appear on a document.', category: 'Documents', ownerId: 'bruno', teamId: 'core-ux-billing', status: 'Implemented, gated (owner to verify)' },
	{ id: 'F-14', name: 'Signature appearance profiles', description: 'Controls what appears with a signature, such as the footer, QR code and stamp.', category: 'Documents', ownerId: 'bruno', teamId: 'core-ux-billing', status: 'Implemented/gated; status unresolved — appearance_profiles_enabled flag exists; do not remove without owner confirmation' },
	{ id: 'F-16', name: 'Documents list', description: 'The list of your documents and their status.', category: 'Documents', ownerId: 'unconfirmed', teamId: 'core-ux-billing', status: 'Implemented, gated' },
	{ id: 'F-17', name: 'Operations Dashboard', description: 'An operations-only metrics surface for users, workflows, credits and payments.', category: 'Accounts & Access', ownerId: 'bruno', teamId: 'core-ux-billing', status: 'Implemented, gated (owner to verify)' },
	{ id: 'F-18', name: 'Account Management / account linkage', description: 'Associating and switching between a user’s accounts. Design only.', category: 'Accounts & Access', ownerId: 'bruno', teamId: 'core-ux-billing', status: 'Future — not implemented' },
	{ id: 'F-19', name: 'GoPaperless invitations', description: 'Inviting someone to register for GoPaperless.', category: 'Accounts & Access', ownerId: 'bruno', teamId: 'core-ux-billing', status: 'Future — not implemented' },
	{ id: 'F-20', name: 'WhatsApp signing integration', description: 'Request signatures through WhatsApp.', category: 'Signing', ownerId: 'nelson', teamId: 'sso-signing', status: 'Implemented, gated; deployment-unverified' },
	{ id: 'F-21', name: 'MIMI-originated signing workflow', description: 'A signing request that originates from MIMI. Scope not yet established.', category: 'Signing', ownerId: 'nelson', teamId: 'sso-signing', status: 'Unresolved' },
	{ id: 'F-22', name: 'Signer Discovery & Identity Reconciliation', description: 'Find and resolve signers across historical contacts, discoverable accounts and external email identities, preserving correct identity classification, privacy and account-discovery restrictions.', category: 'Signing', ownerId: 'bruno', teamId: 'core-ux-billing', status: 'Implemented' },
]
