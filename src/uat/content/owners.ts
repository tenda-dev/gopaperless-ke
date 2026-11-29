/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Owner } from '../types'

// TODO(owners): replace `contact` with each person's real channel once confirmed.
// Contacts are intentionally not invented (audit reconciliation, Part 4).
const UNCONFIRMED = 'Contact channel not yet confirmed'

export const owners: Owner[] = [
	{ id: 'bruno', team: 'Bruno — GoPaperless application (payments, credits, sponsorship, recovery, public workflow, operations)', contact: UNCONFIRMED },
	{ id: 'nelson', team: 'Nelson — Identity & signing integrations (SecurySign, PDC, MIMI, WhatsApp)', contact: UNCONFIRMED },
	{ id: 'shared', team: 'Shared — Bruno / Nelson', contact: UNCONFIRMED },
	{ id: 'unconfirmed', team: 'Owner not yet confirmed', contact: UNCONFIRMED },
]
