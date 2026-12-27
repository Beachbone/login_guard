<?php
/**
 * Login Guard — confirmation page after the password.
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
$self = lg_url('verify.php');

if ($uid <= 0) {
    $f = lg_flash_take();
    lg_page_head($txt['V_TITLE'], 'lg-narrow');
    echo '<div class="cp-card"><div class="cp-card-head"><h1 class="lg-h1">' . lg_h($txt['V_TITLE']) . '</h1></div>'
       . '<div class="cp-card-body">';
    if ($f) {
        echo '<p class="lg-status lg-pad ' . ($f['e'] ? 'is-error' : 'is-ok') . '" role="alert">' . lg_h($f['t']) . '</p>';
    }
    echo '<p class="lg-pad">' . lg_h($txt['V_SIGNED_OUT']) . '</p></div>'
       . '<div class="cp-card-foot lg-foot"><a class="button" href="' . lg_h(WB_URL . '/') . '">' . lg_h($txt['LINK_WEBSITE']) . '</a>'
       . '<a class="button ico-save" href="' . lg_h(lg_admin_url() . '/login/index.php') . '">' . lg_h($txt['V_LOGIN_AGAIN']) . '</a></div></div>';
    lg_page_foot();
    exit;
}

try {
    $done = (isset($_SESSION['lg_ok']) && (int) $_SESSION['lg_ok'] === $uid) || lg_factor_count($uid) === 0;
} catch (Throwable $e) {
    $done = false;
}
if ($done) {
    header('Location: ' . lg_return_url());
    exit;
}

/** Signs the user out and leaves a message for the signed-out page. */
$lockOut = static function (string $msg): void {
    lg_force_logout();
    lg_flash($msg, true);
};

$locked = 0;
try {
    $locked = lg_locked_for($uid);
} catch (Throwable $e) {
    $locked = 0;
}
$lockMsg = static fn (int $s) => sprintf($txt['V_LOCKED'], lg_dur($s));
$tooMany = static function () use ($txt, $uid): string {
    try {
        return sprintf($txt['V_TOO_MANY'], lg_dur(lg_locked_for($uid)));
    } catch (Throwable $e) {
        return sprintf($txt['V_TOO_MANY'], lg_dur(LG_LOCK_SECONDS));
    }
};

