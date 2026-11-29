/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Journey } from '../../uat/types'

import { journeyById } from '../../uat/content'

export function readyCopy(id = 'J-01'): Journey {
	return { ...journeyById(id) as Journey, status: 'ready' }
}
