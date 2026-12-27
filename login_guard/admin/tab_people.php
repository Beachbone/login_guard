<?php
/**
 * Login Guard — Admin tool tab "People".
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

$back = '<input type="hidden" name="lg_group" value="' . (int) $filter . '">';
?>
<div class="cp-card" id="lg-people">
    <div class="cp-card-head"><h2><?php echo lg_h($txt['T_CARD_PEOPLE']); ?></h2></div>
    <div class="cp-card-body">
        <form class="lg-pad lg-filter" method="get" action="<?php echo lg_h(strtok($toolUrl, '?')); ?>">
            <input type="hidden" name="tool" value="<?php echo lg_h(LG_DIR); ?>">
            <input type="hidden" name="tab" value="people">
            <label for="lg-filter"><?php echo lg_h($txt['LBL_FILTER']); ?></label>
            <select class="lg-f lg-f" id="lg-filter" name="lg_group">
                <option value="0"><?php echo lg_h($txt['FILTER_ALL']); ?></option>
                <?php foreach ($groups as $gid => $gname) { ?><option value="<?php echo $gid; ?>"<?php echo $filter === $gid ? ' selected' : ''; ?>><?php echo lg_h($gname); ?></option><?php } ?>
            </select>
            <button type="submit" class="button"><?php echo lg_h($txt['BTN_FILTER']); ?></button>
            <span class="lg-small"><?php echo lg_h(sprintf($txt['FILTER_COUNT'], count($people))); ?></span>
        </form>
        <div class="lg-table-wrap">
            <table class="cp-table lg-stack lg-people">
                <caption class="lg-sr"><?php echo lg_h($txt['T_CARD_PEOPLE']); ?></caption>
                <thead><tr>
                    <th scope="col"><?php echo lg_h($txt['COL_USER']); ?></th>
                    <th scope="col" class="sm-hide"><?php echo lg_h($txt['COL_GROUPS']); ?></th>
                    <th scope="col"><?php echo lg_h($txt['COL_STATE']); ?></th>
                    <th scope="col"><?php echo lg_h($txt['COL_ACTIONS']); ?></th>
                </tr></thead>
                <tbody>
                <?php foreach ($people as $u) {
                    $id   = $u['id'];
                    $p    = $u['p'];
                    $exc  = (int) ($u['x']['exc_until'] ?? 0);
                    $next = (int) ($u['x']['setup_next'] ?? 0) === 1;
                    $more = [];
                    if ($u['ways'] > 0) {
                        $parts = [];
                        $nk = $u['kinds']['passkey'] ?? 0;
                        $na = $u['kinds']['totp'] ?? 0;
                        if ($nk > 0) {
                            $parts[] = sprintf($nk === 1 ? $txt['STATE_KEYS_1'] : $txt['STATE_KEYS'], $nk);
                        }
                        if ($na > 0) {
                            $parts[] = sprintf($na === 1 ? $txt['STATE_APPS_1'] : $txt['STATE_APPS'], $na);
                        }
                        $state  = implode(', ', $parts);
                        $cls    = 'is-ok';
                        $more[] = $u['codes'] > 0 ? sprintf($txt['STATE_CODES'], $u['codes']) : ['w', $txt['STATE_NO_CODES']];
                        $more[] = sprintf($txt['STATE_LAST'], $u['last'] > 0 ? lg_datetime($u['last']) : $txt['NEVER']);
                    } elseif ($p['level'] >= LG_LEVEL_REQUIRED) {
                        $state = $txt['STATE_MUST'];
                        $cls   = 'is-bad';
                    } elseif ($p['level'] === LG_LEVEL_GRACE) {
                        $state = $txt['STATE_GRACE'] . ' · ' . lg_grace_text($p);
                        $cls   = 'is-warn';
                    } elseif ($p['remind'] > 0) {
                        $state = lg_grace_text($p);
                        $cls   = 'is-warn';
                    } else {
                        $state = $p['level'] === LG_LEVEL_RECOMMEND ? $txt['STATE_RECOMMEND'] : $txt['STATE_NONE'];
                        $cls   = '';
                    }
                    $lk = (int) ($u['x']['locked_until'] ?? 0);
                    if ($lk > time()) {
                        $more[] = ['w', sprintf($txt['STATE_LOCKED'], lg_datetime($lk))];
                    }
                    if ($u['devs'] > 0) {
                        $more[] = sprintf($u['devs'] === 1 ? $txt['STATE_DEVS_1'] : $txt['STATE_DEVS'], $u['devs']);
                    }
                    if ($exc > time()) {
                        $more[] = ['w', sprintf($txt['STATE_EXC'], lg_date($exc - 1), (string) ($u['x']['exc_reason'] ?? ''))];
                    }
                    if ($next && $u['ways'] === 0) {
                        $more[] = ['w', $txt['STATE_NEXT']];
                    }
                    $mayAct = $isAdmin && $id !== $me; ?>
                    <tr<?php echo $u['active'] ? '' : ' class="lg-inactive"'; ?>>
                        <th scope="row" class="lg-namecell"><?php echo lg_h($u['name']); ?><?php echo $u['active'] ? '' : ' <span class="lg-small">(' . lg_h($txt['INACTIVE']) . ')</span>'; ?></th>
                        <td class="sm-hide" data-label="<?php echo lg_h($txt['COL_GROUPS']); ?>"><?php echo lg_h($u['groups']); ?></td>
                        <td data-label="<?php echo lg_h($txt['COL_STATE']); ?>" class="lg-state <?php echo $cls; ?>"><?php echo lg_h($state); ?>
                            <?php foreach ($more as $m) { ?><span class="lg-sub<?php echo is_array($m) ? ' is-warn' : ''; ?>"><?php echo lg_h(is_array($m) ? $m[1] : $m); ?></span><?php } ?></td>
                        <td data-label="<?php echo lg_h($txt['COL_ACTIONS']); ?>" class="lg-acts">
                        <?php if (!$isAdmin) { ?>–<?php } else { ?>
                            <?php if ($u['ways'] === 0) { ?>
                            <form method="post" action="<?php echo lg_h($toolUrl); ?>">
                                <input type="hidden" name="lg_do" value="<?php echo $next ? 'next_off' : 'next_on'; ?>"><input type="hidden" name="uid" value="<?php echo $id; ?>"><?php echo $back . $ftan; ?>
                                <button type="submit" class="button" aria-pressed="<?php echo $next ? 'true' : 'false'; ?>"
                                        aria-label="<?php echo lg_h(($next ? $txt['BTN_NEXT_OFF'] : $txt['BTN_NEXT_ON']) . ': ' . $u['name']); ?>"><?php echo lg_h($next ? $txt['BTN_NEXT_OFF'] : $txt['BTN_NEXT_ON']); ?></button>
                            </form>
                            <?php } ?>
                            <?php if ($mayAct && ($u['ways'] > 0 || $u['devs'] > 0)) { ?>
                            <form method="post" action="<?php echo lg_h($toolUrl); ?>">
                                <input type="hidden" name="lg_do" value="reset"><input type="hidden" name="uid" value="<?php echo $id; ?>"><?php echo $back . $ftan; ?>
                                <button type="submit" class="button lg-danger" data-lg-confirm="<?php echo lg_h(sprintf($txt['CONFIRM_RESET'], $u['name'])); ?>"
                                        aria-label="<?php echo lg_h($txt['BTN_RESET'] . ': ' . $u['name']); ?>"><i class="fa fa-undo" aria-hidden="true"></i> <?php echo lg_h($txt['BTN_RESET']); ?></button>
                            </form>
                            <?php } ?>
                            <?php if ($mayAct && $exc > time()) { ?>
                            <form method="post" action="<?php echo lg_h($toolUrl); ?>">
                                <input type="hidden" name="lg_do" value="exc_del"><input type="hidden" name="uid" value="<?php echo $id; ?>"><?php echo $back . $ftan; ?>
                                <button type="submit" class="button" aria-label="<?php echo lg_h($txt['BTN_EXC_DEL'] . ': ' . $u['name']); ?>"><?php echo lg_h($txt['BTN_EXC_DEL']); ?></button>
                            </form>
                            <?php } elseif ($mayAct) { ?>
                            <details class="lg-more">
                                <summary><?php echo lg_h($txt['BTN_EXC_OPEN']); ?><span class="lg-sr">: <?php echo lg_h($u['name']); ?></span></summary>
                                <form method="post" action="<?php echo lg_h($toolUrl); ?>" class="lg-exc">
                                    <input type="hidden" name="lg_do" value="exc_set"><input type="hidden" name="uid" value="<?php echo $id; ?>"><?php echo $back . $ftan; ?>
                                    <label for="lg-er-<?php echo $id; ?>"><?php echo lg_h($txt['PH_EXC_REASON']); ?></label>
                                    <input type="text" class="lg-f lg-f" id="lg-er-<?php echo $id; ?>" name="exc_reason" maxlength="255" required>
                                    <label for="lg-eu-<?php echo $id; ?>"><?php echo lg_h($txt['LBL_EXC_TO']); ?></label>
                                    <input type="date" class="lg-f lg-f" id="lg-eu-<?php echo $id; ?>" name="exc_until" required min="<?php echo lg_h(lg_day_str(time())); ?>">
                                    <button type="submit" class="button"><?php echo lg_h($txt['BTN_EXC_SET']); ?></button>
                                </form>
                            </details>
                            <?php } elseif ($id === $me) { ?>
                            <span class="lg-small"><?php echo lg_h($txt['EXC_NOT_SELF']); ?></span>
                            <?php } ?>
                        <?php } ?>
                        </td>
                    </tr>
                <?php } ?>
                </tbody>
            </table>
        </div>
    </div>
    <div class="cp-card-foot"><span class="lg-hint"><?php echo lg_h($txt['PEOPLE_TEXT']); ?></span></div>
</div>
