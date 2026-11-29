/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { generateFilePath } from '@nextcloud/router'

/**
 * The single place a content asset path becomes a URL. v1 serves files from the
 * app's img/uat/ folder; a later external content source would only change this.
 */
export function resolveAsset(src: string): string {
	return generateFilePath('libresign', 'img', `uat/${src}`)
}
