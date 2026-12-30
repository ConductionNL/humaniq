<!-- SPDX-License-Identifier: EUPL-1.2 -->
<!-- Copyright (C) 2026 Conduction B.V. -->

<!--
 MyHoursTimer (general-timer-without-object).

 The running-timer bar under the Mijn uren header. It shows whether the
 caller's timer runs and since when, with a stop control, and offers a
 general timer (one without a case, ticket or project) when none runs.

 `?timer=start` (the Launchpad "Uren deze week" menu links here) starts a
 general timer once: the bar reads the running timer first, starts only when
 none runs, and drops the query afterwards, so a reload starts nothing.
-->
<template>
	<div class="my-hours-timer" data-testid="my-hours-timer">
		<p v-if="loading" class="my-hours-timer__text">
			{{ t('humaniq', 'Checking your timer…') }}
		</p>
		<template v-else>
			<p class="my-hours-timer__text" data-testid="my-hours-timer-state">
				{{ stateText }}
			</p>
			<NcButton v-if="entry"
				:disabled="busy"
				data-testid="my-hours-timer-stop"
				@click="stop">
				{{ t('humaniq', 'Stop timer') }}
			</NcButton>
			<NcButton v-else
				:disabled="busy"
				data-testid="my-hours-timer-start"
				@click="start">
				{{ t('humaniq', 'Start timer') }}
			</NcButton>
		</template>
		<p v-if="error" class="my-hours-timer__error" role="alert">
			{{ error }}
		</p>
		<GeneralEntryLinker />
	</div>
</template>

<script>
import { NcButton } from '@nextcloud/vue'
import GeneralEntryLinker from './GeneralEntryLinker.vue'
import { fetchRunningTimer, startTimer, stopTimer } from '../integrations/hoursApi.js'
import { asksToStartTimer, queryWithoutTimer, resolveTimer } from '../utils/generalTimerDeepLink.js'

export default {
	name: 'MyHoursTimer',

	components: { NcButton, GeneralEntryLinker },

	data() {
		return {
			entry: null,
			loading: true,
			busy: false,
			error: null,
		}
	},

	computed: {
		/**
		 * What the bar says: since when the timer runs, and on what, or that
		 * none runs.
		 *
		 * @return {string}
		 *
		 * @spec openspec/changes/general-timer-without-object/specs/hours-leaf/spec.md#requirement-mijn-uren-shows-the-running-timer
		 */
		stateText() {
			if (this.entry === null) {
				return this.t('humaniq', 'No timer is running.')
			}

			const since = this.entry.startedAt ? new Date(this.entry.startedAt) : null
			const time = (since !== null && !Number.isNaN(since.getTime()))
				? since.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' })
				: ''
			if (this.entry.domainObjectType) {
				return this.t('humaniq', 'Your timer runs since {time}, on an object.', { time })
			}

			return this.t('humaniq', 'Your general timer runs since {time}. Choose what it was for when you book it.', { time })
		},
	},

	/**
	 * Read the caller's running timer, start a general one when the
	 * `?timer=start` link asks for it, and drop that query afterwards.
	 *
	 * @return {Promise<void>}
	 *
	 * @spec openspec/changes/general-timer-without-object/specs/hours-leaf/spec.md#requirement-a-general-timer-starts-from-a-link
	 */
	async mounted() {
		const query = this.$route?.query ?? {}
		try {
			const { entry, error } = await resolveTimer({ query, fetchRunning: fetchRunningTimer, start: startTimer })
			this.entry = entry
			this.error = error
		} catch {
			this.error = this.t('humaniq', 'Your timer could not be read.')
		} finally {
			this.loading = false
		}

		if (asksToStartTimer(query) && this.$router) {
			this.$router.replace({ query: queryWithoutTimer(query) })
		}
	},

	methods: {
		/**
		 * Start a general timer; a refusal hands back the one that runs.
		 *
		 * @return {Promise<void>}
		 *
		 * @spec openspec/changes/general-timer-without-object/specs/hours-leaf/spec.md#requirement-mijn-uren-shows-the-running-timer
		 */
		async start() {
			this.busy = true
			this.error = null
			try {
				const result = await startTimer('', '')
				this.entry = result?.entry ?? null
				this.error = (this.entry === null) ? (result?.error ?? this.t('humaniq', 'The timer could not be started.')) : null
			} catch {
				this.error = this.t('humaniq', 'The timer could not be started.')
			} finally {
				this.busy = false
			}
		},

		/**
		 * Stop the caller's timer. The stopped entry shows in the list below.
		 *
		 * @return {Promise<void>}
		 *
		 * @spec openspec/changes/general-timer-without-object/specs/hours-leaf/spec.md#requirement-mijn-uren-shows-the-running-timer
		 */
		async stop() {
			this.busy = true
			this.error = null
			try {
				await stopTimer()
				this.entry = null
			} catch {
				this.error = this.t('humaniq', 'The timer could not be stopped.')
			} finally {
				this.busy = false
			}
		},
	},
}
</script>

<style scoped>
.my-hours-timer {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	gap: calc(var(--default-grid-baseline) * 3);
	/* Clear the app-navigation toggle that sits in the content's top-left corner. */
	padding: calc(var(--default-grid-baseline) * 2) 0 calc(var(--default-grid-baseline) * 2) calc(var(--default-clickable-area) + var(--default-grid-baseline) * 2);
}

.my-hours-timer__text {
	margin: 0;
}

.my-hours-timer__error {
	flex-basis: 100%;
	margin: 0;
	color: var(--color-error-text);
}
</style>
