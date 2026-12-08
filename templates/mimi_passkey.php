<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 Tenda World
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/** @var array $_ */
/** @var \OCP\IL10N $l */
// The identity check after sign-in: src/passkey.ts frames SecurySign's SIDV here.
?>
<div class="guest-box login-box gp-passkey"
	data-return-to="<?php p($_['returnTo']); ?>"
	data-logout-url="<?php p($_['logoutUrl']); ?>"
	data-frame-url="<?php p($_['frameUrl']); ?>"></div>
