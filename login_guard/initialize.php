<?php
/** Login Guard — runs on every request: gate, switch warning, start card, front box. */
defined('WB_PATH') or die('No direct access');
require_once __DIR__ . '/functions.php';

lg_gate();
lg_switch_notice();
lg_start_card();
lg_front_card();
