<?php
/**
 * Instructor join URL, PIN, expiry, and QR.
 *
 * Expected: $table_ok, $join_url, $pin, $course_title, $expires_date, $expires_at,
 * $min_date, $max_date, $open, $enabled, $unexpired, $save_url, $qr_js, $qr_lib
 */
if ( ! isset($table_ok) ) {
    $table_ok = false;
}
if ( ! isset($join_url) ) {
    $join_url = '';
}
if ( ! isset($pin) ) {
    $pin = '';
}
if ( ! isset($course_title) || ! is_string($course_title) ) {
    $course_title = '';
}
if ( ! isset($expires_date) ) {
    $expires_date = '';
}
if ( ! isset($expires_at) ) {
    $expires_at = '';
}
if ( ! isset($min_date) ) {
    $min_date = '';
}
if ( ! isset($max_date) ) {
    $max_date = '';
}
if ( ! isset($open) ) {
    $open = false;
}
if ( ! isset($enabled) ) {
    $enabled = false;
}
if ( ! isset($unexpired) ) {
    $unexpired = false;
}
if ( ! isset($save_url) ) {
    $save_url = '';
}
?>
<p><?= htmlspecialchars(__('Students open this URL, log in, and enter the PIN. The PIN expires after at most one week. Turn joining off to stop new students immediately, then turn it back on.')) ?></p>
<?php if ( ! $table_ok ) { ?>
<p><?= htmlspecialchars(__('The join table is missing. Run Upgrade Database in the Administration console, then return here.')) ?></p>
<?php return; } ?>
<?php if ( $open ) { ?>
<p><strong><?= htmlspecialchars(__('Joining is on.')) ?></strong></p>
<?php } else if ( ! $unexpired ) { ?>
<p><strong><?= htmlspecialchars(__('This PIN has expired. Save or extend it before students can join.')) ?></strong></p>
<?php } else { ?>
<p><strong><?= htmlspecialchars(__('Joining is off. Students cannot join until you turn it on.')) ?></strong></p>
<?php } ?>
<div class="form-group" style="max-width:40em;">
    <label for="join_url"><?= htmlspecialchars(__('Join URL')) ?></label>
    <input type="text" class="form-control" id="join_url" readonly value="<?= htmlspecialchars($join_url, ENT_QUOTES, 'UTF-8') ?>" onclick="this.select();">
</div>
<div id="join-qr" style="margin: 12px 0 20px;"></div>
<style>
#join-qr-overlay {
    display: none;
    position: fixed;
    inset: 0;
    z-index: 2000;
    background: #fff;
    flex-direction: column;
    align-items: center;
    justify-content: space-between;
    padding: 28px 24px 36px;
    box-sizing: border-box;
}
#join-qr-top {
    max-width: 92vw;
    margin: 28px 0 0;
    text-align: center;
}
#join-qr-course-title {
    margin: 0 0 10px;
    font-size: 2em;
    text-align: center;
}
#join-qr-url {
    margin: 0;
    font-size: 1.2em;
    text-align: center;
    word-break: break-all;
}
#join-qr-large img {
    image-rendering: pixelated;
    width: min(62vmin, 62vw);
    height: auto;
}
#join-qr-pin-line {
    margin: 0;
    font-size: 2.6em;
    letter-spacing: 0.12em;
}
@media print {
    body.join-qr-open * {
        visibility: hidden !important;
    }
    body.join-qr-open #join-qr-course-title,
    body.join-qr-open #join-qr-large,
    body.join-qr-open #join-qr-large img {
        visibility: visible !important;
    }
    body.join-qr-open #join-qr-overlay {
        display: block !important;
        position: static !important;
        background: #fff !important;
        padding: 0 !important;
    }
    body.join-qr-open #join-qr-course-title {
        position: fixed;
        top: 0.45in;
        left: 0.4in;
        right: 0.4in;
        margin: 0;
        text-align: center;
        font-size: 22pt;
    }
    body.join-qr-open #join-qr-large {
        position: fixed;
        inset: 0;
        display: flex;
        align-items: center;
        justify-content: center;
        padding-top: 0.6in;
    }
    body.join-qr-open #join-qr-large img {
        width: 82vmin !important;
        max-width: 100% !important;
        height: auto !important;
    }
}
</style>
<div id="join-qr-overlay" role="dialog" aria-modal="true" aria-labelledby="join-qr-course-title" aria-hidden="true">
    <button type="button" id="join-qr-close" class="btn btn-default" style="position:absolute;top:16px;right:16px;"><?= htmlspecialchars(__('Close')) ?></button>
    <div id="join-qr-top">
        <h2 id="join-qr-course-title"><?= htmlspecialchars($course_title !== '' ? $course_title : __('Scan to join')) ?></h2>
        <p id="join-qr-url"></p>
    </div>
    <div id="join-qr-large"></div>
    <p id="join-qr-pin-line">
        <?= htmlspecialchars(__('PIN')) ?>:
        <strong id="join-qr-pin"></strong>
    </p>
