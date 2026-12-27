<?php
/**
 * Login Guard — creates the tables (also run by upgrade.php).
 * Credential ids can be up to 1023 bytes: the unique key uses their SHA-256.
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

$lgSql = [
    "CREATE TABLE IF NOT EXISTS `{TP}mod_login_guard_factors` (
        `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
        `user_id`     INT UNSIGNED NOT NULL,
        `type`        VARCHAR(16) NOT NULL DEFAULT 'passkey',
        `name`        VARCHAR(100) NOT NULL DEFAULT '',
        `cred_id`     TEXT NULL,
        `cred_hash`   CHAR(64) NULL,
        `public_key`  TEXT NULL,
        `alg`         INT NOT NULL DEFAULT 0,
        `sign_count`  BIGINT UNSIGNED NOT NULL DEFAULT 0,
        `aaguid`      CHAR(32) NOT NULL DEFAULT '',
        `transports`  VARCHAR(100) NOT NULL DEFAULT '',
        `secret`      TEXT NULL,
        `created`     INT UNSIGNED NOT NULL DEFAULT 0,
        `last_used`   INT UNSIGNED NOT NULL DEFAULT 0,
        PRIMARY KEY (`id`),
        UNIQUE KEY `cred_hash` (`cred_hash`),
        KEY `user_id` (`user_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

    "CREATE TABLE IF NOT EXISTS `{TP}mod_login_guard_users` (
        `user_id`      INT UNSIGNED NOT NULL,
        `user_handle`  CHAR(32) NOT NULL,
        `fails`        INT UNSIGNED NOT NULL DEFAULT 0,
        `locked_until` INT UNSIGNED NOT NULL DEFAULT 0,
        PRIMARY KEY (`user_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

    // grace_mode days|logins|date; grace_value = days, sign-ins or timestamp.
    "CREATE TABLE IF NOT EXISTS `{TP}mod_login_guard_groups` (
        `group_id`    INT UNSIGNED NOT NULL,
        `level`       TINYINT UNSIGNED NOT NULL DEFAULT 0,
        `grace_mode`  VARCHAR(8) NOT NULL DEFAULT 'days',
        `grace_value` INT UNSIGNED NOT NULL DEFAULT 14,
        `deadline`    TINYINT UNSIGNED NOT NULL DEFAULT 0,
        PRIMARY KEY (`group_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

    "CREATE TABLE IF NOT EXISTS `{TP}mod_login_guard_log` (
        `id`      INT UNSIGNED NOT NULL AUTO_INCREMENT,
        `time`    INT UNSIGNED NOT NULL,
        `user_id` INT UNSIGNED NOT NULL DEFAULT 0,
        `actor`   INT UNSIGNED NOT NULL DEFAULT 0,
        `event`   VARCHAR(32) NOT NULL,
        `detail`  VARCHAR(255) NOT NULL DEFAULT '',
        `ip`      VARCHAR(64) NOT NULL DEFAULT '',
        PRIMARY KEY (`id`),
        KEY `time` (`time`),
        KEY `user_id` (`user_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

    "CREATE TABLE IF NOT EXISTS `{TP}mod_login_guard_codes` (
        `id`      INT UNSIGNED NOT NULL AUTO_INCREMENT,
        `user_id` INT UNSIGNED NOT NULL,
        `hash`    CHAR(64) NOT NULL,
        `created` INT UNSIGNED NOT NULL DEFAULT 0,
        `used`    INT UNSIGNED NOT NULL DEFAULT 0,
        PRIMARY KEY (`id`),
        KEY `user_id` (`user_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

    "CREATE TABLE IF NOT EXISTS `{TP}mod_login_guard_devices` (
        `id`        INT UNSIGNED NOT NULL AUTO_INCREMENT,
        `user_id`   INT UNSIGNED NOT NULL,
        `hash`      CHAR(64) NOT NULL,
        `label`     VARCHAR(100) NOT NULL DEFAULT '',
        `created`   INT UNSIGNED NOT NULL DEFAULT 0,
        `expires`   INT UNSIGNED NOT NULL DEFAULT 0,
        `last_used` INT UNSIGNED NOT NULL DEFAULT 0,
        PRIMARY KEY (`id`),
        KEY `user_id` (`user_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

    "CREATE TABLE IF NOT EXISTS `{TP}mod_login_guard_meta` (
        `name`  VARCHAR(64) NOT NULL,
        `value` TEXT NOT NULL,
        PRIMARY KEY (`name`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
];
foreach ($lgSql as $lgQuery) {
    $database->query($lgQuery);
}

// Columns added in 0.3.0.
$lgColumns = [
    'grace_start'  => "INT UNSIGNED NOT NULL DEFAULT 0",
    'grace_logins' => "INT UNSIGNED NOT NULL DEFAULT 0",
    'setup_next'   => "TINYINT UNSIGNED NOT NULL DEFAULT 0",
    'exc_until'    => "INT UNSIGNED NOT NULL DEFAULT 0",
    'exc_reason'   => "VARCHAR(255) NOT NULL DEFAULT ''",
    'exc_by'       => "INT UNSIGNED NOT NULL DEFAULT 0",
    'reminded'     => "VARCHAR(32) NOT NULL DEFAULT ''",
    'reset_at'     => "INT UNSIGNED NOT NULL DEFAULT 0",
    // 0.4.4
    'lock_count'   => "SMALLINT UNSIGNED NOT NULL DEFAULT 0",
    'lock_last'    => "INT UNSIGNED NOT NULL DEFAULT 0",
];
foreach ($lgColumns as $lgCol => $lgDef) {
    $lgRes = $database->query("SHOW COLUMNS FROM `{TP}mod_login_guard_users` LIKE '" . $lgCol . "'");
    if (!is_object($lgRes) || !$lgRes->fetchRow()) {
        $database->query("ALTER TABLE `{TP}mod_login_guard_users` ADD `" . $lgCol . "` " . $lgDef);
    }
}

// 0.4.0: "remember this device" per group; administrators start without it.
$lgRes = $database->query("SHOW COLUMNS FROM `{TP}mod_login_guard_groups` LIKE 'remember_days'");
if (!is_object($lgRes) || !$lgRes->fetchRow()) {
    $database->query("ALTER TABLE `{TP}mod_login_guard_groups` ADD `remember_days` SMALLINT UNSIGNED NOT NULL DEFAULT 30");
    $database->query("UPDATE `{TP}mod_login_guard_groups` SET `remember_days` = 0 WHERE `group_id` = 1");
}

// Droplet [[LoginGuard]].
$lgRes = $database->query("SHOW TABLES LIKE '{TP}mod_droplets'");
if (is_object($lgRes) && $lgRes->fetchRow()) {
    $lgRes = $database->query("SELECT `id` FROM `{TP}mod_droplets` WHERE `name` = 'LoginGuard'");
    if (!is_object($lgRes) || !$lgRes->fetchRow()) {
        $lgCode = "\$lgFile = WB_PATH . '/modules/login_guard/droplet.php';\n"
                . "if (!is_file(\$lgFile)) {\n    return '';\n}\n"
                . "\$lgArgs = isset(\$text) ? ['text' => (string) \$text] : [];\n"
                . "return (string) (include \$lgFile);";
        $database->query(
            "INSERT INTO `{TP}mod_droplets` (`name`, `code`, `description`, `modified_when`, `modified_by`, `active`, `admin_edit`, `admin_view`, `show_wysiwyg`, `comments`) VALUES ('LoginGuard', '"
            . $database->escapeString($lgCode) . "', '"
            . $database->escapeString('Login Guard: link to the sign-in security page for signed-in users (empty otherwise).') . "', "
            . time() . ", 0, 1, 0, 1, 0, '"
            . $database->escapeString("Use: [[LoginGuard]] or [[LoginGuard?text=My sign-in security]] – best next to the logout link of the template.") . "')"
        );
    }
}
unset($lgSql, $lgQuery, $lgColumns, $lgCol, $lgDef, $lgRes, $lgCode);
