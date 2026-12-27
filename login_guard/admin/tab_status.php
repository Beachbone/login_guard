<?php
/**
 * Login Guard — Admin tool tab "Status".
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
?>
<p class="lg-intro"><?php echo lg_h($txt['T_INTRO']); ?></p>
<div class="cp-card">
    <div class="cp-card-head"><h2><?php echo lg_h($txt['T_CARD_OWN']); ?></h2></div>
    <div class="cp-card-body"><p class="lg-pad"><?php echo lg_h($txt['T_OWN_TEXT']); ?></p></div>
    <div class="cp-card-foot">
        <a class="button ico-save pos-right" href="<?php echo lg_h(lg_url('account.php')); ?>">
            <i class="fa fa-key" aria-hidden="true"></i> <?php echo lg_h($txt['T_OWN_LINK']); ?>
        </a>
    </div>
</div>

<div class="cp-card" id="lg-emergency">
    <div class="cp-card-head"><h2><?php echo lg_h($txt['EMERG_TITLE']); ?></h2></div>
    <div class="cp-card-body lg-pad">
        <p><?php echo lg_h($txt['EMERG_INTRO']); ?></p>
        <ol class="lg-steps">
            <li><?php echo lg_h($txt['EMERG_1']); ?></li>
            <li><?php echo lg_h($txt['EMERG_2']); ?></li>
            <li><?php echo lg_h(sprintf($txt['EMERG_3'], 'var/' . LG_DIR . '.off')); ?></li>
            <li><?php echo lg_h($txt['EMERG_4']); ?>
                <pre class="lg-sql"><code><?php echo lg_h(
                    'DELETE FROM `' . TABLE_PREFIX . "mod_login_guard_factors` WHERE `user_id` = " . $me . ";
"
                    . 'UPDATE `' . TABLE_PREFIX . "mod_login_guard_users` SET `fails` = 0, `locked_until` = 0 WHERE `user_id` = " . $me . ';'
                ); ?></code></pre>
                <span class="lg-small"><?php echo lg_h(sprintf($txt['EMERG_4_HINT'], $me)); ?></span></li>
        </ol>
        <p class="lg-small"><?php echo lg_h($txt['EMERG_AFTER']); ?></p>
    </div>
</div>

<div class="cp-card">
    <div class="cp-card-head"><h2><?php echo lg_h($txt['T_CARD_STATUS']); ?></h2></div>
    <div class="cp-card-body">
        <dl class="lg-pad lg-diag">
            <dt><?php echo lg_h($txt['DIAG_VERSION']); ?></dt><dd><?php echo lg_h($ver . ' · WBCE ' . (lg_is17() ? '1.7' : '1.6') . ' · PHP ' . PHP_VERSION); ?></dd>
            <dt><?php echo lg_h($txt['DIAG_USERS']); ?></dt><dd><?php echo lg_h(sprintf($txt['DIAG_USERS_VAL'], $users, $keys, $apps)); ?></dd>
            <dt><?php echo lg_h($txt['DIAG_RPID']); ?></dt><dd><code><?php echo lg_h(lg_rp_id()); ?></code></dd>
            <dt><?php echo lg_h($txt['DIAG_ORIGIN']); ?></dt><dd><code><?php echo lg_h(lg_origin()); ?></code></dd>
            <dt><?php echo lg_h($txt['DIAG_HTTPS']); ?></dt><dd><?php echo lg_h($https ? $txt['YES'] : $txt['NO']); ?></dd>
            <dt><?php echo lg_h($txt['DIAG_OPENSSL']); ?></dt><dd><?php echo lg_h(defined('OPENSSL_VERSION_TEXT') ? OPENSSL_VERSION_TEXT : $txt['NO']); ?></dd>
            <dt><?php echo lg_h($txt['DIAG_SODIUM']); ?></dt><dd><?php echo lg_h($sodium ? $txt['YES'] : $txt['NO']); ?></dd>
            <dt><?php echo lg_h($txt['DIAG_KEY']); ?></dt><dd><?php echo lg_h($keyOk ? sprintf($txt['DIAG_KEY_OK'], 'var/' . LG_DIR . '/key.php') : $txt['DIAG_KEY_BAD']); ?></dd>
            <?php if (defined('SMART_LOGIN')) {
                $smart = SMART_LOGIN === true || in_array(strtolower((string) SMART_LOGIN), ['1', 'true'], true); ?>
            <dt><?php echo lg_h($txt['DIAG_SMART']); ?></dt><dd<?php echo $smart ? ' class="lg-warn"' : ''; ?>><?php echo lg_h($smart ? $txt['DIAG_SMART_ON'] : $txt['NO']); ?></dd>
            <?php } ?>
            <dt><?php echo lg_h($txt['DIAG_SWITCH']); ?></dt><dd><?php echo lg_h($off ? $txt['SWITCH_ACTIVE'] : $txt['SWITCH_INACTIVE']); ?></dd>
        </dl>
    </div>
</div>
