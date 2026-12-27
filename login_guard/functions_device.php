<?php
/**
 * Login Guard — "remember this device": skips the second factor for some days.
 * The cookie holds "id.token", the table only the SHA-256 of the token.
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

const LG_REMEMBER_DEFAULT = 30;   // days for groups without a saved setting (Administrators: 0)
const LG_REMEMBER_MAX     = 365;

/** Days this user may remember a device (strictest group, 0 = not allowed). */
function lg_remember_days(int $uid): int
{
    $rules = lg_group_rules();
    $days  = null;
    foreach (lg_user_groups($uid) as $gid) {
        $d    = isset($rules[$gid]) ? $rules[$gid]['remember'] : ($gid === 1 ? 0 : LG_REMEMBER_DEFAULT);
        $days = $days === null ? $d : min($days, $d);
    }
    return max(0, min(LG_REMEMBER_MAX, (int) ($days ?? 0)));
}

function lg_device_cookie(): string
{
    return 'lg_dev_' . substr(hash('sha256', WB_URL), 0, 10);
}

function lg_cookie_path(): string
{
    $path = rtrim((string) parse_url(WB_URL, PHP_URL_PATH), '/');
    return $path === '' ? '/' : $path . '/';
}

function lg_device_set_cookie(string $value, int $expires): void
{
    if (headers_sent()) {
        return;
    }
    setcookie(lg_device_cookie(), $value, [
        'expires'  => $expires,
        'path'     => lg_cookie_path(),
        'secure'   => lg_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

/** Short device name from the user agent, e.g. "Firefox · Linux". */
function lg_device_label(string $ua): string
{
    $browser = 'Browser';
    foreach (['Edg/' => 'Edge', 'OPR/' => 'Opera', 'Vivaldi' => 'Vivaldi', 'SamsungBrowser' => 'Samsung Internet',
              'Firefox/' => 'Firefox', 'Chrome/' => 'Chrome', 'Safari/' => 'Safari'] as $needle => $name) {
        if (stripos($ua, $needle) !== false) {
            $browser = $name;
            break;
        }
    }
    $os = lg_os_name($ua);
    return mb_substr($browser . ($os !== '' ? ' · ' . $os : ''), 0, 100);
}

/** Remembers the current device after a confirmed second factor. */
function lg_device_remember(int $uid): bool
{
    $days = lg_remember_days($uid);
    if ($days <= 0) {
        return false;
    }
    $token   = bin2hex(random_bytes(32));
    $now     = time();
    $expires = $now + $days * 86400;
    $label   = lg_device_label((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));
    LgDb::exec(
        "INSERT INTO `{TP}mod_login_guard_devices` (`user_id`, `hash`, `label`, `created`, `expires`, `last_used`) VALUES (?, ?, ?, ?, ?, ?)",
        [$uid, hash('sha256', $token), $label, $now, $expires, $now]
    );
    $row = LgDb::row("SELECT MAX(`id`) AS `id` FROM `{TP}mod_login_guard_devices` WHERE `user_id` = ? AND `hash` = ?", [$uid, hash('sha256', $token)]);
    lg_device_set_cookie((int) ($row['id'] ?? 0) . '.' . $token, $expires);
    lg_log('device_add', $uid, sprintf('%s · %d', $label, $days));
    return true;
}

/** Id of the remembered device in this browser that is valid for the user, else 0. */
function lg_device_current(int $uid): int
{
    $raw = (string) ($_COOKIE[lg_device_cookie()] ?? '');
    if (!preg_match('~^(\d+)\.([0-9a-f]{64})$~', $raw, $m)) {
        return 0;
    }
    $row = LgDb::row("SELECT * FROM `{TP}mod_login_guard_devices` WHERE `id` = ? AND `user_id` = ?", [(int) $m[1], $uid]);
    if (!$row || !hash_equals((string) $row['hash'], hash('sha256', $m[2]))) {
        return 0;
    }
    $now  = time();
    $days = lg_remember_days($uid);
    // The current group setting also limits older entries.
    if ((int) $row['expires'] <= $now || $days <= 0 || (int) $row['created'] + $days * 86400 <= $now) {
        LgDb::exec("DELETE FROM `{TP}mod_login_guard_devices` WHERE `id` = ?", [(int) $row['id']]);
        lg_device_set_cookie('', 1);
        return 0;
    }
    return (int) $row['id'];
}

/** Gate: lets a remembered device through instead of the confirmation page. */
function lg_device_pass(int $uid): bool
{
    if (lg_locked_for($uid) > 0) {
        return false;
    }
    $id = lg_device_current($uid);
    if ($id <= 0) {
        return false;
    }
    LgDb::exec("UPDATE `{TP}mod_login_guard_devices` SET `last_used` = ? WHERE `id` = ?", [time(), $id]);
    $row = LgDb::row("SELECT `label` FROM `{TP}mod_login_guard_devices` WHERE `id` = ?", [$id]);
    lg_log('device_ok', $uid, (string) ($row['label'] ?? ''));
    return true;
}

function lg_devices(int $uid): array
{
    LgDb::exec("DELETE FROM `{TP}mod_login_guard_devices` WHERE `user_id` = ? AND `expires` <= ?", [$uid, time()]);
    return LgDb::rows("SELECT * FROM `{TP}mod_login_guard_devices` WHERE `user_id` = ? ORDER BY `last_used` DESC, `id` DESC", [$uid]);
}

/** Removes one remembered device ($id > 0) or all of them; returns the number removed. */
function lg_devices_delete(int $uid, int $id = 0): int
{
    $cur  = lg_device_current($uid);
    $rows = $id > 0
        ? LgDb::rows("SELECT `id` FROM `{TP}mod_login_guard_devices` WHERE `user_id` = ? AND `id` = ?", [$uid, $id])
        : LgDb::rows("SELECT `id` FROM `{TP}mod_login_guard_devices` WHERE `user_id` = ?", [$uid]);
    foreach ($rows as $r) {
        LgDb::exec("DELETE FROM `{TP}mod_login_guard_devices` WHERE `id` = ?", [(int) $r['id']]);
        if ((int) $r['id'] === $cur) {
            lg_device_set_cookie('', 1);
        }
    }
    return count($rows);
}

/** Expired entries of all users (called from the admin page). */
function lg_devices_prune(): void
{
    LgDb::exec("DELETE FROM `{TP}mod_login_guard_devices` WHERE `expires` <= ?", [time()]);
}
