/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Owner } from '../types'

// The verified contact channel for every owner is the team WhatsApp group.
const CHANNEL = 'Team WhatsApp group'

export const owners: Owner[] = [
	{ id: 'bruno', team: 'Bruno — GoPaperless application (payments, credits, sponsorship, recovery, public workflow, operations)', contact: CHANNEL },
	{ id: 'nelson', team: 'Nelson — Identity & signing integrations (SecurySign, PDC, MIMI, WhatsApp)', contact: CHANNEL },
	{ id: 'shared', team: 'Shared — Bruno / Nelson', contact: CHANNEL },
	{ id: 'unconfirmed', team: 'Owner not yet confirmed', contact: CHANNEL },
]
