<!-- SPDX-License-Identifier: EUPL-1.2 -->
<!-- Copyright (C) 2027 Conduction B.V. -->

<!--
 The Leave calendar section of the humaniq admin page (board HuSettings,
 General tab): the administrator picks the calendar approved leave is written
 to. The choice is saved as leave_calendar_principal and leave_calendar_uri,
 the keys the leave sync reads.

 @spec openspec/specs/leave-calendar-nc/spec.md#requirement-an-administrator-picks-the-leave-calendar-in-the-admin-settings
-->
<template>
	<CnSettingsSection
		:name="t('humaniq', 'Leave calendar')"
		:description="t('humaniq', 'Approved leave is written to this calendar. Choose a calendar you can edit; without one, leave reaches no calendar.')"
		data-testid="humaniq-admin-leave-calendar">
		<NcSelect v-model="choice"
			:options="setting.options"
			label="name"
			:inputLabel="t('humaniq', 'Calendar for leave')"
			:placeholder="t('humaniq', 'No calendar')"
			:disabled="saving"
			data-testid="humaniq-admin-leave-calendar-select" />
		<NcButton variant="primary"
			class="humaniq-leave-calendar__save"
			:disabled="saving || !loaded"
			data-testid="humaniq-admin-leave-calendar-save"
			@click="save">
			{{ t('humaniq', 'Save') }}
		</NcButton>
		<p v-if="message" class="humaniq-leave-calendar__note" :role="failed ? 'alert' : 'status'">
			{{ message }}
		</p>
	</CnSettingsSection>
</template>

<script>
import { CnSettingsSection } from '@conduction/nextcloud-vue'
import axios from '@nextcloud/axios'
import { translate as t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import { NcButton, NcSelect } from '@nextcloud/vue'
import { defineComponent } from 'vue'
import { chosenCalendar, emptyLeaveCalendar, loadLeaveCalendar, saveLeaveCalendar } from './leaveCalendar.js'

const URL = generateUrl('/apps/humaniq/api/settings/leave-calendar')

/**
 * Picks and saves the leave calendar.
 *
 * @spec openspec/specs/leave-calendar-nc/spec.md#requirement-an-administrator-picks-the-leave-calendar-in-the-admin-settings
 */
export default defineComponent({
	name: 'LeaveCalendarSection',

	components: {
		CnSettingsSection,
		NcButton,
		NcSelect,
	},

	data() {
		return {
			setting: emptyLeaveCalendar(),
			choice: null,
			loaded: false,
			saving: false,
			message: '',
			failed: false,
		}
	},

	/**
	 * Read the setting when the section shows.
	 *
	 * @return {Promise<void>}
	 * @spec openspec/specs/leave-calendar-nc/spec.md#requirement-an-administrator-picks-the-leave-calendar-in-the-admin-settings
	 */
	async mounted() {
		try {
			this.show(await loadLeaveCalendar(axios, URL))
			this.loaded = true
		} catch {
			this.report(t('humaniq', 'The leave calendar could not be loaded.'), true)
		}
	},

	methods: {
		t,

		/**
		 * Save the chosen calendar; no choice turns the leave calendar off.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/leave-calendar-nc/spec.md#requirement-an-administrator-picks-the-leave-calendar-in-the-admin-settings
		 */
		async save() {
			this.saving = true
			this.report('', false)
			try {
				this.show(await saveLeaveCalendar(axios, { url: URL, calendar: this.choice }))
				this.report(t('humaniq', 'The leave calendar is saved.'), false)
			} catch (error) {
				this.report(error?.response?.data?.message || t('humaniq', 'The leave calendar could not be saved.'), true)
			} finally {
				this.saving = false
			}
		},

		/**
		 * Show a setting the server answered.
		 *
		 * @param {{principal: string, uri: string, options: Array<object>}} setting The setting.
		 * @return {void}
		 * @spec openspec/specs/leave-calendar-nc/spec.md#requirement-an-administrator-picks-the-leave-calendar-in-the-admin-settings
		 */
		show(setting) {
			this.setting = setting
			this.choice = chosenCalendar(setting)
		},

		/**
		 * Show a status or an error line.
		 *
		 * @param {string} message The line, or empty to clear it.
		 * @param {boolean} failed Whether it reports a failure.
		 * @return {void}
		 * @spec openspec/specs/leave-calendar-nc/spec.md#requirement-an-administrator-picks-the-leave-calendar-in-the-admin-settings
		 */
		report(message, failed) {
			this.message = message
			this.failed = failed
		},
	},
})
</script>

<style scoped>
.humaniq-leave-calendar__save {
	margin-top: calc(var(--default-grid-baseline) * 2);
}

.humaniq-leave-calendar__note {
	margin-top: calc(var(--default-grid-baseline) * 2);
}
</style>
