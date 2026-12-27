<?php
/**
 * Login Guard (2FA) — second factor after the password for WBCE CMS 1.6.11+ and 1.7.
 * Passkeys, authenticator apps and recovery codes for backend and frontend sign-ins,
 * hooked in through initialize.php without changes to the core.
 *
 * Emergency switch (server access): create var/login_guard.off in the WBCE root.
 *
 * Includes the QR code generator js/vendor/qrcode.js by Kazuhiko Arase (MIT license),
 * see js/vendor/qrcode.LICENSE.txt.
 *
 * @category    module
 * @package     login_guard
 * @author      Jürgen Auerbach
 * @copyright   2026 Jürgen Auerbach
 * @license     GNU GPL2 (or any later version), see LICENSE.txt and NOTICE.txt
 * @link        https://github.com/Beachbone/login_guard
 * @platform    1.6|1.7
 */
$module_directory   = 'login_guard';
$module_name        = 'Login Guard (2FA)';
$module_function    = 'tool,initialize';
$module_version     = '0.5.1';
$module_platform    = '1.6|1.7';
$module_author      = 'Jürgen Auerbach';
$module_license     = 'GNU GPL2 (or any later version)';
$module_icon        = 'fa fa-shield';
$module_description = 'Second factor after the password (passkeys, authenticator app, recovery codes) for backend and frontend sign-ins. '
                    . 'Works without changes to the core.';

/**
 * Version history
 *
 * 0.5.1 - platform corrected to 1.6|1.7; no code changes
 * 0.5.0 - first beta; $module_status removed from info.php
 * 0.4.10 - full license texts (GPL 2, MIT for qrcode.js), NOTICE.txt, file headers; no code changes
 * 0.4.9 - code cleanup, LICENSE.txt, info completed
 * 0.4.8 - new recovery codes block every page until "stored safely" is ticked; late confirmation
 * 0.4.7 - help corrections, admin tab "Help", log retention setting, full log view and CSV export
 * 0.4.6 - help page for users and administrators
 * 0.4.5 - admin tab "Status": emergency steps with SQL, smart-login hint
 * 0.4.4 - security review: escalating lock with mail, uninstall mail to administrators
 * 0.4.3 - sortable log columns
 * 0.4.2 - admin tool with tabs after the design system "WBCE 1.7 Backend"
 * 0.4.1 - remember the device also when adding a way, and by button
 * 0.4.0 - remember this device per group, account overview, reset by administrators
 * 0.3.0 - obligation per group: grace period, deadline, exceptions, reminders; droplet
 * 0.2.1 - authenticator app (TOTP), recovery codes, key file, mails to the account holder
 * 0.1.0 - gate after the password, confirmation page, passkeys, admin tool, log, emergency switch
 */
