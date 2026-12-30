<!-- SPDX-License-Identifier: EUPL-1.2 -->
<!-- Copyright (C) 2026 Conduction B.V. -->

<!--
 GeneralEntryLinker (general-timer-without-object).

 Lists the caller's entries that name no case, ticket or project and lets them
 search for one and link it when booking. Both reference fields are written
 together or not at all; leaving an entry alone keeps it as general time.
-->
<template>
	<section v-if="entries.length > 0" class="general-entry-linker" data-testid="general-entry-linker">
		<h3 class="general-entry-linker__title">
			{{ t('humaniq', 'Hours without a case, ticket or project') }}
		</h3>
		<ul class="general-entry-linker__list">
			<li v-for="entry in entries" :key="entry.id" class="general-entry-linker__item" data-testid="general-entry-row">
				<span class="general-entry-linker__what">{{ label(entry) }}</span>
				<label class="general-entry-linker__search">
					<span class="general-entry-linker__label">{{ t('humaniq', 'Search a case, ticket or project') }}</span>
					<input v-model="queries[entry.id]"
						type="search"
						class="general-entry-linker__input"
						data-testid="general-entry-search"
						@input="search(entry.id)">
				</label>
				<ul v-if="(results[entry.id] || []).length > 0" class="general-entry-linker__results">
					<li v-for="match in results[entry.id]" :key="match.type + match.ref">
						<button type="button"
							class="general-entry-linker__choice"
							data-testid="general-entry-choice"
							:disabled="busy === entry.id"
							@click="link(entry, match)">
							{{ match.provider }}: {{ match.title }}
						</button>
					</li>
				</ul>
			</li>
		</ul>
		<p v-if="error" class="general-entry-linker__error" role="alert">
			{{ error }}
		</p>
	</section>
</template>

<script>
import { getCurrentUser } from '@nextcloud/auth'
import { fetchGeneralEntries, linkEntryToObject, searchHostObjects } from '../integrations/hoursApi.js'

export default {
	name: 'GeneralEntryLinker',

	/**
	 * The entries, the typed words, the matches, and the busy and error state.
	 *
	 * @return {object}
	 *
	 * @spec openspec/changes/general-timer-without-object/specs/hours-leaf/spec.md#requirement-a-general-entry-is-linked-to-its-object-when-booked
	 */
	data() {
		return {
			entries: [],
			queries: {},
			results: {},
			busy: '',
			error: '',
		}
	},

	/**
	 * Read the caller's general entries once the linker is shown.
	 *
	 * @return {Promise<void>}
	 *
	 * @spec openspec/changes/general-timer-without-object/specs/hours-leaf/spec.md#requirement-a-general-entry-is-linked-to-its-object-when-booked
	 */
	async mounted() {
		const uid = getCurrentUser()?.uid ?? ''
		if (uid === '') {
			return
		}

		try {
			this.entries = await fetchGeneralEntries(uid)
		} catch {
			this.error = this.t('humaniq', 'Your hours could not be read.')
		}
	},

	methods: {
		/**
		 * A one-line description of an entry: its day and what was worked on.
		 *
		 * @param {object} entry The time entry.
		 *
		 * @return {string}
		 *
		 * @spec openspec/changes/general-timer-without-object/specs/hours-leaf/spec.md#requirement-a-general-entry-is-linked-to-its-object-when-booked
		 */
		label(entry) {
			const day = String(entry.startedAt ?? entry.date ?? '').slice(0, 10)

			return [day, entry.description].filter((part) => part).join(' ')
		},

		/**
		 * Search the providers for the words typed on one entry.
		 *
		 * @param {string} id The entry's id.
		 *
		 * @return {Promise<void>}
		 *
		 * @spec openspec/changes/general-timer-without-object/specs/hours-leaf/spec.md#requirement-a-general-entry-is-linked-to-its-object-when-booked
		 */
		async search(id) {
			try {
				const found = await searchHostObjects(this.queries[id])
				this.results = { ...this.results, [id]: found }
				this.error = ''
			} catch {
				this.error = this.t('humaniq', 'The search failed. Try again.')
			}
		},

		/**
		 * Link the entry to the chosen object and drop it from the list.
		 *
		 * @param {object} entry The time entry.
		 * @param {object} match The chosen object.
		 *
		 * @return {Promise<void>}
		 *
		 * @spec openspec/changes/general-timer-without-object/specs/hours-leaf/spec.md#requirement-a-general-entry-is-linked-to-its-object-when-booked
		 */
		async link(entry, match) {
			this.busy = entry.id
			try {
				await linkEntryToObject(entry.id, match)
				this.entries = this.entries.filter((row) => row.id !== entry.id)
				this.error = ''
			} catch {
				this.error = this.t('humaniq', 'The hours could not be linked.')
			} finally {
				this.busy = ''
			}
		},
	},
}
</script>

<style scoped>
.general-entry-linker { margin: 12px 0; }

.general-entry-linker__item { margin-bottom: 12px; }

.general-entry-linker__label { display: block; font-weight: bold; }

.general-entry-linker__error { color: var(--color-error); }
</style>
