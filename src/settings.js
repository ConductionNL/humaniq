// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

import { registerTranslations } from '@conduction/nextcloud-vue'
import { translatePlural as n, translate as t } from '@nextcloud/l10n'
import { createApp, h } from 'vue'
import AdminSettings from './views/settings/AdminSettings.vue'
import { whenLibraryTranslated } from './utils/whenLibraryTranslated.js'

// Library CSS. This entry is its own bundle, so the import in main.js does not
// reach the admin page: without this line the admin shell renders unstyled.
// The library stylesheet is linked by templates/settings/admin.php
// (css/nextcloud-vue.css, copied by LibraryStylesheetCopy).

// With the app id, a library that reads its strings from humaniq's own
// l10n/<lang>.js (or fetches only the reader's catalogue) can do so; the
// mount waits for a returned promise, because t() is not reactive.
let libraryTranslationsReady = null
try {
	libraryTranslationsReady = registerTranslations({ appId: 'humaniq' })
} catch (e) {
	// Non-fatal: library strings fall back to their English source.
	console.warn('[humaniq] registerTranslations failed; falling back to English', e)
}

const app = createApp({ render: () => h(AdminSettings) })
app.mixin({ methods: { t, n } })
whenLibraryTranslated(libraryTranslationsReady, () => app.mount('#humaniq-settings'))
