/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Journey } from '../../types'

import { j01 } from './j01'
import { j02 } from './j02'
import { j03 } from './j03'
import { j04 } from './j04'
import { j05 } from './j05'
import { j06 } from './j06'
import { j07 } from './j07'
import { j08 } from './j08'
import { j09 } from './j09'
import { j10 } from './j10'
import { j11 } from './j11'
import { j12 } from './j12'
import { j13 } from './j13'
import { j14 } from './j14'
import { j15 } from './j15'
import { j16 } from './j16'
import { j17 } from './j17'
import { j18 } from './j18'
import { j19 } from './j19'

// Canonical catalogue, reconciled to the code-verification audit (J-01…J-18).
// A journey becomes startable and downloadable only when its owner has reviewed
// it and its `status` is changed to 'ready' in its own file.
export const journeys: Journey[] = [
	j01, j02, j03, j04, j05, j06, j07, j08, j09,
	j10, j11, j12, j13, j14, j15, j16, j17, j18, j19,
]
