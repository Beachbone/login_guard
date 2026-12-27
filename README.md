# Login Guard (WBCE CMS)

[Deutsche Fassung](README.de.md)

Second factor after the password for backend and frontend sign-ins: passkeys,
authenticator apps and recovery codes. Runs on WBCE 1.6.11+ and 1.7.x, no
changes to the core.

Status: **alpha** – all functions are in place and tested automatically on both
WBCE versions; tests on real devices are still running (see
[GERAETETEST-COMMUNITY.md](GERAETETEST-COMMUNITY.md)). Try it on a test
installation first.

Feedback, test results and bugs: [GitHub issues](https://github.com/Beachbone/login_guard/issues).

## Requirements

- WBCE CMS 1.6.11 or 1.7.x, PHP 8.1 or newer
- **HTTPS** for passkeys (browsers allow WebAuthn only there)
- PHP **sodium** extension for authenticator apps and recovery codes
- PHP **openssl** extension for checking passkey signatures
- Without HTTPS and without sodium nothing can be set up; the module then never
  makes a second factor mandatory

## Sign-in ways

| Way | Notes |
|---|---|
| Passkey | stored on the device (Windows Hello, Android, Apple), in a password manager, on a FIDO security key, or on a phone nearby via QR code; several per user |
| Authenticator app | TOTP (RFC 6238): 30 s, 6 digits, one step tolerance, every code only once |
| Recovery codes | 10 codes, each usable once; shown once and must be confirmed as stored before the user can go on |

A passkey with fingerprint or PIN counts as full second factor. Signing in with
a passkey alone (without password) is not part of this version. No SMS, no
codes by mail, no external services.

## How it works

`initialize.php` runs on every request. A signed-in user who has a second factor
is sent to the confirmation page (`verify.php`) until it is confirmed in this
session; only logout and the help page stay reachable. AJAX requests get
`401` instead of a redirect. After the confirmation the user lands on the page
that was asked for. If the database cannot be read, the gate stays closed.

Every user manages their own ways on the page *Sign-in security*
(`account.php`), reachable from a card on the backend start page and a box on
the frontend page *My data*. The droplet `[[LoginGuard]]` (or
`[[LoginGuard?text=…]]`) puts a link next to the logout link of a template.

## Admin tool

*Admin-Tools → Login Guard*, tabs:

- **People** – who has which ways, codes left, last confirmation, remembered
  devices, lock; filter by group. Actions: *request setup*, *exception* until a
  date (with reason), *reset* (removes all ways, codes and devices, asks for a
  new setup, sends a mail). Not for one's own account.
- **Log** – every setup, confirmation, failure, cancelled browser dialog and
  admin action; sortable, full view, CSV download. Kept 90 days by default
  (7–730, tab *Settings*).
- **Status** – version, domain (rpId) and origin, HTTPS, OpenSSL, sodium, key
  file, emergency switch, core "remember me"; the emergency steps.
- **Help** – help for administrators. Users find their help on `help.php`.
- **Settings** – per group:
  - level: off, recommended, required with grace period (days, sign-ins or
    until a date), required
  - a global deadline that makes the ticked groups required from that day on,
    with reminders 30, 7 and 1 days before (sign-in notice and mail)
  - "remember this device" for 0–365 days (administrators: off by default)

  A user in several groups gets the strictest rule.

Only members of the group *Administrators* can change anything; other users with
tool permission can only look.

## Security

- **Lock:** 5 failed confirmations lock the account for 15 minutes; every
  further lock within 24 h doubles, up to 24 h. The account holder gets a mail
  for each lock.
- **Mails** to the account holder on every change: way added or removed, new
  codes, code used, reset by an administrator.
- **Storage:** passkeys as public keys; app secrets encrypted (libsodium
  secretbox); recovery codes as HMAC. The key is in `var/login_guard/key.php`,
  outside the database, so a database dump alone reveals no secret.
- **Remember this device:** cookie `id.token` (httpOnly, Secure, SameSite=Lax),
  only the SHA-256 of the token is stored. The group setting is checked on
  every use.
- The core option "remember me" (`SMART_LOGIN`) skips the password; together
  with a remembered device nothing is asked at all. The *Status* tab shows
  whether it is on.

## Backup

**Back up `var/login_guard/key.php` together with the database.** Without it,
authenticator apps and recovery codes cannot be checked any more. Passkeys still
work, and every user can set up apps and codes again.

## Emergency

If nobody can get in any more (lost phone, broken key file), with server access:

1. Create the empty file `var/login_guard.off` in the WBCE root. Sign-in then
   needs only the password; every backend page shows a red warning and the log
   records it.
2. Sign in, fix the cause (e.g. reset the account in *People*).
3. Delete the file again.

Without file access, the *Status* tab shows the SQL statements that remove the
ways and the lock of one account in phpMyAdmin.

## Install

Download `login_guard-<version>.zip` from the
[releases](https://github.com/Beachbone/login_guard/releases) and
install it under *Add-ons → Modules*.

Building the ZIP yourself: `python3 build.py`, or pack the **contents** of the
folder `login_guard/` (files at the top level of the archive, no enclosing
folder – the WBCE 1.6 installer would otherwise extract into `modules/`).

WBCE does not install a ZIP with the same version number again (no message).
Raise the version for every change.

## Uninstall

Removes all tables and the key file. All administrators get a mail beforehand.
After that the password alone protects every account; passkeys, apps and codes
must be set up again after a new installation (the passkeys stay in the users'
devices and password managers and can be deleted there).

## Languages

German and English (texts in `lang/`, help in `help/`). Other languages fall
back to English.

## Backend layout

Follows the design system "WBCE 1.7 Backend" (`cp-*` classes, colour tokens).
WBCE 1.6 lacks both, so `css/fallback16.css` brings them, scoped to the module,
and is only loaded there.

## License

GNU GPL 2 or any later version, see [LICENSE](LICENSE).
Includes the QR code generator `qrcode.js` by Kazuhiko Arase under the [MIT license](login_guard/js/vendor/qrcode.LICENSE.txt).
Copyright and third-party notices: [NOTICE.txt](login_guard/NOTICE.txt).
