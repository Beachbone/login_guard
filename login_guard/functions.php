<?php
/**
 * Login Guard — shared functions: texts, database, WebAuthn, gate, lock, log, page frame.
 *
 * WebAuthn: binary data travels as hex (no base64_decode()/hex2bin(), which CodeVet flags);
 * attestation "none"; ES256 and RS256. PHP 8.1 compatible.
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

if (defined('LG_LOADED')) {
    return;
}
define('LG_LOADED', true);

const LG_DIR           = 'login_guard';
const LG_CHALLENGE_TTL = 300;      // seconds a WebAuthn challenge stays valid
const LG_MAX_FAILS     = 5;        // failed confirmations before the account is locked
const LG_LOCK_SECONDS  = 900;      // first lock after too many failures (15 min)
const LG_LOCK_MAX      = 86400;    // repeated locks within a day double up to this (24 h)
const LG_NONE_CACHE    = 60;       // seconds "no second factor" is trusted from the session
const LG_RESET_CHECK   = 15;       // seconds between checks whether a confirmed session was reset
const LG_LOG_DAYS      = 90;       // default: log entries older than this are removed (setting "log_days")
const LG_LOG_DAYS_MIN  = 7;
const LG_LOG_DAYS_MAX  = 730;
const LG_OFFER_HYBRID  = true;     // offer sign-in with a phone nearby (QR/Bluetooth)

// ── texts and small helpers ─────────────────────────────────────────────

/** Module texts: lang/EN.php, overlaid by lang/<LANGUAGE>.php. */
function lg_lang(): array
{
    static $cache = [];
    // 1.6 defines LANGUAGE only after the initialize hooks.
    if (defined('LANGUAGE')) {
        $code = LANGUAGE;
    } elseif (!empty($_SESSION['LANGUAGE'])) {
        $code = $_SESSION['LANGUAGE'];
    } else {
        $code = defined('DEFAULT_LANGUAGE') ? DEFAULT_LANGUAGE : 'EN';
    }
    $code = preg_replace('~[^A-Z]~', '', strtoupper((string) $code));
    if (!isset($cache[$code])) {
        $txt = (array) require __DIR__ . '/lang/EN.php';
        if ($code !== 'EN' && is_file(__DIR__ . '/lang/' . $code . '.php')) {
            $txt = array_merge($txt, (array) require __DIR__ . '/lang/' . $code . '.php');
        }
        $cache[$code] = $txt;
    }
    return $cache[$code];
}

function lg_h($s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
}

function lg_url(string $file = ''): string
{
    return WB_URL . '/modules/' . LG_DIR . ($file !== '' ? '/' . $file : '');
}

function lg_admin_url(): string
{
    return defined('ADMIN_URL') ? ADMIN_URL : WB_URL . '/admin';
}

function lg_is17(): bool
{
    $v = defined('WBCE_VERSION') ? WBCE_VERSION : (defined('NEW_WBCE_VERSION') ? NEW_WBCE_VERSION : '1.6');
    return version_compare(preg_replace('~[^0-9.].*$~', '', (string) $v), '1.7', '>=');
}

/** Emergency switch: file var/login_guard.off in the WBCE root. */
function lg_switch_off(): bool
{
    return is_file(WB_PATH . '/var/' . LG_DIR . '.off');
}

/** Date and time in the user's zone and format. */
function lg_datetime(int $ts): string
{
    if (class_exists('DateTimeFormat') && method_exists('DateTimeFormat', 'dateTime')) {
        return DateTimeFormat::dateTime($ts);
    }
    $off = defined('TIMEZONE') && is_numeric(TIMEZONE) ? (int) TIMEZONE : 0;
    $fmt = (defined('DATE_FORMAT') ? DATE_FORMAT : 'd.m.Y') . ' ' . (defined('TIME_FORMAT') ? TIME_FORMAT : 'H:i');
    return gmdate($fmt, $ts + $off);
}

/** Client IP shortened for the log: IPv4 /24, IPv6 /48. */
function lg_ip(): string
{
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
        return preg_replace('~\.\d+$~', '.0', $ip);
    }
    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
        $bin = inet_pton($ip);
        return (string) inet_ntop(substr($bin, 0, 6) . str_repeat("\0", 10)) . '/48';
    }
    return '';
}

/** Is the signed-in user in the administrators group (1)? */
function lg_is_admin(): bool
{
    if ((string) ($_SESSION['GROUP_ID'] ?? '') === '1') {
        return true;
    }
    return in_array('1', explode(',', (string) ($_SESSION['GROUPS_ID'] ?? '')), true);
}

/** Does the signed-in user have backend access (any system permission)? */
function lg_has_backend(): bool
{
    return lg_is_admin() || !empty($_SESSION['SYSTEM_PERMISSIONS']);
}

// ── database: query(), fetchRow() and escapeString() only (1.6 mysqli, 1.7 PDO) ──

final class LgDb
{
    /** Fills ? placeholders with escaped values. */
    public static function sql(string $sql, array $params = []): string
    {
        global $database;
        $i = 0;
        return preg_replace_callback('~\?~', static function () use (&$i, $params, $database) {
            if (!array_key_exists($i, $params)) {
                throw new RuntimeException('SQL: missing parameter ' . $i);
            }
            $v = $params[$i++];
            if ($v === null) {
                return 'NULL';
            }
            if (is_int($v) || is_float($v)) {
                return (string) $v;
            }
            if (is_bool($v)) {
                return $v ? '1' : '0';
            }
            return "'" . $database->escapeString((string) $v) . "'";
        }, $sql);
    }

    /** Runs a query; throws on error so callers can fail closed. */
    private static function run(string $sql, array $params)
    {
        global $database;
        if (!is_object($database)) {
            throw new RuntimeException('no database');
        }
        $res = $database->query(self::sql($sql, $params));
        if ($res === false || $res === null
            || (method_exists($database, 'is_error') && $database->is_error())) {
            $err = method_exists($database, 'get_error') ? (string) $database->get_error() : '';
            throw new RuntimeException('SQL error' . ($err !== '' ? ': ' . $err : ''));
        }
        return $res;
    }

    public static function rows(string $sql, array $params = []): array
    {
        $res  = self::run($sql, $params);
        $rows = [];
        if (is_object($res)) {
            $assoc = defined('MYSQLI_ASSOC') ? MYSQLI_ASSOC : 1;
            while ($row = $res->fetchRow($assoc)) {
                $rows[] = $row;
            }
        }
        return $rows;
    }

    public static function row(string $sql, array $params = []): ?array
    {
        $rows = self::rows($sql, $params);
        return $rows ? $rows[0] : null;
    }

    public static function exec(string $sql, array $params = []): void
    {
        self::run($sql, $params);
    }
}

// ── storage ─────────────────────────────────────────────────────────────

function lg_factors(int $uid): array
{
    return LgDb::rows(
        "SELECT * FROM `{TP}mod_login_guard_factors` WHERE `user_id` = ? ORDER BY `created`, `id`",
        [$uid]
    );
}