</div>
<form method="post" action="<?= htmlspecialchars($save_url) ?>" style="max-width:24em;">
    <?= \Tsugi\Controllers\Settings::csrfField() ?>
    <input type="hidden" name="join_action" value="save">
    <div class="form-group">
        <label for="pin"><?= htmlspecialchars(__('PIN')) ?></label>
        <input type="text" class="form-control" id="pin" name="pin" required maxlength="16" value="<?= htmlspecialchars($pin, ENT_QUOTES, 'UTF-8') ?>" autocomplete="off">
        <p class="help-block"><?= htmlspecialchars(__('4 to 16 letters or digits. Read this to the class.')) ?></p>
    </div>
    <div class="form-group">
        <label for="expires_date"><?= htmlspecialchars(__('Expiration date')) ?></label>
        <input type="date" class="form-control" id="expires_date" name="expires_date" required
            min="<?= htmlspecialchars($min_date, ENT_QUOTES, 'UTF-8') ?>"
            max="<?= htmlspecialchars($max_date, ENT_QUOTES, 'UTF-8') ?>"
            value="<?= htmlspecialchars($expires_date, ENT_QUOTES, 'UTF-8') ?>">
        <p class="help-block"><?= htmlspecialchars(__('Cannot be more than 7 days from now.')) ?>
        <?php if ( $expires_at !== '' ) { ?>
            <?= htmlspecialchars(sprintf(__('Currently expires %s.'), $expires_at)) ?>
        <?php } ?>
        </p>
    </div>
    <p>
        <button type="submit" class="btn btn-primary"><?= htmlspecialchars(__('Save')) ?></button>
    </p>
</form>
<form method="post" action="<?= htmlspecialchars($save_url) ?>">
    <?= \Tsugi\Controllers\Settings::csrfField() ?>
    <input type="hidden" name="join_action" value="extend">
    <p>
        <button type="submit" class="btn btn-default"><?= htmlspecialchars(__('Extend one week')) ?></button>
    </p>
</form>
<?php if ( $open ) { ?>
<form method="post" action="<?= htmlspecialchars($save_url) ?>">
    <?= \Tsugi\Controllers\Settings::csrfField() ?>
    <input type="hidden" name="join_action" value="close">
    <p>
        <button type="submit" class="btn btn-default"><?= htmlspecialchars(__('Turn off joining')) ?></button>
    </p>
</form>
<?php } else if ( $unexpired ) { ?>
<form method="post" action="<?= htmlspecialchars($save_url) ?>">
    <?= \Tsugi\Controllers\Settings::csrfField() ?>
    <input type="hidden" name="join_action" value="open">
    <p>
        <button type="submit" class="btn btn-primary"><?= htmlspecialchars(__('Turn on joining')) ?></button>
    </p>
</form>
<?php } ?>
<?php if ( ! empty($qr_lib) && ! empty($qr_js) && $join_url !== '' ) { ?>
<script src="<?= htmlspecialchars($qr_lib) ?>"></script>
<script src="<?= htmlspecialchars($qr_js) ?>"></script>
<script>
tsugiShowJoinQr(<?= json_encode($join_url) ?>, <?= json_encode($pin) ?>);
</script>
<?php } ?>
