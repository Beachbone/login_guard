<?php
/**
 * Login Guard — Admin tool tab "Log".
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
<div class="cp-card">
    <div class="cp-card-head"><h2><?php echo lg_h($txt['T_CARD_LOG']); ?></h2></div>
    <div class="cp-card-body">
        <div class="cp-toolbar lg-pad lg-logbar">
            <span class="lg-small"><?php echo lg_h(sprintf($logAll ? $txt['LOG_SHOWN_ALL'] : $txt['LOG_SHOWN_LAST'], count($log), $logN)); ?></span>
            <?php if ($logN > 50) { ?>
            <a class="button" href="<?php echo lg_h($toolUrl . '&tab=log' . ($logAll ? '' : '&lg_all=1')); ?>"><?php echo lg_h($logAll ? $txt['LOG_SHOW_LAST'] : sprintf($txt['LOG_SHOW_ALL'], $logN)); ?></a>
            <?php } ?>
            <?php if ($logN > 0) { ?>
            <a class="button pull-right" href="<?php echo lg_h($toolUrl . '&tab=log&lg_csv=1'); ?>" download><i class="fa fa-download" aria-hidden="true"></i> <?php echo lg_h($txt['LOG_CSV']); ?></a>
            <?php } ?>
        </div>
        <?php if (!$log) { ?>
            <p class="lg-pad"><?php echo lg_h($txt['LOG_EMPTY']); ?></p>
        <?php } else { ?>
        <div class="lg-table-wrap">
            <table class="cp-table">
                <caption class="lg-sr"><?php echo lg_h(sprintf($txt['LOG_CAPTION'], lg_log_days()) . ' ' . $txt['LOG_SORT_HINT']); ?></caption>
                <thead><tr>
                    <?php foreach ([['LOG_TIME', 'n', ''], ['LOG_USER', 't', ''], ['LOG_EVENT', 't', ''], ['LOG_DETAIL', 't', 'sm-hide'], ['LOG_IP', 't', 'md-hide']] as $i => [$k, $type, $cls]) { ?>
                    <th scope="col"<?php echo $cls !== '' ? ' class="' . $cls . '"' : ''; ?><?php echo $i === 0 ? ' aria-sort="descending"' : ''; ?>>
                        <button type="button" class="lg-sort" data-lg-sort="<?php echo $type; ?>"><?php echo lg_h($txt[$k]); ?></button>
                    </th>
                    <?php } ?>
                </tr></thead>
                <tbody>
                <?php foreach ($log as $l) {
                    $who = (int) $l['user_id'] > 0 ? (string) ($l['username'] ?? ('#' . (int) $l['user_id'])) : '–'; ?>
                    <tr>
                        <th scope="row" class="lg-namecell lg-nowrap" data-sort="<?php echo (int) $l['time'] * 100000 + (int) $l['id'] % 100000; ?>"><?php echo lg_h(lg_datetime((int) $l['time'])); ?></th>
                        <td><?php echo lg_h($who); ?></td>
                        <td class="lg-ev lg-ev-<?php echo lg_h(preg_replace('~[^a-z_]~', '', (string) $l['event'])); ?>"><?php echo lg_h($events[$l['event']] ?? $l['event']); ?></td>
                        <td class="sm-hide lg-detail"><?php echo lg_h($l['detail']); ?></td>
                        <td class="md-hide lg-nowrap"><?php echo lg_h($l['ip']); ?></td>
                    </tr>
                <?php } ?>
                </tbody>
            </table>
        </div>
        <?php } ?>
    </div>
    <div class="cp-card-foot"><span class="lg-hint"><?php echo lg_h(sprintf($txt['LOG_KEEP'], lg_log_days())); ?></span></div>
</div>
