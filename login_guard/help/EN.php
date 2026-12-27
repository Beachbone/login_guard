<?php
/**
 * Login Guard — Help texts (English), rendered by lg_help_body().
 *
 * @category    module
 * @package     login_guard
 * @author      Jürgen Auerbach
 * @copyright   2026 Jürgen Auerbach
 * @license     GNU GPL2 (or any later version), see LICENSE.txt and NOTICE.txt
 * @link        https://github.com/Beachbone/login_guard
 * @platform    WBCE CMS 1.6.11+ and 1.7
 */
defined('WB_PATH') or die('No direct access');

return [
    'title'       => 'Help for sign-in security',
    'intro'       => 'After the password, the sign-in asks for a second method: a passkey, a code from an authenticator app or a recovery code. Somebody who only knows your password cannot get in.',
    'toc'         => 'Contents',
    'part_user'   => 'For everybody',
    'part_admin'  => 'For administrators',
    'back_account'=> 'To sign-in security',
    'back_verify' => 'Back to the confirmation',
    'admin_link'  => 'Help for administrators',
    'admin_intro' => 'How to set up Login Guard for your website and what to do in an emergency. The help for all users (setup, device problems) is a separate page that is also reachable before the confirmation.',
    'user_hint'   => 'Point users with setup questions to this page.',
    'user_link'   => 'Open help for everybody',
    'top'         => 'To the top',

    'user' => [
        ['id' => 'wege', 'title' => 'Which method suits me?', 'body' => [
            'You can set up several methods and use any of them at each sign-in. Set up at least two, so you are not locked out when a device is missing.',
            [
                'Security key (FIDO stick for USB or NFC): the most reliable, works on any computer. The passkey stays on the stick.',
                'Passkey on the phone or in a password manager (Google, Apple, Samsung, Bitwarden, 1Password …): convenient, often synced to your other devices.',
                'Passkey on the computer (e.g. Windows Hello): stays on this one computer.',
                'Authenticator app (Aegis, 2FAS, Google or Microsoft Authenticator …): shows a new six-digit code every 30 seconds. Good as a second method.',
                'Recovery codes: ten one-time codes for emergencies, not a method for every day.',
            ],
            'Every device may have its own passkey – for example one on the phone and one on the security key.',
            'Not every browser and operating system offers every method: Linux, for example, has no built-in passkey store, and Firefox only offers the security key there. What works where is described under “When something does not work”. The authenticator app and the recovery codes work everywhere.',
        ]],
        ['id' => 'passkey', 'title' => 'Set up a passkey', 'body' => [
            ['#ol',
                'Open the page “Sign-in security” (link on the backend start page or under “My data”).',
                'Click “Add passkey”.',
                'The browser asks where to store the passkey: on this device (if it supports this), on the phone (QR code) or on a security key. Then confirm with fingerprint, face, PIN or screen lock.',
                'The passkey shows up in the list. “Rename” gives it a name you recognise.',
                'With the first method, the page creates your recovery codes – store them safely and tick “I have stored the codes safely”.',
            ],
            '“Check passkey” tests at any time whether a passkey still works.',
        ]],
        ['id' => 'handy', 'title' => 'Sign in on a computer with the phone (QR code)', 'body' => [
            'If the passkey is on the phone, the browser on the computer shows a QR code.',
            [
                'Turn on Bluetooth on computer and phone. No pairing is needed – Bluetooth only checks that the phone is nearby.',
                'Both devices need internet.',
                'Scan the QR code with the camera app or Google Lens. Some vendor scanners (e.g. Xiaomi) only show the text “FIDO:/…” – use the camera app or Google Lens then.',
            ],
        ]],
        ['id' => 'app', 'title' => 'Set up an authenticator app', 'body' => [
            ['#ol',
                'Install an app on the phone, e.g. Aegis, 2FAS, Google or Microsoft Authenticator.',
                'On the page “Sign-in security”, click “Set up app” at “Authenticator app”.',
                'Add a new account in the app and scan the QR code. If that does not work, type or copy the key below the QR code.',
                'Enter the six-digit code from the app and click “Confirm app”.',
            ],
            'If the code does not fit, the phone clock is usually wrong: turn on “automatic time” in its settings.',
        ]],
        ['id' => 'codes', 'title' => 'Recovery codes', 'body' => [
            [
                'You get ten codes. Each works exactly once.',
                'Print them or store them in a password manager – not on the same phone that holds the passkey or the app.',
                'The codes are shown only once. They stay on the page until you tick “I have stored the codes safely” and click “Done” – until then the page does not let you go on (signing out and help still work). If you signed out before, confirm it later on the page “Sign-in security” – or create new codes if you no longer have them.',
                '“Create new codes” makes all previous ones invalid.',
                'When you use a code, you get a mail. When only a few are left, create new ones.',
            ],
            'Signing in with a code: on the confirmation page open “No access to passkey or app?” and enter the code (upper/lower case and the hyphen do not matter).',
        ]],
        ['id' => 'merken', 'title' => 'Remember a device', 'body' => [
            'On your own devices you can skip the second step for some days: tick “Remember this device for … days” when confirming, when adding a passkey or an app, or use “Remembered devices” on the page “Sign-in security”. The password is still needed.',
            'Only on devices that nobody else uses. Whether and how long this is allowed is set per group by the administration. Under “Remembered devices” you can forget single or all devices.',
        ]],
        ['id' => 'probleme', 'title' => 'When something does not work', 'body' => [
            [
                'Android: the passkey dialog takes more than 10 seconds on some devices. If it reports an “unknown error”, simply try again – often the second or third try works. If not: update Google Play services, turn off battery saving for the password manager, check the passkey provider in the settings.',
                'Linux: there is no built-in passkey store. A security key needs udev rules (package libfido2-1 or libu2f-udev). Browsers installed as Flatpak or Snap often do not see USB keys or Bluetooth.',
                'Linux with a phone: the QR code only appears in Chromium browsers (Chrome, Vivaldi, Edge …) and only with working Bluetooth. Firefox on Linux only offers the security key.',
                'Chrome with a Google account can offer passkeys from the Google Password Manager directly. Vivaldi and Firefox cannot – use the phone there.',
                'Cancelled or timed out: the dialog was closed or not confirmed in time. Simply try again.',
                'After five wrong attempts the account is locked, first for 15 minutes, longer when it happens again. You get a mail then. If it was not you, somebody knows your password – change it.',
            ],
        ]],
        ['id' => 'verloren', 'title' => 'Phone or key lost', 'body' => [
            ['#ol',
                'Sign in with another method or a recovery code.',
                'On the page “Sign-in security”, delete the lost passkey or app and set up a new method.',
                'Without any method and code left: ask the administration to reset your sign-in security. Then you set everything up again at the next sign-in.',
            ],
            'Every change to your sign-in security sends you a mail. If one arrives that was not you: change your password right away and tell the administration.',
        ]],
    ],

    'admin' => [
        ['id' => 'pflicht', 'title' => 'Obligation per group', 'body' => [
            'Tab “Settings”. One level per group:',
            [
                'Off: no notice.',
                'Recommended: notice on the start page and under “My data”.',
                'Required with grace period: the setup is offered after the sign-in, with “Later”. The period runs in days or sign-ins from the first sign-in after switching it on, or until a date. Then it is required.',
                'Required: after the sign-in the setup comes directly, without a way into the backend or the website.',
            ],
            'Deadline: from this day the second method is required for the ticked groups. Before that there are reminders 30, 7 and 1 day ahead – at the sign-in and by mail.',
            'For members of several groups the strictest rule applies. Without HTTPS or without libsodium the module can only recommend.',
            'Tip: start with “Recommended” or a generous grace period and switch to required later.',
        ]],
        ['id' => 'personen', 'title' => 'People: exceptions, require setup, reset', 'body' => [
            'Tab “People”. A red counter on the tab shows how many active people have not set up a required method yet.',
            [
                'Exception …: enter a reason and an end date. Up to and including that day nothing is required. It is logged. Not possible for the own account.',
                'Require setup: the person has to set up a method at the next sign-in, regardless of the group and also during an exception.',
                'Reset (device lost): deletes all sign-in methods, recovery codes and remembered devices, lifts a lock and requires the setup. The person gets a mail; a running session has to confirm again within 15 seconds. Only another administrator can reset the own account.',
            ],
            'Before a reset, make sure the request really comes from that person – for example by calling back.',
        ]],
        ['id' => 'geraete', 'title' => 'Setting up “remember device”', 'body' => [
            'Tab “Settings”, column “Remember device”: for this many days a remembered device is not asked for the second method; 0 = not allowed. For several groups the smallest value applies. Administrators start with 0.',
            'Caution if the core option “Remember me” is on (see tab “Status”): a browser with that cookie and a remembered device then asks for neither the password nor the second method.',
        ]],
        ['id' => 'notweg', 'title' => 'Emergency and backup', 'body' => [
            'What to do with a locked-out account is on the tab “Status” under “Locked out – what now?”: recovery code, reset by another administrator, emergency switch via FTP (empty file var/login_guard.off) or SQL for phpMyAdmin.',
            [
                'Back up the folder var/login_guard (key file) with every backup. Without it, authenticator apps and recovery codes no longer work after a restore; passkeys do.',
                'Ideally at least two people have administrator rights with a second method set up.',
                'When the module is uninstalled, all administrators get a mail; from then on only the password protects the sign-in.',
            ],
        ]],
        ['id' => 'protokoll', 'title' => 'Log', 'body' => [
            'Tab “Log”: sign-ins, failed attempts, locks, changes of sign-in methods, mails and changes of the rules. It starts with the latest 50 entries, “All” shows the whole log, “Download CSV” saves it as a table (e.g. for LibreOffice or Excel). Click a column header to sort.',
            'How long entries are kept (7 to 730 days, default 90) is set on the tab “Settings”. IP addresses are stored shortened.',
        ]],
    ],
];
