<?php
/**
 * Login Guard — removes the tables and the key file; administrators are told by mail.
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

try {
    require_once __DIR__ . '/functions.php';
    $lgTxt = lg_lang();
    $lgBy  = (string) ($_SESSION['USERNAME'] ?? '');
    foreach (LgDb::rows("SELECT `user_id` FROM `{TP}users` WHERE `active` = 1 AND (`group_id` = 1 OR FIND_IN_SET('1', `groups_id`))") as $lgAdm) {
        lg_notify((int) $lgAdm['user_id'], sprintf($lgTxt['MAIL_WHAT_UNINSTALL'], $lgBy));
    }
} catch (Throwable $lgErr) {
}

foreach (['factors', 'users', 'codes', 'groups', 'devices', 'log', 'meta'] as $lgTable) {
    $database->query("DROP TABLE IF EXISTS `{TP}mod_login_guard_" . $lgTable . "`");
}
$lgRes = $database->query("SHOW TABLES LIKE '{TP}mod_droplets'");
if (is_object($lgRes) && $lgRes->fetchRow()) {
    $database->query("DELETE FROM `{TP}mod_droplets` WHERE `name` = 'LoginGuard'");
}
$lgKeyDir = WB_PATH . '/var/login_guard';
foreach (['key.php', '.htaccess', 'index.php'] as $lgFile) {
    if (is_file($lgKeyDir . '/' . $lgFile)) {
        @unlink($lgKeyDir . '/' . $lgFile);
    }
}
if (is_dir($lgKeyDir)) {
    @rmdir($lgKeyDir);
}
unset($lgTable, $lgKeyDir, $lgFile, $lgRes);
