/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Journey } from '../types'

import { t } from '@nextcloud/l10n'

export const DIFFICULTY: Record<Journey['difficulty'], string> = {
	easy: t('libresign', 'Easy'),
	medium: t('libresign', 'Medium'),
	advanced: t('libresign', 'Advanced'),
}
