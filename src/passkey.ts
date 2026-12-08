/**
 * SPDX-FileCopyrightText: 2026 Tenda World
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

// The identity check after sign-in (templates/mimi_passkey.php): SecurySign's
// SIDV frame runs the passkey prompt, and our server reads SecurySign's answer.

import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'

import { mountIdentityFrame } from './utils/identityFrame'

const box = document.querySelector<HTMLElement>('.gp-passkey')
const returnTo = box?.dataset.returnTo || generateUrl('/apps/libresign/')

async function confirm(): Promise<void> {
	try {
		await axios.post(generateUrl('/apps/libresign/securysign/passkey/confirm'))
		window.location.assign(returnTo)
	} catch {
		// SecurySign didn't confirm it: a new check, from a new link.
		window.location.reload()
	}
}

// A background tab cannot open the passkey prompt, so wait until it is seen.
function whenVisible(run: () => void): void {
	if (document.visibilityState !== 'hidden') {
		run()
		return
	}
	const seen = () => {
		if (document.visibilityState === 'visible') {
			document.removeEventListener('visibilitychange', seen)
			run()
		}
	}
	document.addEventListener('visibilitychange', seen)
}

if (box?.dataset.frameUrl) {
	whenVisible(() => mountIdentityFrame(box, box.dataset.frameUrl!, (outcome) => {
		if (outcome === 'signedIn') {
			void confirm()
		} else if (outcome === 'cancelled') {
			window.location.assign(box.dataset.logoutUrl || generateUrl('/logout'))
		} else {
			window.location.reload()
		}
	}))
}
