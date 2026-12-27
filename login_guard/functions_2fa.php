<?php
/**
 * Login Guard — authenticator app (TOTP), recovery codes, key file, mails.
 *
 * TOTP: RFC 6238, SHA-1, 30 s, 6 digits, ±1 step, each step used once.
 * Secrets: libsodium secretbox; recovery codes: HMAC-SHA256. The key lives in
 * var/login_guard/key.php, outside the database, and must be part of every backup.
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

const LG_TOTP_PERIOD = 30;
const LG_TOTP_DIGITS = 6;
const LG_CODES_COUNT = 10;
const LG_CODE_ALPHA  = '23456789abcdefghjkmnpqrstuvwxyz';   // no 0/o, 1/l/i

// ── key file ────────────────────────────────────────────────────────────

function lg_key_path(): string
{
    return WB_PATH . '/var/' . LG_DIR . '/key.php';
}

/** 32-byte module key, created on first use; throws on failure. */
function lg_key(): string
{
    static $key = null;
    if ($key !== null) {
        return $key;
    }
    $file = lg_key_path();
    if (is_file($file)) {
        $hex = include $file;
        if (is_string($hex) && strlen($hex) === 64 && ctype_xdigit($hex)) {
            return $key = lg_unhex($hex);
        }
        throw new RuntimeException('key file unreadable');
    }
    $dir = dirname($file);
    if (!is_dir($dir) && !@mkdir($dir, 0750, true)) {
        throw new RuntimeException('key directory not writable');
    }
    @file_put_contents($dir . '/.htaccess', "Require all denied\nDeny from all\n");
    @file_put_contents($dir . '/index.php', "<?php\nheader('Location: ../../index.php');\n");
    $hex  = bin2hex(random_bytes(32));
    $body = "<?php\n// Login Guard key. Keep it with every backup: without it, app secrets and\n"
          . "// recovery codes cannot be checked any more. Never publish it.\n"
          . "defined('WB_PATH') or die('No direct access');\nreturn '" . $hex . "';\n";
    $tmp = $file . '.' . bin2hex(random_bytes(4));
    if (@file_put_contents($tmp, $body, LOCK_EX) === false || !@rename($tmp, $file)) {
        @unlink($tmp);
        throw new RuntimeException('key file not writable');
    }
    @chmod($file, 0640);
    return $key = lg_unhex($hex);
}

function lg_key_ok(): bool
{
    try {
        lg_key();
        return true;
    } catch (Throwable $e) {
        return false;
    }
}

function lg_sodium(): bool
{
    return function_exists('sodium_crypto_secretbox') && function_exists('sodium_crypto_secretbox_open');
}

function lg_encrypt(string $plain): string
{
    $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
    return bin2hex($nonce . sodium_crypto_secretbox($plain, $nonce, lg_key()));
}

function lg_decrypt(string $hex): ?string
{
    $raw = lg_unhex($hex);
    $n   = SODIUM_CRYPTO_SECRETBOX_NONCEBYTES;
    if (strlen($raw) <= $n) {
        return null;
    }
    $plain = sodium_crypto_secretbox_open(substr($raw, $n), substr($raw, 0, $n), lg_key());
    return $plain === false ? null : $plain;
}

// ── TOTP ────────────────────────────────────────────────────────────────

/** Does the server support authenticator apps (libsodium and key file)? */
function lg_totp_available(): bool
{
    return lg_sodium() && lg_key_ok();
}

function lg_base32(string $bin): string
{
    $alpha = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $bits  = '';
    foreach (str_split($bin) as $c) {
        $bits .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT);
    }
    $out = '';
    foreach (str_split($bits, 5) as $chunk) {
        $out .= $alpha[bindec(str_pad($chunk, 5, '0'))];
    }
    return $out;
}

/** HOTP value for one counter (RFC 4226). */
function lg_hotp(string $secret, int $counter): string
{
    $h   = hash_hmac('sha1', pack('N2', ($counter >> 32) & 0xffffffff, $counter & 0xffffffff), $secret, true);
    $o   = ord($h[19]) & 0x0f;
    $num = ((ord($h[$o]) & 0x7f) << 24) | (ord($h[$o + 1]) << 16) | (ord($h[$o + 2]) << 8) | ord($h[$o + 3]);
    return str_pad((string) ($num % (10 ** LG_TOTP_DIGITS)), LG_TOTP_DIGITS, '0', STR_PAD_LEFT);
}

/** Time step whose code matches (now ±1), or null. */
function lg_totp_match(string $secret, string $code, ?int $now = null): ?int
{
    $code = preg_replace('~\D~', '', $code) ?? '';
    if (strlen($code) !== LG_TOTP_DIGITS) {
        return null;
    }
    $t = intdiv($now ?? time(), LG_TOTP_PERIOD);
    foreach ([$t, $t - 1, $t + 1] as $step) {
        if (hash_equals(lg_hotp($secret, $step), $code)) {
            return $step;
        }
    }
    return null;
}