$action = (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') ? (string) ($_POST['action'] ?? '') : '';
if ($action === 'client_error') {
    if (lg_token_ok()) {
        lg_client_error($uid);
    }
    lg_json(['ok' => true]);
}
if ($action === 'second_options' || $action === 'second_verify') {
    if (!lg_token_ok()) {
        lg_json(['ok' => false, 'error' => $txt['ERR_TOKEN']], 403);
    }
    if ($locked > 0) {
        lg_log('locked_try', $uid);
        $lockOut($lockMsg($locked));
        lg_json(['ok' => false, 'error' => $lockMsg($locked), 'redirect' => $self], 403);
    }
    try {
        if ($action === 'second_options') {
            lg_json(['ok' => true, 'options' => lg_auth_options($uid)]);
        }
        $payload = json_decode((string) ($_POST['payload'] ?? ''), true);
        $factor  = lg_auth_verify($uid, is_array($payload) ? $payload : []);
        lg_success($uid, $factor);
        lg_mark_ok($uid);
        if (!empty($_POST['remember'])) {
            lg_device_remember($uid);
        }
        lg_json(['ok' => true, 'message' => $txt['V_OK'], 'redirect' => lg_return_url()]);
    } catch (Throwable $e) {
        $nowLocked = false;
        try {
            $nowLocked = lg_fail($uid, $e->getMessage());
        } catch (Throwable $e2) {
            $nowLocked = false;
        }
        if ($nowLocked) {
            $msg = $tooMany();
            $lockOut($msg);
            lg_json(['ok' => false, 'error' => $msg, 'redirect' => $self], 403);
        }
        lg_json(['ok' => false, 'error' => sprintf($txt['ERR_FAILED'], $e->getMessage())], 400);
    }
}

// ── code from the app or recovery code (plain form, post/redirect/get) ──
if ($action === 'code') {
    $kind = ((string) ($_POST['kind'] ?? '')) === 'recovery' ? 'recovery' : 'app';
    $_SESSION['lg_v_kind'] = $kind;
    if (!lg_token_ok()) {
        lg_flash($txt['ERR_TOKEN'], true);
        header('Location: ' . $self);
        exit;
    }
    if ($locked > 0) {
        lg_log('locked_try', $uid);
        $lockOut($lockMsg($locked));
        header('Location: ' . $self);
        exit;
    }
    $code = (string) ($_POST['code'] ?? '');
    try {
        if ($kind === 'app') {
            $factor = lg_totp_verify($uid, $code);
            if ($factor === null) {
                throw new RuntimeException($txt['V_ERR_APP']);
            }
            lg_success($uid, $factor);
            lg_mark_ok($uid);
            if (!empty($_POST['remember'])) {
                lg_device_remember($uid);
            }
            unset($_SESSION['lg_v_kind']);
            header('Location: ' . lg_return_url());
            exit;
        }
        $left = lg_code_use($uid, $code);
        if ($left === null) {
            throw new RuntimeException($txt['V_ERR_CODE']);
        }
        lg_success($uid, ['name' => $txt['RECOVERY_NAME']]);
        lg_log('recovery_used', $uid, sprintf($txt['LOG_CODES_LEFT'], $left));
        lg_mark_ok($uid);
        unset($_SESSION['lg_v_kind'], $_SESSION['lg_return']);
        lg_notify($uid, sprintf($txt['MAIL_WHAT_RECOVERY'], $left));
        lg_flash(sprintf($txt['V_RECOVERY_OK'], $left), $left <= 3);
        header('Location: ' . lg_url('account.php'));
        exit;
    } catch (Throwable $e) {
        $nowLocked = false;
        try {
            $nowLocked = lg_fail($uid, $kind . ': ' . $e->getMessage());
        } catch (Throwable $e2) {
            $nowLocked = false;
        }
        if ($nowLocked) {
            $lockOut($tooMany());
        } else {
            lg_flash($e->getMessage() === 'code already used' ? $txt['V_ERR_REPLAY'] : $e->getMessage(), true);
        }
        header('Location: ' . $self);
        exit;
    }
}

if ($locked > 0) {
    lg_log('locked_try', $uid);
    $lockOut($lockMsg($locked));
    header('Location: ' . $self);
    exit;
}

$hasKey  = lg_has_type($uid, 'passkey');
$hasApp  = lg_has_type($uid, 'totp');
$codes   = lg_codes_state($uid);
$flash   = lg_flash_take();
$kind    = (string) ($_SESSION['lg_v_kind'] ?? '');
$token   = lg_token();
$remDays = 0;
try {
    $remDays = lg_remember_days($uid);
} catch (Throwable $e) {
    $remDays = 0;
}
lg_page_head($txt['V_TITLE'], 'lg-narrow');
?>
    <div class="cp-card">
        <div class="cp-card-head"><h1 class="lg-h1"><?php echo lg_h($txt['V_TITLE']); ?></h1></div>
        <div class="cp-card-body">
            <p class="lg-pad"><?php echo lg_h($hasKey ? $txt['V_TEXT'] : $txt['V_TEXT_APP']); ?></p>
            <?php if ($hasKey && !lg_https()) { ?>
            <p class="lg-status is-error" role="alert"><?php echo lg_h($txt['ERR_HTTPS']); ?></p>
            <?php } ?>
            <?php if ($flash) { ?>
            <p class="lg-status <?php echo $flash['e'] ? 'is-error' : 'is-ok'; ?>" role="alert"><?php echo lg_h($flash['t']); ?></p>
            <?php } ?>
            <div class="lg-status" data-lg-status aria-live="polite"></div>

            <?php if ($remDays > 0) { ?>
            <div class="lg-pad lg-remember">
                <label class="lg-check"><input type="checkbox" id="lg-remember" name="remember" value="1"<?php echo $hasApp ? ' form="lg-app-form"' : ''; ?>>
                    <?php echo lg_h(sprintf($remDays === 1 ? $txt['V_REMEMBER_1'] : $txt['V_REMEMBER'], $remDays)); ?></label>
                <div class="lg-hint"><?php echo lg_h($txt['V_REMEMBER_HINT']); ?></div>
            </div>
            <?php } ?>

            <?php if ($hasKey) { ?>
            <div class="lg-pad lg-way">
                <button type="button" class="button ico-save" id="lg-second" data-lg-action="second" <?php echo lg_js_data($self); ?>>
                    <i class="fa fa-key" aria-hidden="true"></i> <?php echo lg_h($txt['V_BTN']); ?>
                </button>
            </div>
            <?php } ?>

            <?php if ($hasApp) { ?>
            <form class="lg-pad lg-way lg-codeform" id="lg-app-form" method="post" action="<?php echo lg_h($self); ?>">
                <input type="hidden" name="action" value="code">
                <input type="hidden" name="kind" value="app">
                <input type="hidden" name="lg_token" value="<?php echo lg_h($token); ?>">
                <label for="lg-app-code"><?php echo lg_h($hasKey ? $txt['V_APP_OR'] : $txt['V_APP']); ?></label>
                <div class="lg-inline">
                    <input type="text" id="lg-app-code" name="code" inputmode="numeric" autocomplete="one-time-code"
                           pattern="[0-9 ]{6,7}" maxlength="7" required aria-describedby="lg-app-hint"
                           <?php echo (!$hasKey && $kind !== 'recovery') || $kind === 'app' ? 'autofocus' : ''; ?>>
                    <button type="submit" class="button<?php echo $hasKey ? '' : ' ico-save'; ?>"><?php echo lg_h($txt['V_CONFIRM']); ?></button>
                </div>
                <div class="lg-hint" id="lg-app-hint"><?php echo lg_h($txt['V_APP_HINT']); ?></div>
            </form>
            <?php } ?>

            <?php if ($codes['left'] > 0) { ?>
            <details class="lg-pad lg-way"<?php echo $kind === 'recovery' ? ' open' : ''; ?>>
                <summary><?php echo lg_h($txt['V_RECOVERY_Q']); ?></summary>
                <form class="lg-codeform" method="post" action="<?php echo lg_h($self); ?>">
                    <input type="hidden" name="action" value="code">
                    <input type="hidden" name="kind" value="recovery">
                    <input type="hidden" name="lg_token" value="<?php echo lg_h($token); ?>">
                    <label for="lg-rec-code"><?php echo lg_h($txt['V_RECOVERY']); ?></label>
                    <div class="lg-inline">
                        <input type="text" id="lg-rec-code" name="code" autocomplete="off" autocapitalize="off" spellcheck="false"
                               maxlength="20" required <?php echo $kind === 'recovery' ? 'autofocus' : ''; ?>>
                        <button type="submit" class="button"><?php echo lg_h($txt['V_CONFIRM']); ?></button>
                    </div>
                    <div class="lg-hint"><?php echo lg_h($txt['V_RECOVERY_HINT']); ?></div>
                </form>
            </details>
            <?php } ?>
        </div>
        <div class="cp-card-foot lg-foot">
            <a class="lg-link" href="<?php echo lg_h(lg_url('help.php')); ?>"><?php echo lg_h($txt['LINK_HELP']); ?></a>
            <a class="lg-link" href="<?php echo lg_h(lg_logout_url()); ?>"><?php echo lg_h($txt['V_LOGOUT']); ?></a>
        </div>
    </div>
<?php
lg_page_foot();
