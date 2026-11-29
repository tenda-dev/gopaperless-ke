/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { createApp } from 'vue'

import UatApp from './uat/UatApp.vue'
import router from './uat/router'

import 'vue-sonner/style.css'
import './style/public-fonts.scss'
import './style/force-light.scss'

createApp(UatApp)
	.use(router)
	.mount('#content')
