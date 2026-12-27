<?php
/**
 * Login Guard — obligation per group: grace period, deadline, exceptions, reminders.
 *
 * Levels: 0 off, 1 recommended, 2 required with grace period, 3 required.
 * The strictest group wins; the deadline raises its groups to 3.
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

const LG_LEVEL_OFF       = 0;
const LG_LEVEL_RECOMMEND = 1;
const LG_LEVEL_GRACE     = 2;
const LG_LEVEL_REQUIRED  = 3;
const LG_REMIND_DAYS     = [30, 7, 1];   // reminders before the deadline (sign-in and mail)

/** Settings of all groups: group_id => [level, grace_mode, grace_value, deadline]. */
function lg_group_rules(): array
{
    static $rules = null;
    if ($rules === null) {
        $rules = [];
        foreach (LgDb::rows("SELECT * FROM `{TP}mod_login_guard_groups`") as $r) {
            $rules[(int) $r['group_id']] = [
                'level'       => min(3, (int) $r['level']),
                'grace_mode'  => in_array($r['grace_mode'], ['days', 'logins', 'date'], true) ? $r['grace_mode'] : 'days',
                'grace_value' => (int) $r['grace_value'],
                'deadline'    => (int) $r['deadline'] === 1,
                'remember'    => isset($r['remember_days']) ? (int) $r['remember_days'] : ((int) $r['group_id'] === 1 ? 0 : 30),
            ];
        }
    }
    return $rules;
}

/** Global deadline (timestamp of the day, 00:00 site time) or 0. */
function lg_deadline(): int
{
    $row = LgDb::row("SELECT `value` FROM `{TP}mod_login_guard_meta` WHERE `name` = 'deadline'");
    return $row ? (int) $row['value'] : 0;
}

function lg_user_groups(int $uid): array
{
    $u = LgDb::row("SELECT `group_id`, `groups_id` FROM `{TP}users` WHERE `user_id` = ?", [$uid]);
    if (!$u) {
        return [];
    }
    $ids = array_filter(array_map('intval', explode(',', (string) $u['groups_id'])));
    $ids[] = (int) $u['group_id'];
    return array_values(array_unique(array_filter($ids)));
}

/** Can this user set up anything here at all? (passkeys need HTTPS, apps need libsodium) */
function lg_can_setup(): bool
{
    return lg_https() || lg_totp_available();
}

/**
 * Obligation of a user without a second factor:
 * ['level', 'grace' => null|['mode', 'until', 'left'], 'deadline', 'remind', 'exception', 'next', 'cannot'].
 */
function lg_policy(int $uid, ?int $now = null): array
{
    $now      = $now ?? time();
    // Read only: must not create rows.
    $user     = LgDb::row("SELECT * FROM `{TP}mod_login_guard_users` WHERE `user_id` = ?", [$uid]) ?: [];
    $rules    = lg_group_rules();
    $deadline = lg_deadline();
    $out      = ['level' => 0, 'grace' => null, 'deadline' => $deadline, 'remind' => 0,
                 'exception' => 0, 'next' => false, 'cannot' => false];

    $graceRules = [];
    $deadlineGroup = false;
    foreach (lg_user_groups($uid) as $gid) {
        $r = $rules[$gid] ?? null;
        if ($r === null) {
            continue;
        }
        $level = $r['level'];
        if ($r['deadline']) {
            $deadlineGroup = true;
            if ($deadline > 0 && $now >= $deadline) {
                $level = LG_LEVEL_REQUIRED;
            }
        }
        if ($level === LG_LEVEL_GRACE) {
            $graceRules[] = $r;
        }
        $out['level'] = max($out['level'], $level);
    }
    if ((int) ($user['setup_next'] ?? 0) === 1) {
        $out['level'] = LG_LEVEL_REQUIRED;
        $out['next']  = true;
    }

    // Expired rule wins, else the one ending first (dates before sign-in counts).
    if ($out['level'] === LG_LEVEL_GRACE) {
        $states = array_map(static fn ($r) => lg_grace_state($r, $user, $now), $graceRules);
        usort($states, static function (array $a, array $b): int {
            if ($a['expired'] !== $b['expired']) {
                return $a['expired'] ? -1 : 1;
            }
            if (($a['until'] > 0) !== ($b['until'] > 0)) {
                return $a['until'] > 0 ? -1 : 1;
            }
            return $a['until'] > 0 ? $a['until'] <=> $b['until'] : $a['left'] <=> $b['left'];
        });
        $out['grace'] = $states[0] ?? null;
        if ($out['grace'] !== null && $out['grace']['expired']) {
            $out['level'] = LG_LEVEL_REQUIRED;
        }
    }

    if ($deadlineGroup && $deadline > $now && $out['level'] < LG_LEVEL_REQUIRED) {
        $days = (int) ceil(($deadline - $now) / 86400);
        if ($days <= max(LG_REMIND_DAYS)) {
            $out['remind'] = $days;
        }
    }

    // An exception suspends the obligation; "set up at next sign-in" overrides it.
    $exc = (int) ($user['exc_until'] ?? 0);
    if ($exc > $now && !$out['next']) {
        $out['exception'] = $exc;
        $out['level']     = min($out['level'], LG_LEVEL_RECOMMEND);
        $out['remind']    = 0;
        $out['grace']     = null;
    }
    // Nothing can be set up (no HTTPS, no libsodium): never lock out.
    if (!lg_can_setup() && $out['level'] >= LG_LEVEL_GRACE) {
        $out['cannot'] = true;
        $out['level']  = LG_LEVEL_RECOMMEND;
        $out['grace']  = null;
        $out['remind'] = 0;
    }
    return $out;
}