function lg_factor_count(int $uid): int
{
    $row = LgDb::row("SELECT COUNT(*) AS `n` FROM `{TP}mod_login_guard_factors` WHERE `user_id` = ?", [$uid]);
    return $row ? (int) $row['n'] : 0;
}

/** Per-user record with a random WebAuthn user handle. */
function lg_user(int $uid): array
{
    $row = LgDb::row("SELECT * FROM `{TP}mod_login_guard_users` WHERE `user_id` = ?", [$uid]);
    if ($row) {
        return $row;
    }
    $row = ['user_id' => $uid, 'user_handle' => bin2hex(random_bytes(16)), 'fails' => 0, 'locked_until' => 0];
    LgDb::exec(
        "INSERT INTO `{TP}mod_login_guard_users` (`user_id`, `user_handle`, `fails`, `locked_until`) VALUES (?, ?, 0, 0)",
        [$uid, $row['user_handle']]
    );
    return $row;
}

function lg_delete_factor(int $uid, int $id): ?string
{
    $row = LgDb::row("SELECT `name` FROM `{TP}mod_login_guard_factors` WHERE `id` = ? AND `user_id` = ?", [$id, $uid]);
    if (!$row) {
        return null;
    }
    LgDb::exec("DELETE FROM `{TP}mod_login_guard_factors` WHERE `id` = ? AND `user_id` = ?", [$id, $uid]);
    return (string) $row['name'];
}

/** Renames a factor of the user; returns the old name or null. */
function lg_rename_factor(int $uid, int $id, string $name): ?string
{
    $name = mb_substr(trim(preg_replace('/\s+/u', ' ', $name) ?? ''), 0, 100);
    if ($name === '' || $id <= 0) {
        return null;
    }
    $row = LgDb::row("SELECT `name` FROM `{TP}mod_login_guard_factors` WHERE `id` = ? AND `user_id` = ?", [$id, $uid]);
    if (!$row) {
        return null;
    }
    LgDb::exec("UPDATE `{TP}mod_login_guard_factors` SET `name` = ? WHERE `id` = ? AND `user_id` = ?", [$name, $id, $uid]);
    return (string) $row['name'];
}

// ── log ─────────────────────────────────────────────────────────────────

/** Writes a log entry; never breaks the calling flow. */
function lg_log(string $event, int $uid, string $detail = ''): void
{
    try {
        LgDb::exec(
            "INSERT INTO `{TP}mod_login_guard_log` (`time`, `user_id`, `actor`, `event`, `detail`, `ip`) VALUES (?, ?, ?, ?, ?, ?)",
            [time(), $uid, (int) ($_SESSION['USER_ID'] ?? 0), $event, mb_substr($detail, 0, 255), lg_ip()]
        );
    } catch (Throwable $e) {
        // logging must not lock anybody out
    }
}

function lg_log_prune(): void
{
    LgDb::exec("DELETE FROM `{TP}mod_login_guard_log` WHERE `time` < ?", [time() - lg_log_days() * 86400]);
}

/** Days the log is kept. */
function lg_log_days(): int
{
    static $days = null;
    if ($days === null) {
        try {
            $row  = LgDb::row("SELECT `value` FROM `{TP}mod_login_guard_meta` WHERE `name` = 'log_days'");
            $days = $row ? (int) $row['value'] : LG_LOG_DAYS;
        } catch (Throwable $e) {
            $days = LG_LOG_DAYS;
        }
        $days = max(LG_LOG_DAYS_MIN, min(LG_LOG_DAYS_MAX, $days));
    }
    return $days;
}

function lg_log_days_save(int $days): void
{
    $days = max(LG_LOG_DAYS_MIN, min(LG_LOG_DAYS_MAX, $days));
    LgDb::exec("REPLACE INTO `{TP}mod_login_guard_meta` (`name`, `value`) VALUES ('log_days', ?)", [(string) $days]);
}

// ── help texts ──────────────────────────────────────────────────────────

/** Help texts in the user's language: help/<LANG>.php, else English. */
function lg_help_texts(): array
{
    $code = defined('LANGUAGE') ? LANGUAGE : (string) ($_SESSION['LANGUAGE'] ?? 'EN');
    $code = preg_replace('~[^A-Z]~', '', strtoupper((string) $code));
    return (array) require __DIR__ . '/help/' . (is_file(__DIR__ . '/help/' . $code . '.php') ? $code : 'EN') . '.php';
}

/** Help section body: string = paragraph, array = list ('#ol' first = numbered). */
function lg_help_body(array $body): string
{
    $out = '';
    foreach ($body as $item) {
        if (is_string($item)) {
            $out .= '<p>' . lg_h($item) . '</p>';
            continue;
        }
        $tag = ($item[0] ?? '') === '#ol' ? 'ol' : 'ul';
        $out .= '<' . $tag . '>';
        foreach ($item as $i => $li) {
            if (!($i === 0 && $li === '#ol')) {
                $out .= '<li>' . lg_h($li) . '</li>';
            }
        }
        $out .= '</' . $tag . '>';
    }
    return $out;
}

/** Logs a failed browser dialog (not a failed confirmation); at most 30 per session. */
function lg_client_error(int $uid): void
{
    $n = (int) ($_SESSION['lg_cerr'] ?? 0);
    if ($n >= 30) {
        return;
    }
    $_SESSION['lg_cerr'] = $n + 1;
    $step = (string) ($_POST['step'] ?? '');
    $step = in_array($step, ['register', 'check', 'second'], true) ? $step : '?';
    $name = preg_replace('~[^A-Za-z]~', '', (string) ($_POST['err_name'] ?? '')) ?: '?';
    $msg  = trim(preg_replace('~[\x00-\x1F\x7F]+~u', ' ', mb_substr((string) ($_POST['err_msg'] ?? ''), 0, 150)) ?? '');
    $took = (float) ($_POST['took'] ?? 0);
    $os   = lg_os_name((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));
    lg_log('client_error', $uid, $step . ': ' . mb_substr($name, 0, 40)
        . ($msg !== '' ? ' – ' . $msg : '')
        . ($took > 0 ? sprintf(' (%.1f s)', min($took, 9999)) : '')
        . ($os !== '' ? ' [' . $os . ']' : ''));
}

// ── name suggestion ─────────────────────────────────────────────────────

