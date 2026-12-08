/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Feature } from '../types'

export const features: Feature[] = [
	{ id: 'F-01', name: 'Mobile money payment (M-Pesa / Daraja)', description: 'Pay by mobile money. Safaricom M-Pesa payments use a Daraja STK push.', category: 'Payments & Credits', ownerId: 'bruno', teamId: 'core-ux-billing', status: 'Implemented and verified' },
	{ id: 'F-02', name: 'Card payment (DPO)', description: 'Pay by card through DPO.', category: 'Payments & Credits', ownerId: 'bruno', teamId: 'core-ux-billing', status: 'Implemented and verified' },
	{ id: 'F-03', name: 'Mobile network detection & routing', description: 'The backend decides which payment provider and flow handle a phone number, including admin per-number overrides.', category: 'Payments & Credits', ownerId: 'bruno', teamId: 'core-ux-billing', status: 'Implemented and verified' },
	{ id: 'F-04', name: 'Entitlement credits', description: 'The GoPaperless credit balance that pays for signing a document. Certificate access is a separate Tendaworld onboarding entitlement, not these credits.', category: 'Payments & Credits', ownerId: 'bruno', teamId: 'core-ux-billing', status: 'Implemented and verified' },
	{ id: 'F-05', name: 'Requester sponsorship', description: 'A requester covers the signing costs of chosen signers.', category: 'Payments & Credits', ownerId: 'bruno', teamId: 'core-ux-billing', status: 'Implemented and verified' },
	{ id: 'F-06', name: 'Personal certificate gate / readiness', description: 'The personal signing certificate is obtained through Tendaworld onboarding (a one-time fee); readiness is checked before signing in GoPaperless.', category: 'Signing', ownerId: 'nelson', teamId: 'sso-signing', status: 'Implemented and verified' },
	{ id: 'F-07', name: 'Request signatures', description: 'Send a document to other people to sign.', category: 'Signing', ownerId: 'bruno', teamId: 'core-ux-billing', status: 'Implemented and verified' },
	{ id: 'F-08', name: 'Signing integration', description: 'Apply a signature to a document. The signing engine is SecurySign when available, otherwise the local engine.', category: 'Signing', ownerId: 'nelson', teamId: 'sso-signing', status: 'Implemented and verified' },
	{ id: 'F-09', name: 'Public upload workflow', description: 'A guest uploads and prepares a document before signing in.', category: 'Public', ownerId: 'bruno', teamId: 'core-ux-billing', status: 'Implemented and verified' },
	{ id: 'F-10', name: 'Onboarding context recovery', description: 'Returns a signer to their document after onboarding interrupts them. Navigation only.', category: 'Security & Recovery', ownerId: 'bruno', teamId: 'core-ux-billing', status: 'Implemented and verified' },
	{ id: 'F-11', name: 'SecurySign / MIMI authentication', description: 'Login into GoPaperless, which authenticates through mimi.ke (the Tendaworld identity provider) and the MIMI passkey.', category: 'Accounts & Access', ownerId: 'nelson', teamId: 'sso-signing', status: 'Implemented and verified' },
	{ id: 'F-12', name: 'Document validation', description: 'Check the signatures on a signed document.', category: 'Signing', ownerId: 'nelson', teamId: 'sso-signing', status: 'Implemented and verified' },
	{ id: 'F-13', name: 'Signature-position editor', description: 'Choose where signatures appear on a document.', category: 'Documents', ownerId: 'bruno', teamId: 'core-ux-billing', status: 'Implemented and verified' },
	{ id: 'F-14', name: 'Signature appearance profiles', description: 'Controls what appears with a signature, such as the footer, QR code and stamp.', category: 'Documents', ownerId: 'bruno', teamId: 'core-ux-billing', status: 'Implemented and verified' },
	{ id: 'F-16', name: 'Documents list', description: 'The list of your documents and their status.', category: 'Documents', ownerId: 'bruno', teamId: 'core-ux-billing', status: 'Implemented and verified' },
	{ id: 'F-17', name: 'Operations Dashboard', description: 'An operations-only metrics surface for users, workflows, credits and payments.', category: 'Accounts & Access', ownerId: 'bruno', teamId: 'core-ux-billing', status: 'Implemented and verified' },
	{ id: 'F-18', name: 'Account Management / account linkage', description: 'Associating and switching between a user’s accounts. Design only.', category: 'Accounts & Access', ownerId: 'bruno', teamId: 'core-ux-billing', status: 'Future — not implemented' },
	{ id: 'F-19', name: 'GoPaperless invitations', description: 'Inviting someone to register for GoPaperless.', category: 'Accounts & Access', ownerId: 'bruno', teamId: 'core-ux-billing', status: 'Future — not implemented' },
	{ id: 'F-20', name: 'WhatsApp signing integration', description: 'Request signatures through WhatsApp.', category: 'Signing', ownerId: 'nelson', teamId: 'sso-signing', status: 'Implemented and verified' },
	{ id: 'F-22', name: 'Signer Discovery & Identity Reconciliation', description: 'Find and resolve signers across historical contacts, discoverable accounts and external email identities, preserving correct identity classification, privacy and account-discovery restrictions.', category: 'Signing', ownerId: 'bruno', teamId: 'core-ux-billing', status: 'Implemented and verified' },
	{ id: 'F-23', name: 'Work profile', description: 'Send and sign as a work address your organisation gave you on MIMI. Switching profile asks SecurySign to confirm it is you, and work signing takes no personal credits.', category: 'Accounts & Access', ownerId: 'nelson', teamId: 'sso-signing', status: 'Implemented and verified' },
]
