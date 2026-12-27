<?php
/**
 * Login Guard — runs on every request: gate, switch warning, start card, front box.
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

lg_gate();
lg_switch_notice();
lg_start_card();
lg_front_card();
