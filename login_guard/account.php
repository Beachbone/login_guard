<?php
/**
 * Login Guard — "Sign-in security": each signed-in user manages passkeys, apps and
 * recovery codes. JSON calls and forms use the module's session token.
 *
 * @category    module
 * @package     login_guard
 * @author      Jürgen Auerbach
 * @copyright   2026 Jürgen Auerbach
 * @license     GNU GPL2 (or any later version), see LICENSE.txt and NOTICE.txt
 * @link        https://github.com/Beachbone/login_guard
 * @platform    WBCE CMS 1.6.11+ and 1.7
 */
require_once dirname(__DIR__, 2) . '/config.php';
require_once __DIR__ . '/functions.php';

$txt  = lg_lang();
$uid  = (int) ($_SESSION['USER_ID'] ?? 0);
$self = lg_url('account.php');

if ($uid <= 0) {
    header('Location: ' . lg_login_url());
    exit;
}

$action = (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') ? (string) ($_POST['action'] ?? '') : '';

// ── JSON calls from js/login_guard.js ───────────────────────────────────
if ($action === 'client_error') {
    if (lg_token_ok()) {
        lg_client_error($uid);
    }
    lg_json(['ok' => true]);
}
if (in_array($action, ['reg_options', 'reg_verify', 'check_options', 'check_verify'], true)) {
    if (!lg_token_ok()) {
        lg_json(['ok' => false, 'error' => $txt['ERR_TOKEN']], 403);
    }
    try {
        switch ($action) {
            case 'reg_options':
                lg_json(['ok' => true, 'options' => lg_reg_options(
                    $uid,
                    (string) ($_SESSION['USERNAME'] ?? ''),
                    (string) ($_SESSION['DISPLAY_NAME'] ?? '')
                )]);
                // no break: lg_json() exits
            case 'reg_verify':
                $payload = json_decode((string) ($_POST['payload'] ?? ''), true);
                $name    = lg_reg_verify($uid, is_array($payload) ? $payload : [], (string) ($_POST['name'] ?? ''));
                lg_log('factor_add', $uid, 'passkey: ' . $name);
                // Registering a passkey confirms the session.
                $_SESSION['lg_ok'] = $uid;
                $_SESSION['lg_ok_at'] = time();
                unset($_SESSION['lg_none']);
                lg_policy_fulfilled($uid);
                if (!empty($_POST['remember'])) {
                    lg_device_remember($uid);
                }
                lg_notify($uid, sprintf($txt['MAIL_WHAT_ADD_KEY'], $name));
                lg_first_codes($uid);
                lg_json(['ok' => true, 'reload' => true, 'message' => sprintf($txt['MSG_ADDED'], $name)]);
                // no break
            case 'check_options':
                lg_json(['ok' => true, 'options' => lg_auth_options($uid)]);
                // no break
            case 'check_verify':
                $payload = json_decode((string) ($_POST['payload'] ?? ''), true);
                $factor  = lg_auth_verify($uid, is_array($payload) ? $payload : []);
                lg_log('check_ok', $uid, (string) $factor['name']);
                lg_json(['ok' => true, 'reload' => true, 'message' => sprintf($txt['MSG_CHECK_OK'], $factor['name'])]);
        }
    } catch (Throwable $e) {
        lg_json(['ok' => false, 'error' => sprintf($txt['ERR_FAILED'], $e->getMessage())], 400);
    }
}

// ── form actions (post, redirect, get) ──────────────────────────────────
$formActions = ['delete', 'rename', 'totp_start', 'totp_cancel', 'totp_finish', 'codes_new', 'codes_ack', 'later', 'device_del', 'device_del_all', 'device_add'];
if (in_array($action, $formActions, true)) {
    $anchor = '';
    if (!lg_token_ok()) {
        lg_flash($txt['ERR_TOKEN'], true);
    } elseif ($action === 'later') {
        $_SESSION['lg_later'] = $uid;
        unset($_SESSION['lg_none']);
        lg_log('setup_later', $uid);
        header('Location: ' . lg_return_url());
        exit;
    } elseif ($action === 'delete') {
        $id   = (int) ($_POST['id'] ?? 0);
        $type = '';
        foreach (lg_factors($uid) as $f) {
            if ((int) $f['id'] === $id) {
                $type = (string) $f['type'];
            }
        }
        $name = lg_delete_factor($uid, $id);
        if ($name !== null) {
            $label = lg_type_label($type);
            lg_log('factor_del', $uid, $type . ': ' . $name);
            if (lg_factor_count($uid) === 0) {
                // No way left: drop the recovery codes.
                lg_codes_delete($uid);
                unset($_SESSION['lg_codes_show']);
                lg_log('codes_del', $uid);
                if (lg_devices_delete($uid) > 0) {
                    lg_log('device_del', $uid, $txt['LOG_DEVICES_ALL']);
                }
            }
            lg_notify($uid, sprintf($txt['MAIL_WHAT_DEL'], $label, $name));
            lg_flash(sprintf($txt['MSG_DELETED_ANY'], $label, $name));
        }
    } elseif ($action === 'device_add') {
        // Only a confirmed session may remember its device.
        $anchor = '#lg-devices';
        if ((int) ($_SESSION['lg_ok'] ?? 0) === $uid && lg_factor_count($uid) > 0 && lg_device_current($uid) === 0 && lg_device_remember($uid)) {
            lg_flash($txt['MSG_DEVICE_ADD']);
        }
    } elseif ($action === 'device_del' || $action === 'device_del_all') {
        $anchor = '#lg-devices';
        $n = lg_devices_delete($uid, $action === 'device_del' ? (int) ($_POST['id'] ?? 0) : 0);
        if ($n > 0) {
            lg_log('device_del', $uid, $action === 'device_del' ? '' : $txt['LOG_DEVICES_ALL']);
            lg_flash($n === 1 ? $txt['MSG_DEVICE_DEL'] : sprintf($txt['MSG_DEVICES_DEL'], $n));
        }
    } elseif ($action === 'rename') {
        $id    = (int) ($_POST['id'] ?? 0);
        $names = (array) ($_POST['name'] ?? []);
        $new   = (string) ($names[$id] ?? '');
        $old   = lg_rename_factor($uid, $id, $new);
        if ($old !== null) {
            lg_log('factor_rename', $uid, $old . ' → ' . trim($new));
            lg_flash($txt['MSG_RENAMED']);
        } else {
            lg_flash($txt['ERR_RENAME'], true);
        }
    } elseif ($action === 'totp_start') {
        if (lg_totp_available()) {
            lg_totp_begin($uid);
        } else {
            lg_flash($txt['APP_UNAVAILABLE'], true);
        }
        $anchor = '#lg-app';
    } elseif ($action === 'totp_cancel') {
        lg_totp_cancel();
        $anchor = '#lg-app';
    } elseif ($action === 'totp_finish') {
        $anchor = '#lg-app';
        try {
            $name = lg_totp_finish($uid, (string) ($_POST['code'] ?? ''), (string) ($_POST['app_name'] ?? ''));
            if ($name === null) {
                // For diagnosis (clock skew, QR not scanned).
                lg_log('app_setup_fail', $uid, lg_device_label((string) ($_SERVER['HTTP_USER_AGENT'] ?? '')));
                lg_flash($txt['APP_ERR_CODE'], true);
            } else {
                lg_log('factor_add', $uid, 'totp: ' . $name);
                $_SESSION['lg_ok'] = $uid;
                $_SESSION['lg_ok_at'] = time();
                unset($_SESSION['lg_none']);
                lg_policy_fulfilled($uid);
                if (!empty($_POST['remember'])) {
                    lg_device_remember($uid);
                }
                lg_notify($uid, sprintf($txt['MAIL_WHAT_ADD_APP'], $name));
                lg_flash(sprintf($txt['MSG_APP_ADDED'], $name));
                lg_first_codes($uid);
                $anchor = '';
            }
        } catch (Throwable $e) {
            lg_log('app_setup_fail', $uid, 'expired · ' . lg_device_label((string) ($_SERVER['HTTP_USER_AGENT'] ?? '')));
            lg_flash($txt['APP_ERR_EXPIRED'], true);
        }
    } elseif ($action === 'codes_new') {
        if (lg_factor_count($uid) > 0) {
            $_SESSION['lg_codes_show'] = ['u' => $uid, 'c' => lg_codes_generate($uid)];
            lg_log('codes_new', $uid, (string) LG_CODES_COUNT);
            lg_notify($uid, $txt['MAIL_WHAT_CODES']);
        }
    } else {
        unset($_SESSION['lg_codes_show']);
        lg_codes_ack($uid);
        lg_log('codes_ack', $uid);
        lg_flash($txt['MSG_CODES_SAVED']);
        if (isset($_SESSION['lg_return'])) {
            header('Location: ' . lg_return_url());
            exit;
        }
    }
    header('Location: ' . $self . $anchor);
    exit;
}

// ── page ────────────────────────────────────────────────────────────────
$factors  = lg_factors($uid);
$hasKey   = lg_has_type($uid, 'passkey');
$flash    = lg_flash_take();
$token    = lg_token();
$fmt      = static fn (int $ts) => $ts > 0 ? lg_datetime($ts) : $txt['NEVER'];
$jsData   = lg_js_data($self);
$appOk    = lg_totp_available();
$pending  = $appOk ? lg_totp_pending($uid) : null;
$codes    = lg_codes_state($uid);
$acked    = $codes['total'] > 0 && lg_codes_acked($uid, $codes['created']);
$show     = $_SESSION['lg_codes_show'] ?? null;
$show     = (is_array($show) && (int) ($show['u'] ?? 0) === $uid) ? (array) $show['c'] : [];
$account  = (string) ($_SESSION['USERNAME'] ?? '');
$hidden   = '<input type="hidden" name="lg_token" value="' . lg_h($token) . '">';
try {
    $policy = $factors ? null : lg_policy($uid);
} catch (Throwable $e) {
    $policy = null;
}
$must     = $policy !== null && $policy['level'] >= LG_LEVEL_REQUIRED;
$remDays  = lg_remember_days($uid);
$devices  = $factors ? lg_devices($uid) : [];
$devCur   = $factors ? lg_device_current($uid) : 0;
$sessOk   = (int) ($_SESSION['lg_ok'] ?? 0) === $uid;
$canLater = $policy !== null && !$must && ($policy['level'] === LG_LEVEL_GRACE || $policy['remind'] > 0);

lg_page_head($txt['A_TITLE'], 'lg-wide');
?>
    <header class="lg-pagehead">
        <h1 class="lg-h1"><?php echo lg_h($txt['A_TITLE']); ?></h1>
        <nav class="lg-nav" aria-label="<?php echo lg_h($txt['A_NAV']); ?>">
            <?php if (!$must && !$show) { ?>
            <a class="lg-link" href="<?php echo lg_h(WB_URL . '/'); ?>"><?php echo lg_h($txt['LINK_WEBSITE']); ?></a>
            <?php } ?>
            <?php if (!$must && !$show && defined('FRONTEND_LOGIN') && FRONTEND_LOGIN) { ?>
            <a class="lg-link" href="<?php echo lg_h(WB_URL . '/account/preferences.php'); ?>"><?php echo lg_h($txt['LINK_PREFS']); ?></a>
            <?php } ?>
            <?php if (!$must && !$show && lg_has_backend()) { ?>
            <a class="lg-link" href="<?php echo lg_h(lg_admin_url() . '/start/index.php'); ?>"><?php echo lg_h($txt['LINK_ADMIN']); ?></a>
            <?php } ?>
            <a class="lg-link" href="<?php echo lg_h(lg_url('help.php')); ?>"><?php echo lg_h($txt['LINK_HELP']); ?></a>
            <a class="lg-link" href="<?php echo lg_h(lg_logout_url()); ?>"><?php echo lg_h($txt['V_LOGOUT']); ?></a>
        </nav>
    </header>

    <p class="lg-intro"><?php echo lg_h(sprintf($txt['A_INTRO'], (string) ($_SESSION['DISPLAY_NAME'] ?? $_SESSION['USERNAME'] ?? ''))); ?></p>
    <?php if (!lg_https()) { ?>
    <p class="lg-status is-error" role="alert"><?php echo lg_h($txt['ERR_HTTPS']); ?></p>
    <?php } ?>
    <?php if ($flash) { ?>
    <p class="lg-status <?php echo $flash['e'] ? 'is-error' : 'is-ok'; ?>" role="<?php echo $flash['e'] ? 'alert' : 'status'; ?>"><?php echo lg_h($flash['t']); ?></p>
    <?php } ?>
    <?php if ($must) { ?>
    <div class="lg-policy is-must" id="lg-policy" role="alert">
        <h2><?php echo lg_h($policy['next'] ? $txt['P_NEXT_TITLE'] : $txt['P_MUST_TITLE']); ?></h2>
        <p><?php echo lg_h($policy['next'] ? $txt['P_NEXT_TEXT'] : $txt['P_MUST_TEXT']); ?></p>
    </div>
    <?php } elseif ($canLater) { ?>
    <div class="lg-policy" id="lg-policy" role="status">
        <h2><?php echo lg_h($txt['P_SOON_TITLE']); ?></h2>
        <p><?php echo lg_h(lg_grace_text($policy)); ?></p>
        <form method="post" action="<?php echo lg_h($self); ?>">
            <input type="hidden" name="action" value="later"><?php echo $hidden; ?>
            <button type="submit" class="button" formnovalidate><?php echo lg_h($txt['P_LATER']); ?></button>
        </form>
    </div>
    <?php } elseif ($policy !== null && $policy['level'] === LG_LEVEL_RECOMMEND && !$policy['cannot']) { ?>
    <div class="lg-policy" id="lg-policy" role="status">
        <p><?php echo lg_h($policy['exception'] > 0 ? sprintf($txt['P_EXCEPTION'], lg_date($policy['exception'] - 1)) : $txt['P_RECOMMEND']); ?></p>
    </div>
    <?php } ?>
    <div class="lg-status" data-lg-status aria-live="polite"></div>

    <?php if ($show) { ?>
    <div class="cp-card lg-codes-card" id="lg-codes">
        <div class="cp-card-head"><h2><?php echo lg_h($txt['CODES_SHOW_TITLE']); ?></h2></div>
        <div class="cp-card-body">
            <p class="lg-pad"><?php echo lg_h(sprintf($txt['CODES_SHOW_TEXT'], count($show))); ?></p>
            <ol class="lg-codes" id="lg-codes-list" data-lg-codes-file="<?php echo lg_h(sprintf($txt['CODES_FILE'], lg_rp_id())); ?>"
                data-lg-codes-head="<?php echo lg_h(sprintf($txt['CODES_FILE_HEAD'], lg_rp_id(), $account, lg_datetime(time()))); ?>">
                <?php foreach ($show as $c) { ?><li><code><?php echo lg_h($c); ?></code></li><?php } ?>
            </ol>
            <div class="lg-pad lg-btnrow lg-noprint">
                <button type="button" class="button" data-lg-copy="lg-codes-list" data-lg-copied="<?php echo lg_h($txt['CODES_COPIED']); ?>">
                    <i class="fa fa-clipboard" aria-hidden="true"></i> <?php echo lg_h($txt['CODES_COPY']); ?></button>
                <button type="button" class="button" data-lg-download="lg-codes-list">
                    <i class="fa fa-download" aria-hidden="true"></i> <?php echo lg_h($txt['CODES_DOWNLOAD']); ?></button>
                <button type="button" class="button" data-lg-print>
                    <i class="fa fa-print" aria-hidden="true"></i> <?php echo lg_h($txt['CODES_PRINT']); ?></button>
            </div>
        </div>
        <form class="cp-card-foot lg-foot lg-noprint" method="post" action="<?php echo lg_h($self); ?>">
            <input type="hidden" name="action" value="codes_ack"><?php echo $hidden; ?>
            <label class="lg-check"><input type="checkbox" name="saved" value="1" required> <?php echo lg_h($txt['CODES_ACK']); ?></label>
            <button type="submit" class="button ico-save"><?php echo lg_h($txt['CODES_DONE']); ?></button>
        </form>
    </div>
    <?php } ?>

    <div class="cp-card">
        <div class="cp-card-head"><h2><?php echo lg_h($txt['CARD_WAYS']); ?></h2></div>
        <div class="cp-card-body">
            <?php if (!$factors) { ?>
                <p class="lg-pad"><?php echo lg_h($txt['NO_WAYS']); ?></p>
            <?php } else { ?>
            <div class="lg-table-wrap">
                <table class="cp-table">
                    <caption class="lg-sr"><?php echo lg_h($txt['CAPTION_WAYS']); ?></caption>
                    <thead><tr>
                        <th scope="col"><?php echo lg_h($txt['COL_NAME']); ?></th>
                        <th scope="col"><?php echo lg_h($txt['COL_TYPE']); ?></th>
                        <th scope="col" class="sm-hide"><?php echo lg_h($txt['COL_CREATED']); ?></th>
                        <th scope="col"><?php echo lg_h($txt['COL_USED']); ?></th>
                        <th scope="col"><span class="lg-sr"><?php echo lg_h($txt['COL_ACTIONS']); ?></span></th>
                    </tr></thead>
                    <tbody>
                    <?php foreach ($factors as $f) {
                        $fid = (int) $f['id']; ?>
                        <tr>
                            <th scope="row" class="lg-namecell">
                                <span class="lg-name" id="lg-name-<?php echo $fid; ?>"><?php echo lg_h($f['name']); ?></span>
                                <div class="lg-rename" id="lg-ren-<?php echo $fid; ?>" hidden>
                                    <label class="lg-sr" for="lg-ren-in-<?php echo $fid; ?>"><?php echo lg_h(sprintf($txt['LBL_RENAME'], $f['name'])); ?></label>
                                    <input type="text" form="lg-ren" id="lg-ren-in-<?php echo $fid; ?>" name="name[<?php echo $fid; ?>]"
                                           value="<?php echo lg_h($f['name']); ?>" maxlength="100" required disabled>
                                    <button type="submit" form="lg-ren" name="id" value="<?php echo $fid; ?>" class="button ico-save"><?php echo lg_h($txt['BTN_RENAME_SAVE']); ?></button>
                                    <button type="button" class="button ico-cancel" data-lg-rename-cancel="<?php echo $fid; ?>"><?php echo lg_h($txt['BTN_RENAME_CANCEL']); ?></button>
                                </div>
                            </th>
                            <td class="lg-nowrap lg-type"><?php echo lg_h(lg_type_label((string) $f['type'])); ?></td>
                            <td class="lg-nowrap sm-hide"><?php echo lg_h($fmt((int) $f['created'])); ?></td>
                            <td class="lg-nowrap"><?php echo lg_h($fmt((int) $f['last_used'])); ?></td>
                            <td class="lg-actions">
                                <button type="button" class="btn-inline orange" data-lg-rename="<?php echo $fid; ?>"
                                        aria-expanded="false" aria-controls="lg-ren-<?php echo $fid; ?>"
                                        aria-label="<?php echo lg_h($txt['BTN_RENAME'] . ': ' . $f['name']); ?>">
                                    <i class="fa fa-pencil" aria-hidden="true"></i>
                                </button>
                                <button type="submit" form="lg-del" name="id" value="<?php echo $fid; ?>"
                                        class="btn-inline red" aria-label="<?php echo lg_h($txt['BTN_DELETE'] . ': ' . $f['name']); ?>"
                                        data-lg-confirm="<?php echo lg_h(count($factors) === 1 ? $txt['CONFIRM_DELETE_LAST'] : $txt['CONFIRM_DELETE']); ?>">
                                    <i class="fa fa-trash" aria-hidden="true"></i>
                                </button>
                            </td>
                        </tr>
                    <?php } ?>
                    </tbody>
                </table>
            </div>
            <?php } ?>
        </div>
    </div>
    <p class="lg-hint"><?php echo lg_h($factors ? $txt['A_HINT_TWO'] : $txt['A_HINT_FIRST']); ?></p>

    <div class="cp-card" id="lg-passkey">
        <div class="cp-card-head"><h2><?php echo lg_h($txt['CARD_ADD_KEY']); ?></h2></div>
        <div class="cp-card-body">
            <p class="lg-pad"><?php echo lg_h($txt['ADD_KEY_TEXT']); ?></p>
            <div class="cp-setting-row">
                <div class="cp-setting-name"><label for="lg-name"><?php echo lg_h($txt['LBL_NAME']); ?></label></div>
                <div class="cp-setting-value">
                    <input type="text" id="lg-name" maxlength="100" aria-describedby="lg-name-hint">
                    <div class="cp-setting-hint" id="lg-name-hint"><?php echo lg_h($txt['HINT_NAME']); ?></div>
                </div>
            </div>
            <?php if ($remDays > 0 && $devCur === 0) { ?>
            <div class="lg-pad">
                <label class="lg-check"><input type="checkbox" id="lg-key-remember" value="1">
                    <?php echo lg_h(sprintf($remDays === 1 ? $txt['V_REMEMBER_1'] : $txt['V_REMEMBER'], $remDays)); ?></label>
                <div class="lg-hint"><?php echo lg_h($txt['V_REMEMBER_HINT']); ?></div>
            </div>
            <?php } ?>
        </div>
        <div class="cp-card-foot">
            <?php if ($hasKey) { ?>
            <button type="button" class="button" data-lg-action="check" <?php echo $jsData; ?>>
                <i class="fa fa-search" aria-hidden="true"></i> <?php echo lg_h($txt['BTN_CHECK']); ?>
            </button>
            <?php } ?>
            <button type="button" class="button ico-add pos-right" data-lg-action="register" <?php echo $jsData; ?>>
                <i class="fa fa-plus" aria-hidden="true"></i> <?php echo lg_h($txt['BTN_ADD']); ?>
            </button>
        </div>
    </div>

    <div class="cp-card" id="lg-app">
        <div class="cp-card-head"><h2><?php echo lg_h($txt['CARD_APP']); ?></h2></div>
        <?php if (!$appOk) { ?>
        <div class="cp-card-body"><p class="lg-status is-error"><?php echo lg_h($txt['APP_UNAVAILABLE']); ?></p></div>
        <?php } elseif ($pending === null) { ?>
        <div class="cp-card-body"><p class="lg-pad"><?php echo lg_h($txt['APP_TEXT']); ?></p></div>
        <form class="cp-card-foot" method="post" action="<?php echo lg_h($self); ?>">
            <input type="hidden" name="action" value="totp_start"><?php echo $hidden; ?>
            <button type="submit" class="button ico-add pos-right"><i class="fa fa-mobile" aria-hidden="true"></i> <?php echo lg_h($txt['APP_START']); ?></button>
        </form>
        <?php } else { ?>
        <form method="post" action="<?php echo lg_h($self); ?>" class="lg-appsetup">
            <input type="hidden" name="action" value="totp_finish"><?php echo $hidden; ?>
            <div class="cp-card-body">
                <ol class="lg-steps">
                    <li><?php echo lg_h($txt['APP_STEP1']); ?></li>
                    <li><?php echo lg_h($txt['APP_STEP2']); ?>
                        <div class="lg-qrwrap">
                            <div class="lg-qr" data-lg-qr="<?php echo lg_h(lg_totp_uri($pending['b32'], $account !== '' ? $account : 'user' . $uid)); ?>"
                                 role="img" aria-label="<?php echo lg_h($txt['APP_QR_ALT']); ?>"></div>
                            <div class="lg-secret">
                                <span><?php echo lg_h($txt['APP_MANUAL']); ?></span>
                                <code id="lg-secret"><?php echo lg_h(trim(chunk_split($pending['b32'], 4, ' '))); ?></code>
                                <button type="button" class="button" data-lg-copy="lg-secret" data-lg-copied="<?php echo lg_h($txt['CODES_COPIED']); ?>">
                                    <i class="fa fa-clipboard" aria-hidden="true"></i> <?php echo lg_h($txt['APP_COPY']); ?></button>
                            </div>
                        </div>
                    </li>
                    <li><label for="lg-app-first"><?php echo lg_h($txt['APP_STEP3']); ?></label>
                        <input type="text" id="lg-app-first" name="code" inputmode="numeric" autocomplete="one-time-code"
                               pattern="[0-9 ]{6,7}" maxlength="7" required></li>
                </ol>
                <div class="cp-setting-row">
                    <div class="cp-setting-name"><label for="lg-app-name"><?php echo lg_h($txt['APP_NAME']); ?></label></div>
                    <div class="cp-setting-value">
                        <input type="text" id="lg-app-name" name="app_name" maxlength="100" placeholder="<?php echo lg_h($txt['TOTP_DEFAULT_NAME']); ?>">
                    </div>
                </div>
                <?php if ($remDays > 0 && $devCur === 0) { ?>
                <div class="lg-pad">
                    <label class="lg-check"><input type="checkbox" name="remember" value="1">
                        <?php echo lg_h(sprintf($remDays === 1 ? $txt['V_REMEMBER_1'] : $txt['V_REMEMBER'], $remDays)); ?></label>
                </div>
                <?php } ?>
            </div>
            <div class="cp-card-foot">
                <button type="submit" form="lg-app-cancel" class="button ico-cancel" formnovalidate><?php echo lg_h($txt['BTN_RENAME_CANCEL']); ?></button>
                <button type="submit" class="button ico-save pos-right"><?php echo lg_h($txt['APP_FINISH']); ?></button>
            </div>
        </form>
        <form id="lg-app-cancel" method="post" action="<?php echo lg_h($self); ?>">
            <input type="hidden" name="action" value="totp_cancel"><?php echo $hidden; ?>
        </form>
        <?php } ?>
    </div>

    <div class="cp-card" id="lg-recovery">
        <div class="cp-card-head"><h2><?php echo lg_h($txt['CARD_CODES']); ?></h2></div>
        <div class="cp-card-body">
            <p class="lg-pad"><?php
                if (!$factors) {
                    echo lg_h($txt['CODES_NEED_WAY']);
                } elseif ($codes['total'] === 0) {
                    echo '<strong class="lg-warn">' . lg_h($txt['CODES_NONE']) . '</strong> ' . lg_h($txt['CODES_WHY']);
                } else {
                    $low = $codes['left'] <= 3;
                    echo '<strong' . ($low ? ' class="lg-warn"' : '') . '>' . lg_h(sprintf($txt['CODES_STATE'], $codes['left'], $codes['total'])) . '</strong> '
                       . lg_h(sprintf($txt['CODES_CREATED'], lg_datetime($codes['created']))) . ' ' . lg_h($txt['CODES_WHY']);
                }
            ?></p>
            <?php if ($factors && $codes['total'] > 0 && !$acked && !$show) { ?>
            <div class="lg-status is-error lg-codes-unacked" role="status">
                <p><?php echo lg_h($txt['CODES_UNACKED']); ?></p>
                <form class="lg-inline" method="post" action="<?php echo lg_h($self); ?>">
                    <input type="hidden" name="action" value="codes_ack"><?php echo $hidden; ?>
                    <label class="lg-check"><input type="checkbox" name="saved" value="1" required> <?php echo lg_h($txt['CODES_ACK']); ?></label>
                    <button type="submit" class="button"><?php echo lg_h($txt['CODES_ACK_LATE']); ?></button>
                </form>
            </div>
            <?php } ?>
        </div>
        <?php if ($factors) { ?>
        <form class="cp-card-foot" method="post" action="<?php echo lg_h($self); ?>">
            <input type="hidden" name="action" value="codes_new"><?php echo $hidden; ?>
            <button type="submit" class="button pos-right<?php echo ($codes['total'] === 0 || !$acked) ? ' ico-save' : ''; ?>"
                    <?php echo $codes['total'] > 0 ? 'data-lg-confirm="' . lg_h($txt['CODES_CONFIRM_NEW']) . '"' : ''; ?>>
                <i class="fa fa-refresh" aria-hidden="true"></i> <?php echo lg_h($codes['total'] > 0 ? $txt['CODES_NEW'] : $txt['CODES_FIRST']); ?>
            </button>
        </form>
        <?php } ?>
    </div>

    <?php if ($factors && ($devices || $remDays > 0)) { ?>
    <div class="cp-card" id="lg-devices">
        <div class="cp-card-head"><h2><?php echo lg_h($txt['CARD_DEVICES']); ?></h2></div>
        <div class="cp-card-body">
            <p class="lg-pad"><?php echo lg_h($remDays > 0 ? sprintf($txt['DEVICES_TEXT'], $remDays) : $txt['DEVICES_OFF']); ?></p>
            <?php if (!$devices) { ?>
            <p class="lg-pad lg-small"><?php echo lg_h($txt['DEVICES_NONE']); ?></p>
            <?php } else { ?>
            <div class="lg-table-wrap">
                <table class="cp-table lg-stack">
                    <caption class="lg-sr"><?php echo lg_h($txt['CARD_DEVICES']); ?></caption>
                    <thead><tr>
                        <th scope="col"><?php echo lg_h($txt['COL_DEVICE']); ?></th>
                        <th scope="col"><?php echo lg_h($txt['COL_USED']); ?></th>
                        <th scope="col"><?php echo lg_h($txt['COL_UNTIL']); ?></th>
                        <th scope="col"><span class="lg-sr"><?php echo lg_h($txt['COL_ACTIONS']); ?></span></th>
                    </tr></thead>
                    <tbody>
                    <?php foreach ($devices as $d) {
                        $did = (int) $d['id']; ?>
                        <tr>
                            <th scope="row" class="lg-namecell"><?php echo lg_h($d['label'] !== '' ? $d['label'] : $txt['DEVICE_UNKNOWN']); ?>
                                <?php if ($did === $devCur) { ?> <span class="lg-small">(<?php echo lg_h($txt['DEVICE_THIS']); ?>)</span><?php } ?></th>
                            <td class="lg-nowrap" data-label="<?php echo lg_h($txt['COL_USED']); ?>"><?php echo lg_h($fmt((int) $d['last_used'])); ?></td>
                            <td class="lg-nowrap" data-label="<?php echo lg_h($txt['COL_UNTIL']); ?>"><?php echo lg_h(lg_date((int) $d['expires'])); ?></td>
                            <td class="lg-actions">
                                <button type="submit" form="lg-dev-del" name="id" value="<?php echo $did; ?>" class="btn-inline red"
                                        aria-label="<?php echo lg_h($txt['BTN_DEVICE_DEL'] . ': ' . $d['label']); ?>">
                                    <i class="fa fa-trash" aria-hidden="true"></i>
                                </button>
                            </td>
                        </tr>
                    <?php } ?>
                    </tbody>
                </table>
            </div>
            <?php } ?>
        </div>
        <?php if (count($devices) > 1 || ($remDays > 0 && $devCur === 0 && $sessOk)) { ?>
        <div class="cp-card-foot">
            <?php if (count($devices) > 1) { ?>
            <button type="submit" form="lg-dev-all" class="button" data-lg-confirm="<?php echo lg_h($txt['CONFIRM_DEVICES_ALL']); ?>">
                <i class="fa fa-trash" aria-hidden="true"></i> <?php echo lg_h($txt['BTN_DEVICES_ALL']); ?></button>
            <?php } ?>
            <?php if ($remDays > 0 && $devCur === 0 && $sessOk) { ?>
            <button type="submit" form="lg-dev-add" class="button ico-add pos-right">
                <i class="fa fa-plus" aria-hidden="true"></i> <?php echo lg_h(sprintf($remDays === 1 ? $txt['BTN_DEVICE_ADD_1'] : $txt['BTN_DEVICE_ADD'], $remDays)); ?></button>
            <?php } ?>
        </div>
        <?php } ?>
    </div>
    <form id="lg-dev-del" method="post" action="<?php echo lg_h($self); ?>">
        <input type="hidden" name="action" value="device_del"><?php echo $hidden; ?>
    </form>
    <form id="lg-dev-all" method="post" action="<?php echo lg_h($self); ?>">
        <input type="hidden" name="action" value="device_del_all"><?php echo $hidden; ?>
    </form>
    <form id="lg-dev-add" method="post" action="<?php echo lg_h($self); ?>">
        <input type="hidden" name="action" value="device_add"><?php echo $hidden; ?>
    </form>
    <?php } ?>

    <form id="lg-del" method="post" action="<?php echo lg_h($self); ?>">
        <input type="hidden" name="action" value="delete"><?php echo $hidden; ?>
    </form>
    <form id="lg-ren" method="post" action="<?php echo lg_h($self); ?>">
        <input type="hidden" name="action" value="rename"><?php echo $hidden; ?>
    </form>
<?php
lg_page_foot($pending !== null ? ['js/vendor/qrcode.js'] : []);