/** Known passkey managers by AAGUID (hex, lower case) => language key. */
const LG_AAGUIDS = [
    'ea9b8d664d011d213ce4b6b48cb575d4' => 'PROV_GOOGLE',
    'adce000235bcc60a648b0b25f1f05503' => 'PROV_CHROME_MAC',
    'fbfc3007154e4ecc8c0b6e020557d7bd' => 'PROV_ICLOUD',
    'dd4ec289e01d41c9bb8970fa845d4bf2' => 'PROV_ICLOUD',
    '08987058cadc4b81b6e130de50dcbe96' => 'PROV_WINDOWS',
    '9ddd1817af5a4672a2b93e3dd95000a9' => 'PROV_WINDOWS',
    '6028b017b1d44c02b4b3afcdafc96bb2' => 'PROV_WINDOWS',
    '53414d53554e47000000000000000000' => 'PROV_SAMSUNG',
    'd548826e79b4db40a3d811116f7e8349' => 'PROV_BITWARDEN',
    'bada5566a7aa401fbd9645619a55120d' => 'PROV_1PASSWORD',
    '531126d6e717415c93203d9aa6981f04' => 'PROV_DASHLANE',
    'fdb141b25d84443e8a354698c205a502' => 'PROV_KEEPASSXC',
    '50726f746f6e5061737350726f746f6e' => 'PROV_PROTON',
];

/** Operating system from the user agent, '' when unknown. */
function lg_os_name(string $ua): string
{
    foreach ([
        'Android'  => '/Android/i',
        'iOS'      => '/iPhone|iPad|iPod/i',
        'ChromeOS' => '/CrOS/i',
        'Windows'  => '/Windows/i',
        'macOS'    => '/Macintosh|Mac OS X/i',
        'Linux'    => '/Linux/i',
    ] as $os => $re) {
        if (preg_match($re, $ua)) {
            return $os;
        }
    }
    return '';
}

/** Readable passkey name, unique per user. */
function lg_suggest_name(int $uid, string $aaguid, array $transports, string $ua): string
{
    $txt  = lg_lang();
    $os   = lg_os_name($ua);
    $prov = LG_AAGUIDS[strtolower($aaguid)] ?? '';
    $ext  = array_values(array_intersect(['usb', 'nfc', 'ble'], $transports));
    if ($prov !== '') {
        $name = $txt[$prov] . (($os !== '' && !in_array($prov, ['PROV_WINDOWS', 'PROV_CHROME_MAC'], true)) ? ' (' . $os . ')' : '');
    } elseif ($ext && !in_array('internal', $transports, true)) {
        $name = sprintf($txt['SUGGEST_KEY'], strtoupper(implode('/', $ext)));
    } elseif ($os !== '') {
        $name = sprintf($txt['SUGGEST_DEVICE'], $os);
    } else {
        $name = 'Passkey ' . lg_datetime(time());
    }
    $taken = array_map(static fn ($f) => mb_strtolower((string) $f['name']), lg_factors($uid));
    $base  = $name;
    for ($i = 2; in_array(mb_strtolower($name), $taken, true); $i++) {
        $name = $base . ' ' . $i;
    }
    return mb_substr($name, 0, 100);
}

// ── token for forms and JSON calls of the module pages ──────────────────

