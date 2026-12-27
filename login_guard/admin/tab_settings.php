<?php
/**
 * Login Guard — Admin tool tab "Settings".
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
<form class="cp-card lg-rules" id="lg-rules" method="post" action="<?php echo lg_h($toolUrl); ?>">
    <div class="cp-card-head"><h2><?php echo lg_h($txt['T_CARD_RULES']); ?></h2></div>
    <div class="cp-card-body">
        <p class="lg-pad"><?php echo lg_h($txt['RULES_TEXT']); ?></p>
        <div class="lg-table-wrap">
            <table class="cp-table lg-stack">
                <caption class="lg-sr"><?php echo lg_h($txt['T_CARD_RULES']); ?></caption>
                <thead><tr>
                    <th scope="col"><?php echo lg_h($txt['COL_GROUP']); ?></th>
                    <th scope="col"><?php echo lg_h($txt['COL_LEVEL']); ?></th>
                    <th scope="col"><?php echo lg_h($txt['COL_GRACE']); ?></th>
                    <th scope="col"><?php echo lg_h($txt['COL_DEADLINE']); ?></th>
                    <th scope="col"><?php echo lg_h($txt['COL_REMEMBER']); ?></th>
                </tr></thead>
                <tbody>
                <?php foreach ($groups as $gid => $gname) {
                    $r = $rules[$gid] ?? ['level' => 0, 'grace_mode' => 'days', 'grace_value' => 14, 'deadline' => false, 'remember' => $gid === 1 ? 0 : LG_REMEMBER_DEFAULT];
                    $isDate = $r['grace_mode'] === 'date'; ?>
                    <tr>
                        <th scope="row" class="lg-namecell"><label for="lg-lv-<?php echo $gid; ?>"><?php echo lg_h($gname); ?></label></th>
                        <td data-label="<?php echo lg_h($txt['COL_LEVEL']); ?>"><select class="lg-f lg-f" id="lg-lv-<?php echo $gid; ?>" name="level[<?php echo $gid; ?>]"<?php echo $dis; ?>>
                            <?php foreach ($levels as $k => $l) { ?><option value="<?php echo $k; ?>"<?php echo $r['level'] === $k ? ' selected' : ''; ?>><?php echo lg_h($l); ?></option><?php } ?>
                        </select></td>
                        <td data-label="<?php echo lg_h($txt['COL_GRACE']); ?>"><div class="lg-grace">
                            <label class="lg-sr" for="lg-gm-<?php echo $gid; ?>"><?php echo lg_h(sprintf($txt['LBL_GRACE_MODE'], $gname)); ?></label>
                            <select class="lg-f lg-f lg-gmode" id="lg-gm-<?php echo $gid; ?>" name="mode[<?php echo $gid; ?>]"<?php echo $dis; ?>>
                                <?php foreach ($modes as $k => $l) { ?><option value="<?php echo $k; ?>"<?php echo $r['grace_mode'] === $k ? ' selected' : ''; ?>><?php echo lg_h($l); ?></option><?php } ?>
                            </select>
                            <label class="lg-sr" for="lg-gn-<?php echo $gid; ?>"><?php echo lg_h(sprintf($txt['LBL_GRACE_NUM'], $gname)); ?></label>
                            <input type="number" class="lg-f lg-f lg-gnum" id="lg-gn-<?php echo $gid; ?>" name="gnum[<?php echo $gid; ?>]" min="0" max="365"
                                   value="<?php echo $isDate ? 14 : (int) $r['grace_value']; ?>"<?php echo $dis; ?>>
                            <label class="lg-sr" for="lg-gd-<?php echo $gid; ?>"><?php echo lg_h(sprintf($txt['LBL_GRACE_DATE'], $gname)); ?></label>
                            <input type="date" class="lg-f lg-f lg-gdate" id="lg-gd-<?php echo $gid; ?>" name="gdate[<?php echo $gid; ?>]"
                                   value="<?php echo lg_h($isDate ? lg_day_str((int) $r['grace_value'], true) : ''); ?>"<?php echo $dis; ?>>
                        </div></td>
                        <td data-label="<?php echo lg_h($txt['COL_DEADLINE']); ?>"><label class="lg-check"><input type="checkbox" name="dl[<?php echo $gid; ?>]" value="1"<?php echo $r['deadline'] ? ' checked' : ''; ?><?php echo $dis; ?>>
                            <span class="lg-sr"><?php echo lg_h(sprintf($txt['LBL_DEADLINE_GROUP'], $gname)); ?></span></label></td>
                        <td data-label="<?php echo lg_h($txt['COL_REMEMBER']); ?>"><div class="lg-grace">
                            <label class="lg-sr" for="lg-rm-<?php echo $gid; ?>"><?php echo lg_h(sprintf($txt['LBL_REMEMBER'], $gname)); ?></label>
                            <input type="number" class="lg-f lg-f lg-gnum" id="lg-rm-<?php echo $gid; ?>" name="remember[<?php echo $gid; ?>]" min="0" max="<?php echo LG_REMEMBER_MAX; ?>"
                                   value="<?php echo (int) $r['remember']; ?>"<?php echo $dis; ?>> <span class="lg-small"><?php echo lg_h($txt['REMEMBER_UNIT']); ?></span>
                        </div></td>
                    </tr>
                <?php } ?>
                </tbody>
            </table>
        </div>
        <p class="lg-pad lg-small"><?php echo lg_h($txt['RULES_HINT']); ?></p>
        <div class="cp-setting-row">
            <div class="cp-setting-name"><label for="lg-deadline"><?php echo lg_h($txt['LBL_DEADLINE']); ?></label></div>
            <div class="cp-setting-value">
                <input type="date" class="lg-f lg-f" id="lg-deadline" name="deadline" value="<?php echo lg_h(lg_day_str($dlTs)); ?>" aria-describedby="lg-deadline-hint"<?php echo $dis; ?>>
                <div class="cp-setting-hint" id="lg-deadline-hint"><?php echo lg_h($txt['HINT_DEADLINE']); ?></div>
            </div>
        </div>
    </div>
    <?php if ($isAdmin) { ?>
    <div class="cp-card-foot">
        <input type="hidden" name="lg_do" value="rules"><?php echo $ftan; ?>
        <button type="submit" class="button ico-save pos-right"><?php echo lg_h($txt['BTN_SAVE']); ?></button>
    </div>
    <?php } ?>
</form>

<form class="cp-card" id="lg-logset" method="post" action="<?php echo lg_h($toolUrl); ?>">
    <div class="cp-card-head"><h2><?php echo lg_h($txt['CARD_LOG_SETTINGS']); ?></h2></div>
    <div class="cp-card-body">
        <div class="cp-setting-row">
            <div class="cp-setting-name"><label for="lg-log-days"><?php echo lg_h($txt['LBL_LOG_DAYS']); ?></label></div>
            <div class="cp-setting-value">
                <div class="lg-grace"><input type="number" class="lg-f lg-f lg-gnum" id="lg-log-days" name="log_days" min="<?php echo LG_LOG_DAYS_MIN; ?>" max="<?php echo LG_LOG_DAYS_MAX; ?>"
                       value="<?php echo lg_log_days(); ?>" required aria-describedby="lg-log-days-hint"<?php echo $dis; ?>> <span class="lg-small"><?php echo lg_h($txt['REMEMBER_UNIT']); ?></span></div>
                <div class="cp-setting-hint" id="lg-log-days-hint"><?php echo lg_h(sprintf($txt['HINT_LOG_DAYS'], LG_LOG_DAYS_MIN, LG_LOG_DAYS_MAX, LG_LOG_DAYS)); ?></div>
            </div>
        </div>
    </div>
    <?php if ($isAdmin) { ?>
    <div class="cp-card-foot">
        <input type="hidden" name="lg_do" value="log_days"><?php echo $ftan; ?>
        <button type="submit" class="button ico-save pos-right"><?php echo lg_h($txt['BTN_SAVE']); ?></button>
    </div>
    <?php } ?>
</form>
