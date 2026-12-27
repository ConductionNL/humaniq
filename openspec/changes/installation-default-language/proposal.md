# Installation default language

## Why

The setup wizard asks a Taal question the installation already answers. An administrator
who set Nextcloud's `default_language` has to say it again, and the two answers can differ.

## What changes

- The Taal step and its Klaar summary row are removed from the setup wizard.
- `LanguageResolver::fallback()` returns the installation's `default_language`, or
  Nextcloud's own language resolution when none is set. An employee's own language still wins.
- A repair step deletes the stale `default_language` app config the old step stored.
- REQ-FTS-001 (six steps) and REQ-FTS-010 are amended.

Story: ConductionNL/humaniq#1840.