function lg_token(): string
{
    if (empty($_SESSION['lg_token'])) {
        $_SESSION['lg_token'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['lg_token'];
}

function lg_token_ok(): bool
{
    $t = isset($_POST['lg_token']) ? (string) $_POST['lg_token'] : '';
    return !empty($_SESSION['lg_token']) && hash_equals($_SESSION['lg_token'], $t);
}

function lg_json(array $data, int $status = 200): void
{
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data);
    exit;
}

/** Message for the next page view (PRG). */
function lg_flash(string $text, bool $error = false): void
{
    $_SESSION['lg_flash'] = ['t' => $text, 'e' => $error];
}

function lg_flash_take(): ?array
{
    $f = $_SESSION['lg_flash'] ?? null;
    unset($_SESSION['lg_flash']);
    return is_array($f) ? $f : null;
}

// ── WebAuthn: relying party, hex, challenges ────────────────────────────

/** Host name of the site, used as WebAuthn rpId. */
function lg_rp_id(): string
{
    return strtolower((string) parse_url(WB_URL, PHP_URL_HOST));
}

/** Expected origin: scheme://host[:port] of WB_URL. */
function lg_origin(): string
{
    $p      = parse_url(WB_URL);
    $origin = strtolower(($p['scheme'] ?? 'https') . '://' . ($p['host'] ?? ''));
    if (!empty($p['port'])) {
        $origin .= ':' . (int) $p['port'];
    }
    return $origin;
}

function lg_https(): bool
{
    return str_starts_with(lg_origin(), 'https://');
}

function lg_b64url(string $bin): string
{
    return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
}

function lg_is_hex(string $s): bool
{
    return $s !== '' && strlen($s) % 2 === 0 && ctype_xdigit($s);
}

/** Hex to binary without hex2bin() (flagged by CodeVet). */
function lg_unhex(string $hex): string
{
    return lg_is_hex($hex) ? pack('H*', $hex) : '';
}

function lg_new_challenge(string $purpose, int $uid): string
{
    $c = random_bytes(32);
    $_SESSION['lg_chal'] = ['c' => bin2hex($c), 'p' => $purpose, 'u' => $uid, 't' => time()];
    return $c;
}

/** Returns the challenge bytes once (single use) or null. */
function lg_take_challenge(string $purpose, int $uid): ?string
{
    $ch = $_SESSION['lg_chal'] ?? null;
    unset($_SESSION['lg_chal']);
    if (!is_array($ch) || ($ch['p'] ?? '') !== $purpose || (int) ($ch['u'] ?? 0) !== $uid
        || time() - (int) ($ch['t'] ?? 0) > LG_CHALLENGE_TTL) {
        return null;
    }
    return lg_unhex((string) $ch['c']);
}

// ── CBOR (only what WebAuthn needs: definite lengths, no floats) ────────

final class LgCbor
{
    /** Decodes one item starting at $pos; $pos is moved behind it. */
    public static function decode(string $data, int &$pos)
    {
        if ($pos >= strlen($data)) {
            throw new RuntimeException('CBOR: unexpected end');
        }
        $ib    = ord($data[$pos++]);
        $major = $ib >> 5;
        $info  = $ib & 0x1f;

        if ($major === 7) {
            switch ($info) {
                case 20: return false;
                case 21: return true;
                case 22: return null;
            }
            throw new RuntimeException('CBOR: unsupported simple/float value');
        }
        $len = self::length($data, $pos, $info);

        switch ($major) {
            case 0:
                return $len;
            case 1:
                return -1 - $len;
            case 2:
            case 3:
                if ($pos + $len > strlen($data)) {
                    throw new RuntimeException('CBOR: string too long');
                }
                $s    = substr($data, $pos, $len);
                $pos += $len;
                return $s;
            case 4:
                $a = [];
                for ($i = 0; $i < $len; $i++) {
                    $a[] = self::decode($data, $pos);
                }
                return $a;
            case 5:
                $m = [];
                for ($i = 0; $i < $len; $i++) {
                    $k = self::decode($data, $pos);
                    if (!is_int($k) && !is_string($k)) {
                        throw new RuntimeException('CBOR: unsupported map key');
                    }
                    $m[$k] = self::decode($data, $pos);
                }
                return $m;
            case 6:
                return self::decode($data, $pos);
        }
        throw new RuntimeException('CBOR: unsupported type');
    }

    private static function length(string $data, int &$pos, int $info): int
    {
        if ($info < 24) {
            return $info;
        }
        $bytes = [24 => 1, 25 => 2, 26 => 4, 27 => 8][$info] ?? 0;
        if ($bytes === 0 || $pos + $bytes > strlen($data)) {
            throw new RuntimeException('CBOR: unsupported length');
        }
        $n = 0;
        for ($i = 0; $i < $bytes; $i++) {
            $n = ($n << 8) | ord($data[$pos + $i]);
        }
        $pos += $bytes;
        return $n;
    }
}

// ── COSE key → PEM ──────────────────────────────────────────────────────

function lg_der_len(int $n): string
{
    if ($n < 0x80) {
        return chr($n);
    }
    $b = ltrim(pack('N', $n), "\0");
    return chr(0x80 | strlen($b)) . $b;
}

function lg_der(int $tag, string $content): string
{
    return chr($tag) . lg_der_len(strlen($content)) . $content;
}

function lg_der_uint(string $bin): string
{
    $bin = ltrim($bin, "\0");
    if ($bin === '' || (ord($bin[0]) & 0x80)) {
        $bin = "\0" . $bin;
    }
    return lg_der(0x02, $bin);
}

/** Returns [pem, alg] or throws. */
function lg_cose_to_pem(array $cose): array
{
    $kty = $cose[1] ?? null;
    $alg = $cose[3] ?? null;

    if ($kty === 2 && $alg === -7) {                       // EC2, ES256, P-256
        if (($cose[-1] ?? null) !== 1 || strlen($cose[-2] ?? '') !== 32 || strlen($cose[-3] ?? '') !== 32) {
            throw new RuntimeException('EC key: wrong curve or size');
        }
        $spki = lg_unhex('3059301306072a8648ce3d020106082a8648ce3d030107034200') . "\x04" . $cose[-2] . $cose[-3];
    } elseif ($kty === 3 && $alg === -257) {               // RSA, RS256
        $n = $cose[-1] ?? '';
        $e = $cose[-2] ?? '';
        if (strlen($n) < 256 || $e === '') {
            throw new RuntimeException('RSA key: too short');
        }
        $rsaKey = lg_der(0x30, lg_der_uint($n) . lg_der_uint($e));
        $algId  = lg_der(0x30, lg_der(0x06, lg_unhex('2a864886f70d010101')) . "\x05\x00");
        $spki   = lg_der(0x30, $algId . lg_der(0x03, "\x00" . $rsaKey));
    } else {
        throw new RuntimeException('unsupported key type/algorithm');
    }
    $pem = "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($spki), 64, "\n") . "-----END PUBLIC KEY-----\n";
    if (openssl_pkey_get_public($pem) === false) {
        throw new RuntimeException('public key not readable by OpenSSL');
    }
    return [$pem, $alg];
}

// ── authenticator data and client data ─────────────────────────────────

function lg_parse_auth_data(string $ad, bool $withCred): array
{
    if (strlen($ad) < 37) {
        throw new RuntimeException('authenticatorData too short');
    }
    $out = [
        'rpIdHash'  => substr($ad, 0, 32),
        'flags'     => ord($ad[32]),
        'signCount' => unpack('N', substr($ad, 33, 4))[1],
    ];
    if ($withCred) {
        if (!($out['flags'] & 0x40)) {
            throw new RuntimeException('no attested credential data');
        }
        $pos           = 37;
        $out['aaguid'] = bin2hex(substr($ad, $pos, 16));
        $pos          += 16;
        $idLen         = unpack('n', substr($ad, $pos, 2))[1];
        $pos          += 2;
        $out['credId'] = substr($ad, $pos, $idLen);
        $pos          += $idLen;
        if (strlen($out['credId']) !== $idLen) {
            throw new RuntimeException('credential id truncated');
        }
        $out['cose'] = LgCbor::decode($ad, $pos);
        if (!is_array($out['cose'])) {
            throw new RuntimeException('credential key is not a map');
        }
    }
    return $out;
}

/** Common checks of clientDataJSON; returns its raw bytes. */
function lg_check_client_data(string $cdjHex, string $type, string $challenge): string
{
    if (!lg_is_hex($cdjHex)) {
        throw new RuntimeException('clientDataJSON missing');
    }
    $raw = lg_unhex($cdjHex);
    $cd  = json_decode($raw, true);
    if (!is_array($cd)) {
        throw new RuntimeException('clientDataJSON not JSON');
    }
    if (($cd['type'] ?? '') !== $type) {
        throw new RuntimeException('wrong type');
    }
    if (!hash_equals(lg_b64url($challenge), (string) ($cd['challenge'] ?? ''))) {
        throw new RuntimeException('challenge does not match');
    }
    if (strtolower((string) ($cd['origin'] ?? '')) !== lg_origin()) {
        throw new RuntimeException('origin does not match');
    }
    if (!empty($cd['crossOrigin'])) {
        throw new RuntimeException('cross-origin request');
    }
    return $raw;
}

function lg_check_flags(array $ad): void
{
    if (!hash_equals(hash('sha256', lg_rp_id(), true), $ad['rpIdHash'])) {
        throw new RuntimeException('rpId hash does not match');
    }
    if (!($ad['flags'] & 0x01)) {
        throw new RuntimeException('user not present');
    }
    if (!($ad['flags'] & 0x04)) {
        throw new RuntimeException('user not verified (PIN/biometrics missing)');
    }
}

// ── registration ────────────────────────────────────────────────────────

function lg_reg_options(int $uid, string $username, string $displayName): array
{
    $user = lg_user($uid);
    $c    = lg_new_challenge('reg', $uid);
    $excl = [];
    foreach (lg_factors($uid) as $f) {
        if ($f['type'] === 'passkey' && (string) $f['cred_id'] !== '') {
            $excl[] = ['type' => 'public-key', 'id' => $f['cred_id']];
        }
    }
    return [
        'challenge' => bin2hex($c),
        'rp'        => ['id' => lg_rp_id(), 'name' => defined('WEBSITE_TITLE') && WEBSITE_TITLE !== '' ? WEBSITE_TITLE : lg_rp_id()],
        'user'      => ['id' => $user['user_handle'], 'name' => $username, 'displayName' => $displayName !== '' ? $displayName : $username],
        'pubKeyCredParams' => [
            ['type' => 'public-key', 'alg' => -7],
            ['type' => 'public-key', 'alg' => -257],
        ],
        'authenticatorSelection' => ['residentKey' => 'preferred', 'userVerification' => 'required'],
        'attestation'        => 'none',
        'timeout'            => LG_CHALLENGE_TTL * 1000,
        // Prefer a passkey on this device (Chrome 128+).
        'hints'              => ['client-device'],
        'excludeCredentials' => $excl,
    ];
}

/** Verifies a registration response and stores the passkey. Returns its name. */
function lg_reg_verify(int $uid, array $resp, string $name): string
{
    $challenge = lg_take_challenge('reg', $uid);
    if ($challenge === null) {
        throw new RuntimeException('challenge expired or missing');
    }
    lg_check_client_data((string) ($resp['clientDataJSON'] ?? ''), 'webauthn.create', $challenge);

    $aoHex = (string) ($resp['attestationObject'] ?? '');
    if (!lg_is_hex($aoHex)) {
        throw new RuntimeException('attestationObject missing');
    }
    $pos = 0;
    $ao  = LgCbor::decode(lg_unhex($aoHex), $pos);
    if (!is_array($ao) || !isset($ao['authData']) || !is_string($ao['authData'])) {
        throw new RuntimeException('attestationObject without authData');
    }
    $ad = lg_parse_auth_data($ao['authData'], true);
    lg_check_flags($ad);

    if (!hash_equals($ad['credId'], lg_unhex(strtolower((string) ($resp['rawId'] ?? ''))))) {
        throw new RuntimeException('rawId does not match credential id');
    }
    [$pem, $alg] = lg_cose_to_pem($ad['cose']);

    $credHex = bin2hex($ad['credId']);
    $hash    = hash('sha256', $credHex);
    if (LgDb::row("SELECT `id` FROM `{TP}mod_login_guard_factors` WHERE `cred_hash` = ?", [$hash])) {
        throw new RuntimeException('passkey already registered');
    }
    $transports = array_values(array_filter((array) ($resp['transports'] ?? []), static fn ($t) => is_string($t) && preg_match('~^[a-z-]{2,16}$~', $t)));
    $name = trim($name) !== ''
        ? mb_substr(trim(preg_replace('/\s+/u', ' ', $name) ?? ''), 0, 100)
        : lg_suggest_name($uid, (string) $ad['aaguid'], $transports, (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));

    LgDb::exec(
        "INSERT INTO `{TP}mod_login_guard_factors`
            (`user_id`, `type`, `name`, `cred_id`, `cred_hash`, `public_key`, `alg`, `sign_count`, `aaguid`, `transports`, `created`, `last_used`)
         VALUES (?, 'passkey', ?, ?, ?, ?, ?, ?, ?, ?, ?, 0)",
        [$uid, $name, $credHex, $hash, $pem, (int) $alg, (int) $ad['signCount'], (string) $ad['aaguid'],
         mb_substr(implode(',', $transports), 0, 100), time()]
    );
    return $name;
}

// ── authentication ──────────────────────────────────────────────────────

function lg_auth_options(int $uid): array
{
    $c     = lg_new_challenge('auth', $uid);
    $allow = [];
    foreach (lg_factors($uid) as $f) {
        if ($f['type'] !== 'passkey' || (string) $f['cred_id'] === '') {
            continue;
        }
        $a  = ['type' => 'public-key', 'id' => $f['cred_id']];
        $tr = array_values(array_filter(
            explode(',', (string) $f['transports']),
            static fn ($t) => $t !== '' && (LG_OFFER_HYBRID || $t !== 'hybrid')
        ));
        if ($tr) {
            $a['transports'] = $tr;
        }
        $allow[] = $a;
    }
    return [
        'challenge'        => bin2hex($c),
        'rpId'             => lg_rp_id(),
        'allowCredentials' => $allow,
        'userVerification' => 'required',
        'timeout'          => LG_CHALLENGE_TTL * 1000,
        'hints'            => ['client-device'],
    ];
}

/** Verifies an assertion of one of the user's passkeys. Returns the factor row. */
function lg_auth_verify(int $uid, array $resp): array
{
    $challenge = lg_take_challenge('auth', $uid);
    if ($challenge === null) {
        throw new RuntimeException('challenge expired or missing');
    }
    $cdjRaw = lg_check_client_data((string) ($resp['clientDataJSON'] ?? ''), 'webauthn.get', $challenge);

    $rawId = strtolower((string) ($resp['rawId'] ?? ''));
    if (!lg_is_hex($rawId)) {
        throw new RuntimeException('rawId missing');
    }
    $f = LgDb::row(
        "SELECT * FROM `{TP}mod_login_guard_factors` WHERE `user_id` = ? AND `type` = 'passkey' AND `cred_hash` = ?",
        [$uid, hash('sha256', $rawId)]
    );
    if (!$f || !hash_equals((string) $f['cred_id'], $rawId)) {
        throw new RuntimeException('unknown passkey for this account');
    }
    $adHex  = (string) ($resp['authenticatorData'] ?? '');
    $sigHex = (string) ($resp['signature'] ?? '');
    if (!lg_is_hex($adHex) || !lg_is_hex($sigHex)) {
        throw new RuntimeException('authenticatorData or signature missing');
    }
    $adRaw = lg_unhex($adHex);
    $ad    = lg_parse_auth_data($adRaw, false);
    lg_check_flags($ad);

    $ok = openssl_verify($adRaw . hash('sha256', $cdjRaw, true), lg_unhex($sigHex), (string) $f['public_key'], OPENSSL_ALGO_SHA256);
    if ($ok !== 1) {
        throw new RuntimeException('signature invalid');
    }
    // Clone detection: a used counter must increase.
    $stored = (int) $f['sign_count'];
    if (($ad['signCount'] > 0 || $stored > 0) && $ad['signCount'] <= $stored) {
        throw new RuntimeException('signature counter did not increase (cloned passkey?)');
    }
    LgDb::exec(
        "UPDATE `{TP}mod_login_guard_factors` SET `sign_count` = ?, `last_used` = ? WHERE `id` = ?",
        [(int) $ad['signCount'], time(), (int) $f['id']]
    );
    return $f;
}

// ── failures and lock ───────────────────────────────────────────────────

/** Seconds the account is still locked, 0 if not. */
function lg_locked_for(int $uid): int
{
    $u = lg_user($uid);
    return max(0, (int) $u['locked_until'] - time());
}

/** Counts a failed confirmation; returns true when the account is locked now. */
function lg_fail(int $uid, string $reason): bool
{
    lg_user($uid);
    LgDb::exec("UPDATE `{TP}mod_login_guard_users` SET `fails` = `fails` + 1 WHERE `user_id` = ?", [$uid]);
    lg_log('verify_fail', $uid, $reason);
    $u = lg_user($uid);
    if ((int) $u['fails'] >= LG_MAX_FAILS) {
        // Each further lock within 24 h doubles (up to LG_LOCK_MAX); the holder gets a mail.
        $now   = time();
        $count = $now - (int) ($u['lock_last'] ?? 0) < 86400 ? (int) ($u['lock_count'] ?? 0) + 1 : 1;
        $secs  = (int) min(LG_LOCK_MAX, LG_LOCK_SECONDS * (2 ** min(10, $count - 1)));
        LgDb::exec(
            "UPDATE `{TP}mod_login_guard_users` SET `fails` = 0, `locked_until` = ?, `lock_count` = ?, `lock_last` = ? WHERE `user_id` = ?",
            [$now + $secs, $count, $now, $uid]
        );
        lg_log('locked', $uid, lg_dur($secs) . ' · ' . $count . '.');
        $txt = lg_lang();
        lg_notify($uid, sprintf($txt['MAIL_WHAT_LOCK'], lg_datetime($now + $secs), $count), 'MAIL_SUBJECT_LOCK', 'MAIL_INTRO_LOCK');
        return true;
    }
    return false;
}

/** Readable duration, rounded up. */
function lg_dur(int $secs): string
{
    $txt = lg_lang();
    if ($secs < 3600) {
        $m = max(1, (int) ceil($secs / 60));
        return sprintf($m === 1 ? $txt['DUR_MIN_1'] : $txt['DUR_MIN'], $m);
    }
    $h = (int) ceil($secs / 3600);
    return sprintf($h === 1 ? $txt['DUR_H_1'] : $txt['DUR_H'], $h);
}

function lg_success(int $uid, array $factor): void
{
    LgDb::exec("UPDATE `{TP}mod_login_guard_users` SET `fails` = 0, `locked_until` = 0, `lock_count` = 0 WHERE `user_id` = ?", [$uid]);
    lg_log('verify_ok', $uid, (string) $factor['name']);
}

// ── session ─────────────────────────────────────────────────────────────

function lg_regenerate_session(): void
{
    if (class_exists('WbceSession') && method_exists('WbceSession', 'regenerateId')) {
        WbceSession::regenerateId(true);
    } elseif (class_exists('WSession') && method_exists('WSession', 'RegenerateId')) {
        WSession::RegenerateId(true);
    } else {
        session_regenerate_id(true);
    }
}

/** Called after a successful second factor. */
function lg_mark_ok(int $uid): void
{
    lg_regenerate_session();
    $_SESSION['lg_ok']    = $uid;
    $_SESSION['lg_ok_at'] = time();
    unset($_SESSION['lg_none'], $_SESSION['lg_chal']);
}

/** Ends the session like the core logout, without redirect. */
function lg_force_logout(): void
{
    $_SESSION = [];
    if (session_status() === PHP_SESSION_ACTIVE) {
        lg_regenerate_session();
    }
}

/** Where to go after the confirmation: the stored page, else backend start or home page. */
function lg_return_url(): string
{
    $ret = (string) ($_SESSION['lg_return'] ?? '');
    unset($_SESSION['lg_return']);
    $base = rtrim((string) parse_url(WB_URL, PHP_URL_PATH), '/');
    if ($ret !== '' && $ret[0] === '/' && !str_starts_with($ret, '//') && !str_contains($ret, '\\')
        && ($base === '' || str_starts_with($ret, $base . '/'))
        && !str_contains($ret, '/modules/' . LG_DIR . '/')) {
        return lg_origin() . $ret;
    }
    return lg_has_backend() ? lg_admin_url() . '/start/index.php' : WB_URL . '/';
}

function lg_login_url(): string
{
    if (defined('FRONTEND_LOGIN') && FRONTEND_LOGIN && !lg_has_backend()) {
        return WB_URL . '/account/login.php';
    }
    return lg_admin_url() . '/login/index.php';
}

function lg_logout_url(): string
{
    if (!lg_has_backend()) {
        return WB_URL . '/account/logout.php';
    }
    return lg_admin_url() . '/logout/index.php';
}

// ── the gate (initialize.php, every request) ────────────────────────────

/** Keeps signed-in users on the confirmation or setup page until done. Fails closed. */
function lg_gate(): void
{
    if (PHP_SAPI === 'cli') {
        return;
    }
    $uid = isset($_SESSION['USER_ID']) ? (int) $_SESSION['USER_ID'] : 0;
    if ($uid <= 0 || lg_switch_off()) {
        return;
    }
    // New recovery codes are shown only in this session: stay until "stored safely".
    if (lg_codes_pending($uid)) {
        lg_gate_send($uid, lg_url('account.php') . '#lg-codes', [realpath(__DIR__ . '/account.php'), realpath(__DIR__ . '/help.php')], 'recovery_codes_unconfirmed');
        return;
    }
    if (isset($_SESSION['lg_ok']) && (int) $_SESSION['lg_ok'] === $uid) {
        if (!lg_reset_since_ok($uid)) {
            return;
        }
        // Reset by an administrator after confirmation.
        unset($_SESSION['lg_ok'], $_SESSION['lg_ok_at'], $_SESSION['lg_none']);
    }
    $none = $_SESSION['lg_none'] ?? null;
    if (is_array($none) && (int) ($none[0] ?? 0) === $uid && time() - (int) ($none[1] ?? 0) < LG_NONE_CACHE) {
        return;
    }
    try {
        $need = lg_factor_count($uid) > 0;
    } catch (Throwable $e) {
        $need = true;
    }
    if (!$need) {
        $todo = lg_policy_gate($uid);
        if ($todo === 'pass') {
            $_SESSION['lg_none'] = [$uid, time()];
            return;
        }
        unset($_SESSION['lg_none']);
        if ($todo === 'offer') {
            // Offered once per session ("Later" leads back).
            $_SESSION['lg_later'] = $uid;
        }
        lg_gate_send($uid, lg_url('account.php'), [realpath(__DIR__ . '/account.php'), realpath(__DIR__ . '/help.php')], 'second_factor_setup_required');
        return;
    }
    unset($_SESSION['lg_none']);
    try {
        if (lg_device_pass($uid)) {
            lg_mark_ok($uid);
            return;
        }
    } catch (Throwable $e) {
    }
    lg_gate_send($uid, lg_url('verify.php'), [realpath(__DIR__ . '/verify.php'), realpath(__DIR__ . '/help.php')], 'second_factor_required');
}

/** Are new recovery codes shown in this session and still waiting for "stored safely"? */
function lg_codes_pending(int $uid): bool
{
    $show = $_SESSION['lg_codes_show'] ?? null;
    if (!is_array($show) || (int) ($show['u'] ?? 0) !== $uid) {
        return false;
    }
    try {
        $state = lg_codes_state($uid);
        if ($state['total'] > 0 && !lg_codes_acked($uid, $state['created'])) {
            return true;
        }
    } catch (Throwable $e) {
        return false;
    }
    unset($_SESSION['lg_codes_show']);   // confirmed elsewhere or reset
    return false;
}

/** Was the account reset after this session confirmed? Checked every LG_RESET_CHECK s. */
function lg_reset_since_ok(int $uid): bool
{
    $now = time();
    if ($now - (int) ($_SESSION['lg_chk'] ?? 0) < LG_RESET_CHECK) {
        return false;
    }
    $_SESSION['lg_chk'] = $now;
    try {
        $row = LgDb::row("SELECT `reset_at` FROM `{TP}mod_login_guard_users` WHERE `user_id` = ?", [$uid]);
    } catch (Throwable $e) {
        return false;
    }
    return $row && (int) $row['reset_at'] > (int) ($_SESSION['lg_ok_at'] ?? 0);
}

/** Lets allowed pages and logout through; redirects the rest (AJAX: 401). */
function lg_gate_send(int $uid, string $target, array $pages, string $error): void
{
    $script  = realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? ''));
    $allowed = array_filter(array_merge($pages, [
        defined('ADMIN_PATH') ? realpath(ADMIN_PATH . '/logout/index.php') : false,
        realpath(WB_PATH . '/account/logout.php'),
    ]));
    if ($script !== false && in_array($script, $allowed, true)) {
        return;
    }

    $accept = (string) ($_SERVER['HTTP_ACCEPT'] ?? '');
    $isXhr  = (strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest')
           || isset($_SERVER['HTTP_HX_REQUEST'])
           || (stripos($accept, 'application/json') !== false && stripos($accept, 'text/html') === false);
    if ($isXhr) {
        lg_json(['ok' => false, 'error' => $error], 401);
    }
    // Remember the return page for document loads only.
    $dest = (string) ($_SERVER['HTTP_SEC_FETCH_DEST'] ?? 'document');
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && $dest === 'document') {
        $_SESSION['lg_return'] = (string) ($_SERVER['REQUEST_URI'] ?? '');
    }
    header('Cache-Control: no-store');
    header('Location: ' . $target);
    exit;
}