/** otpauth:// address for the QR code. */
function lg_totp_uri(string $secretB32, string $account): string
{
    $issuer = defined('WEBSITE_TITLE') && trim((string) WEBSITE_TITLE) !== '' ? trim((string) WEBSITE_TITLE) : lg_rp_id();
    $issuer = str_replace(':', ' ', $issuer);
    return 'otpauth://totp/' . rawurlencode($issuer) . ':' . rawurlencode($account)
         . '?secret=' . $secretB32 . '&issuer=' . rawurlencode($issuer)
         . '&algorithm=SHA1&digits=' . LG_TOTP_DIGITS . '&period=' . LG_TOTP_PERIOD;
}

/** Starts the setup: new secret in the session (encrypted), valid for 15 minutes. */
function lg_totp_begin(int $uid): array
{
    $secret = random_bytes(20);
    $_SESSION['lg_totp_new'] = ['u' => $uid, 't' => time(), 's' => lg_encrypt($secret)];
    return lg_totp_pending($uid) ?? [];
}

/** The pending setup of this user: ['secret' => bin, 'b32' => ..] or null. */
function lg_totp_pending(int $uid): ?array
{
    $p = $_SESSION['lg_totp_new'] ?? null;
    if (!is_array($p) || (int) ($p['u'] ?? 0) !== $uid || time() - (int) ($p['t'] ?? 0) > 900) {
        return null;
    }
    $secret = lg_decrypt((string) $p['s']);
    return $secret === null ? null : ['secret' => $secret, 'b32' => lg_base32($secret)];
}

function lg_totp_cancel(): void
{
    unset($_SESSION['lg_totp_new']);
}

/** Finishes the setup with the first code from the app. Returns the stored name or null. */
function lg_totp_finish(int $uid, string $code, string $name): ?string
{
    $p = lg_totp_pending($uid);
    if ($p === null) {
        throw new RuntimeException('setup expired');
    }
    $step = lg_totp_match($p['secret'], $code);
    if ($step === null) {
        return null;
    }
    $name = mb_substr(trim(preg_replace('/\s+/u', ' ', $name) ?? ''), 0, 100);
    if ($name === '') {
        $name = lg_lang()['TOTP_DEFAULT_NAME'];
    }
    $taken = array_map(static fn ($f) => mb_strtolower((string) $f['name']), lg_factors($uid));
    $base  = $name;
    for ($i = 2; in_array(mb_strtolower($name), $taken, true); $i++) {
        $name = $base . ' ' . $i;
    }
    LgDb::exec(
        "INSERT INTO `{TP}mod_login_guard_factors`
            (`user_id`, `type`, `name`, `secret`, `sign_count`, `created`, `last_used`)
         VALUES (?, 'totp', ?, ?, ?, ?, 0)",
        [$uid, $name, lg_encrypt($p['secret']), $step, time()]
    );
    lg_totp_cancel();
    return $name;
}

/** Checks a code against the user's apps; returns the factor or null. */
function lg_totp_verify(int $uid, string $code): ?array
{
    if (!lg_sodium()) {
        return null;
    }
    foreach (lg_factors($uid) as $f) {
        if ($f['type'] !== 'totp') {
            continue;
        }
        $secret = lg_decrypt((string) $f['secret']);
        if ($secret === null) {
            continue;
        }
        $step = lg_totp_match($secret, $code);
        if ($step === null) {
            continue;
        }
        if ($step <= (int) $f['sign_count']) {
            throw new RuntimeException('code already used');
        }
        LgDb::exec(
            "UPDATE `{TP}mod_login_guard_factors` SET `sign_count` = ?, `last_used` = ? WHERE `id` = ? AND `sign_count` < ?",
            [$step, time(), (int) $f['id'], $step]
        );
        return $f;
    }
    return null;
}

function lg_has_type(int $uid, string $type): bool
{
    foreach (lg_factors($uid) as $f) {
        if ($f['type'] === $type) {
            return true;
        }
    }
    return false;
}

// ── recovery codes ──────────────────────────────────────────────────────

function lg_code_norm(string $code): string
{
    return preg_replace('~[^a-z0-9]~', '', strtolower($code)) ?? '';
}

function lg_code_hash(string $code): string
{
    return hash_hmac('sha256', lg_code_norm($code), lg_key());
}

/** Replaces all codes of the user; returns the new codes (shown once). */
function lg_codes_generate(int $uid): array
{
    $codes = [];
    $n     = strlen(LG_CODE_ALPHA);
    for ($i = 0; $i < LG_CODES_COUNT; $i++) {
        $c = '';
        for ($j = 0; $j < 10; $j++) {
            $c .= LG_CODE_ALPHA[random_int(0, $n - 1)];
        }
        $codes[] = substr($c, 0, 5) . '-' . substr($c, 5);
    }
    LgDb::exec("DELETE FROM `{TP}mod_login_guard_codes` WHERE `user_id` = ?", [$uid]);
    $now = time();
    foreach ($codes as $c) {
        LgDb::exec(
            "INSERT INTO `{TP}mod_login_guard_codes` (`user_id`, `hash`, `created`, `used`) VALUES (?, ?, ?, 0)",
            [$uid, lg_code_hash($c), $now]
        );
    }
    return $codes;
}

