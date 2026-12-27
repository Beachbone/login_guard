<?php
/**
 * Login Guard — droplet [[LoginGuard?text=…]]: link for signed-in visitors ($lgArgs).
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