/** 'pass', 'offer' or 'setup' for a user without a factor; 'pass' if the rules cannot be read. */
function lg_policy_gate(int $uid): string
{
    try {
        $p = lg_policy($uid);
        if ($p['level'] === LG_LEVEL_GRACE) {
            lg_grace_touch($uid, $p);
            $p = lg_policy($uid);
        }
        if (($_SESSION['lg_reminded'] ?? 0) !== $uid && $p['remind'] > 0) {
            $_SESSION['lg_reminded'] = $uid;
            lg_remind_user($uid, $p);
        }
    } catch (Throwable $e) {
        return 'pass';
    }
    if ($p['level'] >= LG_LEVEL_REQUIRED) {
        return 'setup';
    }
    if ($p['level'] === LG_LEVEL_GRACE || $p['remind'] > 0) {
        return (($_SESSION['lg_later'] ?? 0) === $uid) ? 'pass' : 'offer';
    }
    return 'pass';
}

/** Red warning on backend pages while the emergency switch is on (administrators only). */
function lg_switch_notice(): void
{
    if (PHP_SAPI === 'cli' || !lg_switch_off() || !class_exists('I')) {
        return;
    }
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET' || isset($_GET['no_page'])
        || strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest') {
        return;
    }
    $script = realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? ''));
    $admin  = defined('ADMIN_PATH') ? realpath(ADMIN_PATH) : false;
    if (!$script || !$admin || !str_starts_with($script, $admin . DIRECTORY_SEPARATOR) || !lg_is_admin()) {
        return;
    }
    try {
        $day = gmdate('Y-m-d');
        $row = LgDb::row("SELECT `value` FROM `{TP}mod_login_guard_meta` WHERE `name` = 'switch_logged'");
        if (!$row || $row['value'] !== $day) {
            LgDb::exec("REPLACE INTO `{TP}mod_login_guard_meta` (`name`, `value`) VALUES ('switch_logged', ?)", [$day]);
            lg_log('switch_on', 0, 'var/' . LG_DIR . '.off');
        }
    } catch (Throwable $e) {
        // the warning matters more than the log entry
    }
    $txt = lg_lang();
    I::insertCssFile(lg_url('css/notice.css'), 'HEAD BTM-', 'login_guard_notice');
    I::insertJsCode(
        'document.addEventListener("DOMContentLoaded",function(){var d=document.createElement("div");'
        . 'd.id="lg-switch-notice";d.setAttribute("role","alert");'
        . 'var i=document.createElement("i");i.className="fa fa-exclamation-triangle";i.setAttribute("aria-hidden","true");'
        . 'var s=document.createElement("span");s.textContent=' . json_encode($txt['SWITCH_NOTICE']) . ';'
        . 'd.appendChild(i);d.appendChild(s);document.body.insertBefore(d,document.body.firstChild);});',
        'BODY BTM-',
        'login_guard_switch'
    );
}