/** ['left' => int, 'total' => int, 'created' => int] */
function lg_codes_state(int $uid): array
{
    $r = LgDb::row(
        "SELECT COUNT(*) AS `t`, SUM(`used` = 0) AS `l`, MAX(`created`) AS `c` FROM `{TP}mod_login_guard_codes` WHERE `user_id` = ?",
        [$uid]
    );
    return ['left' => (int) ($r['l'] ?? 0), 'total' => (int) ($r['t'] ?? 0), 'created' => (int) ($r['c'] ?? 0)];
}

/** Uses one recovery code; returns the codes left or null if it does not fit. */
function lg_code_use(int $uid, string $code): ?int
{
    if (strlen(lg_code_norm($code)) !== 10) {
        return null;
    }
    $hash = lg_code_hash($code);
    $row  = LgDb::row(
        "SELECT `id` FROM `{TP}mod_login_guard_codes` WHERE `user_id` = ? AND `hash` = ? AND `used` = 0",
        [$uid, $hash]
    );
    if (!$row) {
        return null;
    }
    LgDb::exec("UPDATE `{TP}mod_login_guard_codes` SET `used` = ? WHERE `id` = ? AND `used` = 0", [time(), (int) $row['id']]);
    return lg_codes_state($uid)['left'];
}

function lg_codes_delete(int $uid): void
{
    LgDb::exec("DELETE FROM `{TP}mod_login_guard_codes` WHERE `user_id` = ?", [$uid]);
    LgDb::exec("DELETE FROM `{TP}mod_login_guard_meta` WHERE `name` = ?", ['codes_ack_' . $uid]);
}

/** Stores the "stored safely" confirmation for the current codes. */
function lg_codes_ack(int $uid): void
{
    $created = lg_codes_state($uid)['created'];
    LgDb::exec(
        "REPLACE INTO `{TP}mod_login_guard_meta` (`name`, `value`) VALUES (?, ?)",
        ['codes_ack_' . $uid, (string) $created]
    );
}

function lg_codes_acked(int $uid, int $created): bool
{
    $row = LgDb::row("SELECT `value` FROM `{TP}mod_login_guard_meta` WHERE `name` = ?", ['codes_ack_' . $uid]);
    return $row !== null && (int) $row['value'] === $created && $created > 0;
}

// ── mails to the account holder ─────────────────────────────────────────

/** Mails the account holder about a security change; never throws. */
function lg_notify(int $uid, string $what, string $subjectKey = 'MAIL_SUBJECT', string $introKey = 'MAIL_INTRO'): void
{
    try {
        $u = LgDb::row("SELECT `username`, `display_name`, `email` FROM `{TP}users` WHERE `user_id` = ?", [$uid]);
        $to = trim((string) ($u['email'] ?? ''));
        if (!$u || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
            lg_log('mail_skip', $uid, 'no address');
            return;
        }
        $txt  = lg_lang();
        $site = defined('WEBSITE_TITLE') && trim((string) WEBSITE_TITLE) !== '' ? trim((string) WEBSITE_TITLE) : lg_rp_id();
        $name = trim((string) ($u['display_name'] ?? '')) !== '' ? (string) $u['display_name'] : (string) $u['username'];
        $ip   = lg_ip();
        $body = sprintf($txt['MAIL_HELLO'], $name) . "\n\n"
              . sprintf($txt[$introKey], $site, WB_URL) . "\n\n"
              . '  ' . $what . "\n";
        if ($introKey === 'MAIL_INTRO' || $introKey === 'MAIL_INTRO_LOCK') {
            $body .= '  ' . sprintf($txt['MAIL_WHEN'], lg_datetime(time()) . ($ip !== '' ? ', ' . $ip : '')) . "\n\n"
                   . $txt[$introKey === 'MAIL_INTRO_LOCK' ? 'MAIL_NOT_YOU_LOCK' : 'MAIL_NOT_YOU'] . "\n\n";
        } else {
            $body .= "\n";
        }
        $body .= sprintf($txt['MAIL_MANAGE'], lg_url('account.php')) . "\n";
        $subject = sprintf($txt[$subjectKey], $site);

        $mail = new Mailer();
        $mail->AddAddress($to);
        $mail->Subject = preg_replace('/[\r\n]/', '', $subject);
        $mail->Body    = nl2br(htmlspecialchars($body, ENT_QUOTES, 'UTF-8'));
        $mail->AltBody = $body;
        if (property_exists($mail, 'CharSet')) {
            $mail->CharSet = 'UTF-8';
        }
        $ok = (bool) $mail->Send();
        lg_log($ok ? 'mail_sent' : 'mail_fail', $uid, mb_substr($what, 0, 120));
    } catch (Throwable $e) {
        lg_log('mail_fail', $uid, mb_substr($e->getMessage(), 0, 120));
    }
}
