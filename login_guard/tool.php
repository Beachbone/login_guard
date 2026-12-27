<?php
/**
 * Login Guard — admin tool (tabs people, log, status, help, settings).
 * Changes by administrators only, POST/redirect/GET with a flash message.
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
require_once __DIR__ . '/functions.php';

$txt = lg_lang();

if (class_exists('I')) {
    if (!lg_is17()) {
        I::insertCssFile(lg_url('css/fallback16.css'), 'HEAD BTM-', 'login_guard_fallback16');
    }
    I::insertJsFile(lg_url('js/login_guard.js') . '?v=' . (string) @filemtime(__DIR__ . '/js/login_guard.js'), 'BODY BTM-', 'login_guard_js');
}

$tabs = [
    'people'   => ['fa-users', $txt['TAB_PEOPLE']],
    'log'      => ['fa-list', $txt['TAB_LOG']],
    'status'   => ['fa-info-circle', $txt['TAB_STATUS']],
    'help'     => ['fa-question-circle', $txt['TAB_HELP']],
    'settings' => ['fa-cog', $txt['TAB_SETTINGS']],
];
$tab     = (string) ($_GET['tab'] ?? '');
$tab     = isset($tabs[$tab]) ? $tab : 'people';
$toolUrl = (defined('ADMIN_URL') ? ADMIN_URL : lg_admin_url()) . '/admintools/tool.php?tool=' . LG_DIR;
$filter  = (int) ($_GET['lg_group'] ?? 0);

// ── changes (administrators only, FTAN, then redirect with a flash message) ──
$isAdmin = lg_is_admin();
$me      = (int) ($_SESSION['USER_ID'] ?? 0);
$msgOk   = '';
$msgErr  = '';
$action  = (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') ? (string) ($_POST['lg_do'] ?? '') : '';
if ($action !== '') {
    if (!$isAdmin) {
        $msgErr = $txt['ERR_ADMIN_ONLY'];
    } elseif (!$admin->checkFTAN()) {
        $msgErr = $txt['ERR_TOKEN'];
    } else {
        try {
            $target = (int) ($_POST['uid'] ?? 0);
            switch ($action) {
                case 'rules':
                    $levels = (array) ($_POST['level'] ?? []);
                    foreach ($levels as $gid => $level) {
                        $gid  = (int) $gid;
                        $mode = (string) ($_POST['mode'][$gid] ?? 'days');
                        $val  = $mode === 'date'
                            ? lg_day_ts((string) ($_POST['gdate'][$gid] ?? ''), true)
                            : (int) ($_POST['gnum'][$gid] ?? 0);
                        if ((int) $level === LG_LEVEL_GRACE && $mode === 'date' && $val === 0) {
                            throw new RuntimeException($txt['ERR_GRACE_DATE']);
                        }
                        lg_group_save($gid, (int) $level, $mode, $val, !empty($_POST['dl'][$gid]), (int) ($_POST['remember'][$gid] ?? 0));
                    }
                    $dl = trim((string) ($_POST['deadline'] ?? ''));
                    $ts = $dl === '' ? 0 : lg_day_ts($dl);
                    if ($dl !== '' && $ts === 0) {
                        throw new RuntimeException($txt['ERR_DEADLINE']);
                    }
                    lg_deadline_save($ts);
                    lg_log('rules_saved', $me, $ts > 0 ? lg_date($ts) : '');
                    $msgOk = $txt['MSG_RULES_SAVED'];
                    break;
                case 'log_days':
                    $days = (int) ($_POST['log_days'] ?? 0);
                    if ($days < LG_LOG_DAYS_MIN || $days > LG_LOG_DAYS_MAX) {
                        throw new RuntimeException(sprintf($txt['ERR_LOG_DAYS'], LG_LOG_DAYS_MIN, LG_LOG_DAYS_MAX));
                    }
                    lg_log_days_save($days);
                    lg_log('log_days', $me, sprintf($txt['LOG_DAYS_DETAIL'], $days));
                    $msgOk = $txt['MSG_LOG_DAYS'];
                    break;
                case 'exc_set':
                    $until  = lg_day_ts((string) ($_POST['exc_until'] ?? ''), true);
                    $reason = trim(mb_substr((string) ($_POST['exc_reason'] ?? ''), 0, 255));
                    if ($target === $me) {
                        throw new RuntimeException($txt['ERR_EXC_SELF']);
                    }
                    if ($until <= time() || $reason === '') {
                        throw new RuntimeException($txt['ERR_EXC_INPUT']);
                    }
                    lg_user($target);
                    LgDb::exec(
                        "UPDATE `{TP}mod_login_guard_users` SET `exc_until` = ?, `exc_reason` = ?, `exc_by` = ? WHERE `user_id` = ?",
                        [$until, $reason, $me, $target]
                    );
                    lg_log('exception_set', $target, sprintf($txt['LOG_EXC'], lg_date($until - 1), $reason, (string) ($_SESSION['USERNAME'] ?? '')));
                    $msgOk = $txt['MSG_EXC_SET'];
                    break;
                case 'exc_del':
                    LgDb::exec("UPDATE `{TP}mod_login_guard_users` SET `exc_until` = 0, `exc_reason` = '', `exc_by` = 0 WHERE `user_id` = ?", [$target]);
                    lg_log('exception_del', $target, (string) ($_SESSION['USERNAME'] ?? ''));
                    $msgOk = $txt['MSG_EXC_DEL'];
                    break;
                case 'next_on':
                case 'next_off':
                    lg_user($target);
                    LgDb::exec("UPDATE `{TP}mod_login_guard_users` SET `setup_next` = ? WHERE `user_id` = ?", [$action === 'next_on' ? 1 : 0, $target]);
                    lg_log('setup_next', $target, ($action === 'next_on' ? $txt['ON'] : $txt['OFF']) . ' · ' . (string) ($_SESSION['USERNAME'] ?? ''));
                    $msgOk = $action === 'next_on' ? $txt['MSG_NEXT_ON'] : $txt['MSG_NEXT_OFF'];
                    break;
                case 'reset':
                    // Device lost: remove all factors, codes and devices; request setup.
                    if ($target === $me) {
                        throw new RuntimeException($txt['ERR_RESET_SELF']);
                    }
                    $who = LgDb::row("SELECT `username` FROM `{TP}users` WHERE `user_id` = ?", [$target]);
                    if (!$who) {
                        throw new RuntimeException($txt['ERR_NO_USER']);
                    }
                    lg_user($target);
                    $n = (int) (LgDb::row("SELECT COUNT(*) AS `n` FROM `{TP}mod_login_guard_factors` WHERE `user_id` = ?", [$target])['n'] ?? 0);
                    LgDb::exec("DELETE FROM `{TP}mod_login_guard_factors` WHERE `user_id` = ?", [$target]);
                    lg_codes_delete($target);
                    $d = lg_devices_delete($target);
                    LgDb::exec("UPDATE `{TP}mod_login_guard_users` SET `setup_next` = 1, `fails` = 0, `locked_until` = 0, `reset_at` = ? WHERE `user_id` = ?", [time(), $target]);
                    lg_log('reset', $target, sprintf($txt['LOG_RESET'], $n, $d, (string) ($_SESSION['USERNAME'] ?? '')));
                    lg_notify($target, $txt['MAIL_WHAT_RESET']);
                    $msgOk = sprintf($txt['MSG_RESET'], (string) $who['username']);
                    break;
            }
        } catch (Throwable $e) {
            $msgErr = $e->getMessage();
        }
    }
    $_SESSION['lg_tool_flash'] = $msgErr !== '' ? ['e' => true, 't' => $msgErr] : ['e' => false, 't' => $msgOk];
    $back = in_array($action, ['rules', 'log_days'], true) ? 'settings' : 'people';
    $grp  = (int) ($_POST['lg_group'] ?? 0);
    header('Location: ' . $toolUrl . '&tab=' . $back . ($grp > 0 ? '&lg_group=' . $grp : '') . ($back === 'people' ? '#lg-people' : ''));
    exit;
}
$flash = $_SESSION['lg_tool_flash'] ?? null;
unset($_SESSION['lg_tool_flash']);

$err    = '';
$log    = [];
$logAll = (string) ($_GET['lg_all'] ?? '') === '1';
$logN   = 0;
$users = 0;
$keys  = 0;
$apps  = 0;
try {
    lg_log_prune();
    if ($tab === 'log') {
        $csv  = (string) ($_GET['lg_csv'] ?? '') === '1';
        $log  = LgDb::rows(
            "SELECT l.*, u.`username` FROM `{TP}mod_login_guard_log` l
               LEFT JOIN `{TP}users` u ON u.`user_id` = l.`user_id`
              ORDER BY l.`time` DESC, l.`id` DESC" . ($logAll || $csv ? '' : ' LIMIT 50')
        );
        $logN = (int) (LgDb::row("SELECT COUNT(*) AS `n` FROM `{TP}mod_login_guard_log`")['n'] ?? 0);
    }
    $row   = LgDb::row("SELECT COUNT(DISTINCT `user_id`) AS `u`, SUM(`type` = 'passkey') AS `k`, SUM(`type` = 'totp') AS `a` FROM `{TP}mod_login_guard_factors`");
    $users = (int) ($row['u'] ?? 0);
    $keys  = (int) ($row['k'] ?? 0);
    $apps  = (int) ($row['a'] ?? 0);
} catch (Throwable $e) {
    $err = $e->getMessage();
}

$groups = [];
$rules  = [];
$people = [];
$dlTs   = 0;
try {
    lg_remind_all();
    foreach (LgDb::rows("SELECT `group_id`, `name` FROM `{TP}groups` ORDER BY `group_id`") as $g) {
        $groups[(int) $g['group_id']] = (string) $g['name'];
    }
    $rules = lg_group_rules();
    $dlTs  = lg_deadline();
    lg_devices_prune();
    $ways  = [];
    $kinds = [];
    $last  = [];
    foreach (LgDb::rows("SELECT `user_id`, `type`, COUNT(*) AS `n`, MAX(`last_used`) AS `lu` FROM `{TP}mod_login_guard_factors` GROUP BY `user_id`, `type`") as $r) {
        $i = (int) $r['user_id'];
        $ways[$i]  = ($ways[$i] ?? 0) + (int) $r['n'];
        $kinds[$i][(string) $r['type']] = (int) $r['n'];
        $last[$i]  = max($last[$i] ?? 0, (int) $r['lu']);
    }
    $codesLeft = [];
    foreach (LgDb::rows("SELECT `user_id`, SUM(`used` = 0) AS `n` FROM `{TP}mod_login_guard_codes` GROUP BY `user_id`") as $r) {
        $codesLeft[(int) $r['user_id']] = (int) $r['n'];
    }
    $devs = [];
    foreach (LgDb::rows("SELECT `user_id`, COUNT(*) AS `n` FROM `{TP}mod_login_guard_devices` GROUP BY `user_id`") as $r) {
        $devs[(int) $r['user_id']] = (int) $r['n'];
    }
    $extra = [];
    foreach (LgDb::rows("SELECT * FROM `{TP}mod_login_guard_users`") as $r) {
        $extra[(int) $r['user_id']] = $r;
    }
    foreach (LgDb::rows("SELECT `user_id`, `username`, `display_name`, `group_id`, `groups_id`, `active` FROM `{TP}users` ORDER BY `username` LIMIT 500") as $u) {
        $id  = (int) $u['user_id'];
        $gid = array_unique(array_filter(array_merge(array_map('intval', explode(',', (string) $u['groups_id'])), [(int) $u['group_id']])));
        $people[] = [
            'id'     => $id,
            'name'   => (string) $u['username'],
            'gids'   => array_values($gid),
            'groups' => implode(', ', array_map(static fn ($g) => $groups[$g] ?? ('#' . $g), $gid)),
            'active' => (int) $u['active'] === 1,
            'ways'   => $ways[$id] ?? 0,
            'kinds'  => $kinds[$id] ?? [],
            'last'   => $last[$id] ?? 0,
            'codes'  => $codesLeft[$id] ?? 0,
            'devs'   => $devs[$id] ?? 0,
            'x'      => $extra[$id] ?? [],
            'p'      => ($ways[$id] ?? 0) === 0 ? lg_policy($id) : null,
        ];
    }
} catch (Throwable $e) {
    $err = $err !== '' ? $err : $e->getMessage();
}
$open   = count(array_filter($people, static fn ($u) => $u['p'] !== null && $u['p']['level'] >= LG_LEVEL_REQUIRED && $u['active']));
if ($filter > 0) {
    $people = array_values(array_filter($people, static fn ($u) => in_array($filter, $u['gids'], true)));
}
$ftan   = $isAdmin ? $admin->getFTAN() : '';
$levels = [LG_LEVEL_OFF => $txt['LEVEL_0'], LG_LEVEL_RECOMMEND => $txt['LEVEL_1'], LG_LEVEL_GRACE => $txt['LEVEL_2'], LG_LEVEL_REQUIRED => $txt['LEVEL_3']];
$modes  = ['days' => $txt['GRACE_DAYS'], 'logins' => $txt['GRACE_LOGINS'], 'date' => $txt['GRACE_DATE']];
$dis    = $isAdmin ? '' : ' disabled';

$https  = lg_https();
$off    = lg_switch_off();
$sodium = lg_sodium();
$keyOk  = lg_key_ok();
$ver    = '';
if (is_file(__DIR__ . '/info.php')) {
    $module_version = '';
    include __DIR__ . '/info.php';
    $ver = (string) $module_version;
}
$events = [
    'verify_ok'     => $txt['EV_VERIFY_OK'],
    'verify_fail'   => $txt['EV_VERIFY_FAIL'],
    'locked'        => $txt['EV_LOCKED'],
    'locked_try'    => $txt['EV_LOCKED_TRY'],
    'factor_add'    => $txt['EV_FACTOR_ADD'],
    'factor_del'    => $txt['EV_FACTOR_DEL'],
    'factor_rename' => $txt['EV_FACTOR_RENAME'],
    'check_ok'      => $txt['EV_CHECK_OK'],
    'switch_on'     => $txt['EV_SWITCH_ON'],
    'client_error'  => $txt['EV_CLIENT_ERROR'],
    'recovery_used' => $txt['EV_RECOVERY_USED'],
    'codes_new'     => $txt['EV_CODES_NEW'],
    'codes_ack'     => $txt['EV_CODES_ACK'],
    'codes_del'     => $txt['EV_CODES_DEL'],
    'codes_fail'    => $txt['EV_CODES_FAIL'],
    'mail_sent'     => $txt['EV_MAIL_SENT'],
    'mail_fail'     => $txt['EV_MAIL_FAIL'],
    'mail_skip'     => $txt['EV_MAIL_SKIP'],
    'rules_saved'   => $txt['EV_RULES_SAVED'],
    'exception_set' => $txt['EV_EXCEPTION_SET'],
    'exception_del' => $txt['EV_EXCEPTION_DEL'],
    'setup_next'    => $txt['EV_SETUP_NEXT'],
    'setup_later'   => $txt['EV_SETUP_LATER'],
    'reset'         => $txt['EV_RESET'],
    'device_add'    => $txt['EV_DEVICE_ADD'],
    'device_ok'     => $txt['EV_DEVICE_OK'],
    'device_del'    => $txt['EV_DEVICE_DEL'],
    'log_days'      => $txt['EV_LOG_DAYS'],
    'app_setup_fail'=> $txt['EV_APP_SETUP_FAIL'],
];

// CSV download (semicolons, BOM for UTF-8 in spreadsheets).
if ($tab === 'log' && (string) ($_GET['lg_csv'] ?? '') === '1' && $err === '') {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    $cell = static function ($v): string {
        $v = (string) $v;
        if ($v !== '' && strpbrk($v[0], "=+-@\t\r") !== false) {
            $v = "'" . $v;   // no formula injection
        }
        return '"' . str_replace('"', '""', $v) . '"';
    };
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="login_guard-' . lg_rp_id() . '-' . gmdate('Y-m-d') . '.csv"');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    echo "\u{FEFF}" . implode(';', array_map($cell, [$txt['LOG_TIME'], $txt['LOG_USER'], $txt['LOG_EVENT'], $txt['LOG_DETAIL'], $txt['LOG_IP'], 'event'])) . "\r\n";
    foreach ($log as $l) {
        $who = (int) $l['user_id'] > 0 ? (string) ($l['username'] ?? ('#' . (int) $l['user_id'])) : '';
        echo implode(';', array_map($cell, [lg_datetime((int) $l['time']), $who, $events[$l['event']] ?? $l['event'], $l['detail'], $l['ip'], $l['event']])) . "\r\n";
    }
    exit;
}
?>
<section class="cp-main login_guard-tool">
<nav class="cp-tabs tabs-right" aria-label="<?php echo lg_h($txt['TAB_NAV']); ?>">
    <ul>
        <li class="area-title"><span><i class="fa fa-shield" aria-hidden="true"></i> Login Guard</span></li>
        <?php foreach ($tabs as $key => [$icon, $label]) {
            $sel = $key === $tab; ?>
        <li<?php echo $sel ? ' class="actionSel"' : ''; ?>><a class="tab<?php echo $sel ? ' sel' : ''; ?>" href="<?php echo lg_h($toolUrl . '&tab=' . $key); ?>"<?php echo $sel ? ' aria-current="page"' : ''; ?>>
            <i class="fa <?php echo $icon; ?>" aria-hidden="true"></i> <?php echo lg_h($label); ?>
            <?php if ($key === 'people' && $open > 0) { ?><span class="cp-badge cp-badge--stop"><?php echo $open; ?><span class="lg-sr"> <?php echo lg_h($txt['TAB_OPEN']); ?></span></span><?php } ?>
        </a></li>
        <?php } ?>
    </ul>
</nav>
<div class="cp-pane-inlay">

<?php if ($off) { ?>
<p class="lg-status is-error" role="alert"><i class="fa fa-exclamation-triangle" aria-hidden="true"></i> <?php echo lg_h($txt['SWITCH_NOTICE']); ?></p>
<?php } ?>
<?php if (!$https) { ?>
<p class="lg-status is-error" role="alert"><?php echo lg_h($txt['ERR_HTTPS']); ?></p>
<?php } ?>
<?php if (is_array($flash) && ($flash['t'] ?? '') !== '') { ?>
<p class="lg-status <?php echo $flash['e'] ? 'is-error' : 'is-ok'; ?>" role="<?php echo $flash['e'] ? 'alert' : 'status'; ?>"><?php echo lg_h($flash['t']); ?></p>
<?php } ?>
<?php if ($err !== '') { ?>
<p class="lg-status is-error" role="alert"><?php echo lg_h(sprintf($txt['ERR_DB'], $err)); ?></p>
<?php } ?>
<?php require __DIR__ . '/admin/tab_' . $tab . '.php'; ?>

</div>
</section>