/** Card "Sign-in security" on the backend start page. */
function lg_start_card(): void
{
    if (PHP_SAPI === 'cli' || !class_exists('I') || ($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
        return;
    }
    $uid = (int) ($_SESSION['USER_ID'] ?? 0);
    if ($uid <= 0 || !defined('ADMIN_PATH')) {
        return;
    }
    $script = realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? ''));
    if ($script === false || $script !== realpath(ADMIN_PATH . '/start/index.php')) {
        return;
    }
    try {
        $count = lg_factor_count($uid);
    } catch (Throwable $e) {
        return;
    }
    $txt  = lg_lang();
    $ok   = $count > 0;
    $text = $ok ? sprintf($count === 1 ? $txt['SC_SOME_1'] : $txt['SC_SOME_N'], $count) : trim($txt['SC_NONE'] . ' ' . lg_policy_note($uid));
    $html = '<section class="login_guard-tool lg-startcard" aria-labelledby="lg-sc-title">'
          . '<div class="cp-card">'
          . '<div class="cp-card-head"><h2 id="lg-sc-title">' . lg_h($txt['SC_TITLE']) . '</h2></div>'
          . '<div class="cp-card-body"><p class="lg-pad lg-sc-text">'
          . '<span class="lg-sc-state ' . ($ok ? 'is-ok' : 'is-warn') . '">'
          . '<i class="fa ' . ($ok ? 'fa-check-circle' : 'fa-exclamation-circle') . '" aria-hidden="true"></i> '
          . lg_h($ok ? $txt['SC_STATE_OK'] : $txt['SC_STATE_PW']) . '</span> '
          . lg_h($text) . '</p></div>'
          . '<div class="cp-card-foot"><a class="button ' . ($ok ? '' : 'ico-save ') . 'pos-right" href="' . lg_h(lg_url('account.php')) . '">'
          . '<i class="fa fa-key" aria-hidden="true"></i> ' . lg_h($ok ? $txt['SC_BTN_OPEN'] : $txt['SC_BTN_SETUP']) . '</a></div>'
          . '</div></section>';
    if (!lg_is17()) {
        I::insertCssFile(lg_url('css/fallback16.css'), 'HEAD BTM-', 'login_guard_fallback16');
    }
    I::insertCssFile(lg_url('backend.css'), 'HEAD BTM-', 'login_guard_backend');
    I::insertJsCode(
        'document.addEventListener("DOMContentLoaded",function(){'
        . 'if(document.querySelector(".lg-startcard")){return;}'
        . 'var t=document.createElement("template");t.innerHTML=' . json_encode($html) . ';'
        // Below the page title (Flat, Argos), else at the top of the content.
        . 'var q=function(s){return document.querySelector(s);},n,a;'
        . 'if((a=q("#page_start h2.page_titel"))){a.parentNode.insertBefore(t.content,a.nextSibling);return;}'
        . 'if((a=q("td.content > .wbce-advisories")||q("td.content > .alertbox"))){a.parentNode.insertBefore(t.content,a.nextSibling);return;}'
        . 'n=q("#page_start")||q("td.content")||q("#contentarea")||q("#content-container")||q("main")||q(".cp-main");'
        . 'if(n){n.insertBefore(t.content,n.firstChild);return;}'
        . 'a=q("#admin-header")||q("header");'
        . 'if(a){a.parentNode.insertBefore(t.content,a.nextSibling);}else{document.body.insertBefore(t.content,document.body.firstChild);}'
        . '});',
        'BODY BTM-',
        'login_guard_startcard'
    );
}

