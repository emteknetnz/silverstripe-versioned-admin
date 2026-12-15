# versioned-admin

This module is the history and versioning admin. It is part of the Silverstripe CMS 7 admin rebuild: React over a REST JSON API, in strict TypeScript.

## Where the new code lives

`client/src/**/*.ts(x)`; PHP in `src/` with tests in `tests/Controllers`, `tests/Extensions`, `tests/Forms`, `tests/Navigator` and `tests/ArchiveAdminTest.php`; Vitest tests in `client/src/**/tests/*.test.ts(x)`.

## Old code that remains

keep 0, port 3, rewrite 12, delete 6 (21 files in all). The folders are `client/src/boot`, `components`, `containers`, `legacy`, `state` and `types`. Nothing here was converted in E0f. Epics: delete E2 6; port E7 3; rewrite E7 12.

## Skills

Load the `js` skill before editing TypeScript or JavaScript, the `css` skill before editing styles, and the `php` and `phpunit` skills for PHP.

## Commands

Run commands as the root `CLAUDE.md` gives them; start with `node jig/bin/gate.mjs fast`.
