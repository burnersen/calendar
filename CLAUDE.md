# Instructions for AI in this repo

Applies to every AI that works with this repo (`AGENTS.md` points here).

- Talk to the owner in German, casual. Code, comments, commits, docs: English.
  The user interface is German and English: every new text needs a key in
  both `src/Lang/de.php` and `src/Lang/en.php` (`TranslationsTest` checks it).
- Never commit secrets, `config/config.php`, anything in `data/` besides its
  `.htaccess` and `index.html`, `build/`, `dist/`.
- PHP 8.2+, `declare(strict_types=1)`, AGPL header on every file, PSR-4
  `Calendar\` in `src/`. Front end: vanilla ES modules in `public/assets/js`,
  no build step, no inline scripts (strict CSP). Build DOM with `h()` and
  `fill()` from `core/dom.js`.
- The administrator must never be able to read user data: everything per user
  goes through the user's data key (`Crypto/KeyManager`, `Auth/KeyRing`).
- Logs never contain passwords, tokens or event contents.
- Before a commit: `vendor/bin/phpunit`, `vendor/bin/phpstan analyse
  --memory-limit=1G` (level 6, no baseline), `node --experimental-default-type=module --check` on changed JS (plain
  `node --check` lets errors in ES modules through).
- Release: add a `## [X.Y.Z] - date` section to `CHANGELOG.md`, then push
  tag `vX.Y.Z` or run the Release workflow on `main` with the version (it
  creates the tag; dry run first); `.github/workflows/release.yml` builds with
  `tools/build-release.sh` and publishes ZIP, installer and checksums.