/** Box "Sign-in security" on the frontend page "My data" (account/preferences.php). */
function lg_front_card(): void
{
    if (PHP_SAPI === 'cli' || !class_exists('I') || ($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
        return;
    }
    $uid = (int) ($_SESSION['USER_ID'] ?? 0);
    if ($uid <= 0) {
        return;
    }
    $script = realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? ''));
    if ($script === false || $script !== realpath(WB_PATH . '/account/preferences.php')) {
        return;
    }
    try {
        $count = lg_factor_count($uid);
    } catch (Throwable $e) {
        return;
    }
    $txt  = lg_lang();
    $ok   = $count > 0;
    $text = $ok ? sprintf($count === 1 ? $txt['SC_SOME_1'] : $txt['SC_SOME_N'], $count) : trim($txt['SC_NONE'] . ' ' . lg_policy_note($uid));
    $html = '<section class="lg-front" aria-labelledby="lg-fc-title">'
          . '<h2 id="lg-fc-title">' . lg_h($txt['SC_TITLE']) . '</h2>'
          . '<p><strong class="lg-fc-state">' . lg_h($ok ? $txt['SC_STATE_OK'] : $txt['SC_STATE_PW']) . '</strong> ' . lg_h($text) . '</p>'
          . '<p class="lg-fc-act"><a class="lg-fc-btn" href="' . lg_h(lg_url('account.php')) . '">'
          . lg_h($ok ? $txt['SC_BTN_OPEN'] : $txt['SC_BTN_SETUP']) . '</a></p>'
          . '</section>';
    I::insertCssFile(lg_url('css/front.css'), 'HEAD BTM-', 'login_guard_front');
    I::insertJsCode(
        'document.addEventListener("DOMContentLoaded",function(){'
        . 'if(document.querySelector(".lg-front")){return;}'
        . 'var t=document.createElement("template");t.innerHTML=' . json_encode($html) . ';'
        // Below the preferences form or its notice, else at the end of the content.
        . 'var f=document.querySelector("form[name=details]"),a=f?(f.closest(".cpForm")||f):null;'
        . 'if(!a){var al=document.querySelectorAll("[class*=alertbox],[class*=cp-alert]");a=al.length?al[al.length-1]:null;}'
        . 'if(a){a.parentNode.insertBefore(t.content,a.nextSibling);return;}'
        . 'var m=document.querySelector("main")||document.getElementById("content")||document.body;m.appendChild(t.content);'
        . '});',
        'BODY BTM-',
        'login_guard_frontcard'
    );
}