/** ['mode', 'until' (ts, 0 for logins), 'left' (days or sign-ins), 'expired'] */
function lg_grace_state(array $rule, array $user, int $now): array
{
    $mode  = $rule['grace_mode'];
    $value = max(0, $rule['grace_value']);
    if ($mode === 'logins') {
        $left = $value - (int) ($user['grace_logins'] ?? 0);
        return ['mode' => 'logins', 'until' => 0, 'left' => max(0, $left), 'expired' => $left < 0];
    }
    if ($mode === 'date') {
        $until = $value;
    } else {
        $start = (int) ($user['grace_start'] ?? 0);
        $until = ($start > 0 ? $start : $now) + $value * 86400;
    }
    return ['mode' => $mode, 'until' => $until, 'left' => max(0, (int) ceil(($until - $now) / 86400)), 'expired' => $now >= $until];
}

/** Counts the sign-in for the grace period once per session and starts the day count. */
function lg_grace_touch(int $uid, array $policy): void
{
    if ($policy['level'] !== LG_LEVEL_GRACE || $policy['grace'] === null) {
        return;
    }
    if (($_SESSION['lg_counted'] ?? 0) === $uid) {
        return;
    }
    $_SESSION['lg_counted'] = $uid;
    lg_user($uid);   // ensure the row exists
    LgDb::exec(
        "UPDATE `{TP}mod_login_guard_users`
            SET `grace_logins` = `grace_logins` + 1,
                `grace_start` = IF(`grace_start` = 0, ?, `grace_start`)
          WHERE `user_id` = ?",
        [time(), $uid]
    );
}

/** After the first way is set up: the obligation is fulfilled, counters start over. */
function lg_policy_fulfilled(int $uid): void
{
    LgDb::exec(
        "UPDATE `{TP}mod_login_guard_users` SET `setup_next` = 0, `grace_start` = 0, `grace_logins` = 0, `reminded` = '' WHERE `user_id` = ?",
        [$uid]
    );
    unset($_SESSION['lg_policy'], $_SESSION['lg_later']);
}

// ── reminders before the deadline (no cron: at sign-in and on the admin page) ──

/** Sends the due reminder mail to one user (each of 30/7/1 days once). */
function lg_remind_user(int $uid, ?array $policy = null): void
{
    $policy = $policy ?? lg_policy($uid);
    if ($policy['remind'] <= 0 || lg_factor_count($uid) > 0) {
        return;
    }
    $due = 0;
    foreach (LG_REMIND_DAYS as $d) {
        if ($policy['remind'] <= $d) {
            $due = $d;
        }
    }
    if ($due === 0) {
        return;
    }
    $user = lg_user($uid);
    $sent = array_filter(explode(',', (string) ($user['reminded'] ?? '')));
    if (in_array((string) $due, $sent, true)) {
        return;
    }
    // Mark lower thresholds as sent too (no flood after a long absence).
    foreach (LG_REMIND_DAYS as $d) {
        if ($d >= $due) {
            $sent[] = (string) $d;
        }
    }
    LgDb::exec(
        "UPDATE `{TP}mod_login_guard_users` SET `reminded` = ? WHERE `user_id` = ?",
        [implode(',', array_unique($sent)), $uid]
    );
    $txt = lg_lang();
    lg_notify($uid, sprintf($txt['MAIL_WHAT_REMIND'], lg_date($policy['deadline']), $policy['remind']), 'MAIL_SUBJECT_REMIND', 'MAIL_INTRO_REMIND');
}

