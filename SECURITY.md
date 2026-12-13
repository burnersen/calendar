# Security

## Supported versions

Only the latest release gets security fixes. The in app update (Administration,
System) installs it with a backup of the program files.

## Reporting a problem

Please **do not** open a public issue. Use GitHub's private reporting instead:
[Report a vulnerability](https://github.com/burnersen/calendar/security/advisories/new).
Describe what you found, how to reproduce it and which version you use. You get
an answer within a week; fixes are released as soon as possible and credited if
you wish.

## Security model in short

- **No events on the server beyond a cache.** Events stay at the provider. The
  server keeps an encrypted cache per user.
- **Per user data key.** Provider credentials, OAuth tokens, settings and cache
  are encrypted with a random data key per user (XChaCha20-Poly1305). That key
  is wrapped twice: with a key derived from the user's password (Argon2id plus a
  server side pepper in `data/secret.key`) and with a key from the recovery
  code. Between requests it lies in the session only encrypted with a key
  that exists solely in the user's `HttpOnly` cookie: the session file alone
  and the cookie alone are both useless.
- **The administrator cannot read user data.** Admin functions work on account
  metadata only (name, e-mail, last sign in, locks). Resetting a user means
  deleting their encrypted data. Limit: someone who controls the server and
  changes the program code could catch a password at the next sign in; no web
  app can prevent that.
- **Offline copy.** The browser copy is encrypted with a non extractable key
  that lives in the same browser profile. It keeps foreign scripts out, not
  someone with the unlocked device. Signing out clears it (`Clear-Site-Data`).
- **Web hardening.** Strict Content Security Policy without inline scripts,
  same origin checks and CSRF tokens on every change, `SameSite=Lax`
  session cookies, HSTS on HTTPS, referrer only within the site.
- **Sign in.** Growing delays per account (never a block, so nobody can lock
  someone else out), temporary blocks per address and address block,
  optional two factor sign in (TOTP), password policy
  with a check against common passwords.
- **Outgoing requests.** Custom server addresses are checked against private,
  loopback and link local networks on every request and redirect (DNS pinned);
  only HTTPS and allowed ports, except exact origins an administrator lists in
  `dav.internal_servers`.
- **Updates and installer.** Release files are checked against SHA-256
  checksums before they are unpacked. The checksums come from the same GitHub
  release: they catch broken downloads, not a taken over GitHub account.
  With automatic updates (on by default) such a release would also install
  itself within minutes, so protect the GitHub account with two-factor
  authentication, or turn automatic updates off.
- **Logs** contain no passwords, tokens or event contents.
- **Repository.** This repository holds no keys, passwords or client secrets.
  `config/config.php` and `data/` are created during installation and never
  committed.
