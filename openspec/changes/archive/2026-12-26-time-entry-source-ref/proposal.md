# Time entry source reference

## Why

integriq's weekly `tempo-reconcile` checks which imported time entries Tempo no longer holds. It
used to read every Tempo worklog and every migrated entry into one run and compare them, which
does not fit in memory at 50,000 entries. Reading the entries a page at a time and asking Tempo
about that page only works when an entry says which worklog it came from: today it keeps only a
uuid derived from the worklog id, which cannot be turned back into the id.

## What changes

- `TimeEntry` gets `sourceRef`: the identifier of the source record (for Tempo, the worklog id).
  The import writes it; bookings entered by hand leave it empty.
- `TimeEntryStampListener` lets a write through a locked (submitted or approved) parent when it
  only fills an empty `sourceRef`, so the regular sync can backfill entries of approved
  timesheets. Replacing a stored `sourceRef` stays an ordinary edit and is refused there.

## Impact

- Schema `TimeEntry` 0.5.0 -> 0.6.0, one optional property, l10n en and nl.
- `TimeEntrySourceMark` (the REQ-TEC-012 exception) widened by REQ-TEC-017 (REQ-TEC-013 while the change was open).
- integriq: `tempo-worklog-to-time-entry` writes `sourceRef`; `tempo-reconcile` pages on it.
