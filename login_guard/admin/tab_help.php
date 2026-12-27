<?php
/**
 * Login Guard — Admin tool tab "Help".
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

$help = lg_help_texts();
?>
<div class="lg-help">
    <div class="cp-card">
        <div class="cp-card-head"><h2><?php echo lg_h($help['part_admin']); ?></h2></div>
        <div class="cp-card-body">
            <p class="lg-pad"><?php echo lg_h($help['admin_intro']); ?></p>
            <nav class="lg-toc-body" aria-label="<?php echo lg_h($help['toc']); ?>">
                <ul>
                    <?php foreach ($help['admin'] as $s) { ?>
                    <li><a href="#lg-h-<?php echo lg_h($s['id']); ?>"><?php echo lg_h($s['title']); ?></a></li>
                    <?php } ?>
                </ul>
            </nav>
            <?php foreach ($help['admin'] as $s) { ?>
            <section class="lg-help-sec" id="lg-h-<?php echo lg_h($s['id']); ?>" aria-labelledby="lg-ht-<?php echo lg_h($s['id']); ?>">
                <h3 id="lg-ht-<?php echo lg_h($s['id']); ?>"><?php echo lg_h($s['title']); ?></h3>
                <?php echo lg_help_body($s['body']); ?>
            </section>
            <?php } ?>
        </div>
        <div class="cp-card-foot">
            <span class="lg-hint"><?php echo lg_h($help['user_hint']); ?></span>
            <a class="button pos-right" href="<?php echo lg_h(lg_url('help.php')); ?>"><i class="fa fa-question-circle" aria-hidden="true"></i> <?php echo lg_h($help['user_link']); ?></a>
        </div>
    </div>
</div>