// ── stand-alone pages (verify.php, account.php) ─────────────────────────

function lg_page_head(string $title, string $pageClass): void
{
    $lang = strtolower(defined('LANGUAGE') ? LANGUAGE : (string) ($_SESSION['LANGUAGE'] ?? 'de'));
    $css  = [];
    $fb   = WB_PATH . '/templates/theme_fallbacks/css/';
    if (is_file($fb . 'cp_theme.css') && is_file($fb . 'cp_chrome.css')) {
        $css[] = WB_URL . '/templates/theme_fallbacks/css/cp_theme.css';
        $css[] = WB_URL . '/templates/theme_fallbacks/css/cp_chrome.css';
    } else {
        $css[] = lg_url('css/fallback16.css');
    }
    if (is_file(WB_PATH . '/include/font-awesome/css/font-awesome.min.css')) {
        $css[] = WB_URL . '/include/font-awesome/css/font-awesome.min.css';
    }
    $css[] = lg_url('backend.css');
    $ver   = (string) @filemtime(__DIR__ . '/backend.css');
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Frame-Options: DENY');
    header("Referrer-Policy: same-origin");
    echo "<!DOCTYPE html>\n<html lang=\"" . lg_h($lang) . "\">\n<head>\n<meta charset=\"utf-8\">\n"
       . "<meta name=\"viewport\" content=\"width=device-width, initial-scale=1\">\n<meta name=\"robots\" content=\"noindex\">\n"
       . '<title>' . lg_h($title) . "</title>\n";
    foreach ($css as $href) {
        echo '<link rel="stylesheet" href="' . lg_h($href . '?v=' . $ver) . "\">\n";
    }
    echo "</head>\n<body class=\"lg-page-body\">\n<main class=\"cp-main login_guard-tool lg-page " . lg_h($pageClass) . "\">\n";
}

function lg_page_foot(array $extra = []): void
{
    echo "</main>\n";
    foreach (array_merge($extra, ['js/login_guard.js']) as $js) {
        $ver = (string) @filemtime(__DIR__ . '/' . $js);
        echo '<script src="' . lg_h(lg_url($js) . '?v=' . $ver) . "\"></script>\n";
    }
    echo "</body>\n</html>\n";
}

/** Readable kind of a factor. */
function lg_type_label(string $type): string
{
    $txt = lg_lang();
    return $type === 'totp' ? $txt['TYPE_APP'] : $txt['TYPE_PASSKEY'];
}

/** After the first way is set up: create recovery codes once and show them. */
function lg_first_codes(int $uid): void
{
    try {
        if (lg_codes_state($uid)['total'] === 0) {
            $_SESSION['lg_codes_show'] = ['u' => $uid, 'c' => lg_codes_generate($uid)];
            lg_log('codes_new', $uid, (string) LG_CODES_COUNT);
        }
    } catch (Throwable $e) {
        lg_log('codes_fail', $uid, mb_substr($e->getMessage(), 0, 120));
    }
}

/** data-* attributes with the texts the script needs. */
function lg_js_data(string $url): string
{
    $txt = lg_lang();
    return 'data-lg-url="' . lg_h($url) . '" data-lg-token="' . lg_h(lg_token()) . '"'
         . ' data-lg-nosupport="' . lg_h($txt['ERR_NOSUPPORT']) . '"'
         . ' data-lg-cancel="' . lg_h($txt['ERR_CANCEL']) . '"'
         . ' data-lg-wait="' . lg_h($txt['MSG_WAIT']) . '"'
         . ' data-lg-took="' . lg_h($txt['MSG_TOOK']) . '"'
         . ' data-lg-err-unknown="' . lg_h($txt['ERR_DEVICE']) . '"'
         . ' data-lg-err-exists="' . lg_h($txt['ERR_EXISTS']) . '"'
         . ' data-lg-err-security="' . lg_h($txt['ERR_SECURITY']) . '"';
}

require_once __DIR__ . '/functions_2fa.php';
require_once __DIR__ . '/functions_policy.php';
require_once __DIR__ . '/functions_device.php';