/** Reminders for all users concerned; called from the admin page, at most every hour. */
function lg_remind_all(): void
{
    $deadline = lg_deadline();
    if ($deadline <= time()) {
        return;
    }
    $row = LgDb::row("SELECT `value` FROM `{TP}mod_login_guard_meta` WHERE `name` = 'remind_run'");
    if ($row && time() - (int) $row['value'] < 3600) {
        return;
    }
    LgDb::exec("REPLACE INTO `{TP}mod_login_guard_meta` (`name`, `value`) VALUES ('remind_run', ?)", [(string) time()]);
    $groups = array_keys(array_filter(lg_group_rules(), static fn ($r) => $r['deadline']));
    if (!$groups) {
        return;
    }
    foreach (LgDb::rows("SELECT `user_id`, `group_id`, `groups_id` FROM `{TP}users` WHERE `active` = 1") as $u) {
        $ids = array_map('intval', explode(',', (string) $u['groups_id']));
        $ids[] = (int) $u['group_id'];
        if (array_intersect($ids, $groups)) {
            try {
                lg_remind_user((int) $u['user_id']);
            } catch (Throwable $e) {
                lg_log('mail_fail', (int) $u['user_id'], mb_substr($e->getMessage(), 0, 120));
            }
        }
    }
}

/** Date only, in the user's format. */
function lg_date(int $ts): string
{
    // The initialize hook runs before the core sets the user's format.
    $fmt = defined('DATE_FORMAT') ? (string) DATE_FORMAT : (string) ($_SESSION['DATE_FORMAT'] ?? '');
    if ($fmt === '' && defined('DEFAULT_DATE_FORMAT')) {
        $fmt = (string) DEFAULT_DATE_FORMAT;
    }
    $off = defined('TIMEZONE') && is_numeric(TIMEZONE) ? (int) TIMEZONE : (int) ($_SESSION['TIMEZONE'] ?? 0);
    return gmdate($fmt !== '' ? $fmt : 'd.m.Y', $ts + $off);
}

/** Text that describes the remaining grace period. */
function lg_grace_text(array $policy): string
{
    $txt = lg_lang();
    $g   = $policy['grace'];
    if ($policy['remind'] > 0 && $policy['level'] < LG_LEVEL_GRACE) {
        return sprintf($txt['P_REMIND'], lg_date($policy['deadline']), $policy['remind']);
    }
    if ($g === null) {
        return '';
    }
    if ($g['mode'] === 'logins') {
        return $g['left'] === 0 ? $txt['P_GRACE_LAST'] : sprintf($txt['P_GRACE_LOGINS'], $g['left']);
    }
    return sprintf($txt['P_GRACE_UNTIL'], lg_date($g['until'] - 1), $g['left']);
}

/** 'YYYY-MM-DD' → timestamp of 00:00 (with $end: of the next day); 0 if invalid. */
function lg_day_ts(string $ymd, bool $end = false): int
{
    if (!preg_match('~^(\d{4})-(\d{2})-(\d{2})$~', trim($ymd), $m) || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
        return 0;
    }
    $off = defined('TIMEZONE') && is_numeric(TIMEZONE) ? (int) TIMEZONE : 0;
    return gmmktime(0, 0, 0, (int) $m[2], (int) $m[3] + ($end ? 1 : 0), (int) $m[1]) - $off;
}

/** Counterpart of lg_day_ts() for <input type="date">. */
function lg_day_str(int $ts, bool $end = false): string
{
    if ($ts <= 0) {
        return '';
    }
    $off = defined('TIMEZONE') && is_numeric(TIMEZONE) ? (int) TIMEZONE : 0;
    return gmdate('Y-m-d', $ts + $off - ($end ? 1 : 0));
}

/** Saves the settings of one group. */
function lg_group_save(int $gid, int $level, string $mode, int $value, bool $deadline, int $remember): void
{
    LgDb::exec(
        "REPLACE INTO `{TP}mod_login_guard_groups` (`group_id`, `level`, `grace_mode`, `grace_value`, `deadline`, `remember_days`) VALUES (?, ?, ?, ?, ?, ?)",
        [$gid, max(0, min(3, $level)), in_array($mode, ['days', 'logins', 'date'], true) ? $mode : 'days', max(0, $value), $deadline ? 1 : 0,
         max(0, min(LG_REMEMBER_MAX, $remember))]
    );
}

function lg_deadline_save(int $ts): void
{
    LgDb::exec("REPLACE INTO `{TP}mod_login_guard_meta` (`name`, `value`) VALUES ('deadline', ?)", [(string) max(0, $ts)]);
}

/** Short sentence about the obligation for the start card and the frontend box ('' if none). */
function lg_policy_note(int $uid): string
{
    try {
        $p = lg_policy($uid);
    } catch (Throwable $e) {
        return '';
    }
    $txt = lg_lang();
    if ($p['cannot'] || $p['level'] === LG_LEVEL_OFF) {
        return '';
    }
    if ($p['level'] >= LG_LEVEL_GRACE || $p['remind'] > 0) {
        return lg_grace_text($p);
    }
    return $p['exception'] > 0 ? sprintf($txt['P_EXCEPTION'], lg_date($p['exception'] - 1)) : $txt['P_RECOMMEND'];
}
