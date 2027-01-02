# Mijn pages have English page ids and routes

Fleet rule: routes and config keys are English. The Mijn HR pages still carried Dutch ids and routes (`MijnUrenstaten` on `/mijn/urenstaten`).

## What changes

- Every page id and route under the Mijn group is English (`MyTimesheets` on `/my/timesheets`), and so are the menu entry ids (`MyHrGroup`).
- The old Dutch routes redirect to the new ones and keep their query string.
- The menu labels stay Dutch in the Dutch translation.
- The assistant's self-service route check, the PWA start URL, tests and docs follow the new names.

Spec: `openspec/specs/mijn-hr-self-service/spec.md`.
