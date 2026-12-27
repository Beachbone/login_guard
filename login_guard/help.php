<?php
/**
 * Login Guard — user help; also reachable while the gate holds the user.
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
$help = lg_help_texts();
$uid  = (int) ($_SESSION['USER_ID'] ?? 0);

$pending = false;
try {
    $pending = $uid > 0 && (int) ($_SESSION['lg_ok'] ?? 0) !== $uid && lg_factor_count($uid) > 0 && !lg_switch_off();
} catch (Throwable $e) {
    $pending = true;
}
$admin   = $uid > 0 && !$pending && lg_is_admin();
$toolUrl = lg_admin_url() . '/admintools/tool.php?tool=' . LG_DIR;

lg_page_head($help['title'], 'lg-wide lg-help');
?>
    <header class="lg-pagehead" id="lg-top">
        <h1 class="lg-h1"><?php echo lg_h($help['title']); ?></h1>
        <nav class="lg-nav" aria-label="<?php echo lg_h($txt['A_NAV']); ?>">
            <?php if ($pending) { ?>
            <a class="lg-link" href="<?php echo lg_h(lg_url('verify.php')); ?>"><?php echo lg_h($help['back_verify']); ?></a>
            <?php } elseif ($uid > 0) { ?>
            <a class="lg-link" href="<?php echo lg_h(lg_url('account.php')); ?>"><?php echo lg_h($help['back_account']); ?></a>
            <?php if ($admin) { ?>
            <a class="lg-link" href="<?php echo lg_h($toolUrl . '&tab=help'); ?>"><?php echo lg_h($help['admin_link']); ?></a>
            <?php } ?>
            <?php } else { ?>
            <a class="lg-link" href="<?php echo lg_h(WB_URL . '/'); ?>"><?php echo lg_h($txt['LINK_WEBSITE']); ?></a>
            <?php } ?>
        </nav>
    </header>

    <p class="lg-intro"><?php echo lg_h($help['intro']); ?></p>

    <nav class="cp-card lg-toc" aria-labelledby="lg-toc-title">
        <div class="cp-card-head"><h2 id="lg-toc-title"><?php echo lg_h($help['toc']); ?></h2></div>
        <div class="cp-card-body lg-toc-body">
            <ul>
                <?php foreach ($help['user'] as $s) { ?>
                <li><a href="#lg-h-<?php echo lg_h($s['id']); ?>"><?php echo lg_h($s['title']); ?></a></li>
                <?php } ?>
            </ul>
        </div>
    </nav>

    <section class="cp-card lg-help-part" aria-labelledby="lg-part-user">
        <div class="cp-card-head"><h2 id="lg-part-user"><?php echo lg_h($help['part_user']); ?></h2></div>
        <div class="cp-card-body">
            <?php foreach ($help['user'] as $s) { ?>
            <section class="lg-help-sec" id="lg-h-<?php echo lg_h($s['id']); ?>" aria-labelledby="lg-ht-<?php echo lg_h($s['id']); ?>">
                <h3 id="lg-ht-<?php echo lg_h($s['id']); ?>"><?php echo lg_h($s['title']); ?></h3>
                <?php echo lg_help_body($s['body']); ?>
                <p class="lg-help-top"><a href="#lg-top"><?php echo lg_h($help['top']); ?></a></p>
            </section>
            <?php } ?>
        </div>
    </section>
<?php
lg_page_foot();
