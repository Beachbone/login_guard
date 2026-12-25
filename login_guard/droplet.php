<?php
/** Login Guard — droplet [[LoginGuard?text=…]]: link for signed-in visitors ($lgArgs). */
defined('WB_PATH') or die('No direct access');
require_once __DIR__ . '/functions.php';

$lgUid = (int) ($_SESSION['USER_ID'] ?? 0);
if ($lgUid <= 0) {
    return '';
}
$lgTxt  = lg_lang();
$lgText = trim((string) (($lgArgs ?? [])['text'] ?? ''));
if ($lgText === '') {
    $lgText = $lgTxt['DROPLET_LINK'];
}
try {
    $lgOk = lg_factor_count($lgUid) > 0;
} catch (Throwable $e) {
    $lgOk = true;
}
return '<a class="login_guard-link" href="' . lg_h(lg_url('account.php')) . '">'
    . lg_h($lgText) . '</a>'
    . ($lgOk ? '' : ' <span class="login_guard-hint">(' . lg_h($lgTxt['DROPLET_NONE']) . ')</span>');
