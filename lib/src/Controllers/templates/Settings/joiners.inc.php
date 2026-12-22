<?php
/**
 * Instructor join URL, PIN, expiry, and QR.
 *
 * Expected: $table_ok, $join_url, $pin, $expires_date, $expires_at,
 * $min_date, $max_date, $open, $save_url, $qr_js, $qr_lib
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
if ( ! isset($save_url) ) {
    $save_url = '';
}
?>
<p><?= htmlspecialchars(__('Students open this URL, log in, and enter the PIN. The PIN expires after at most one week. Extend it when you want joining to stay open.')) ?></p>
<?php if ( ! $table_ok ) { ?>
<p><?= htmlspecialchars(__('The join table is missing. Run Upgrade Database in the Administration console, then return here.')) ?></p>
<?php return; } ?>
<?php if ( ! $open ) { ?>
<p><strong><?= htmlspecialchars(__('This PIN has expired. Students cannot join until you extend it.')) ?></strong></p>
<?php } ?>
<div class="form-group" style="max-width:40em;">
    <label for="join_url"><?= htmlspecialchars(__('Join URL')) ?></label>
    <input type="text" class="form-control" id="join_url" readonly value="<?= htmlspecialchars($join_url, ENT_QUOTES, 'UTF-8') ?>" onclick="this.select();">
</div>
<div id="join-qr" style="margin: 12px 0 20px;"></div>
<div id="join-qr-overlay" role="dialog" aria-modal="true" aria-labelledby="join-qr-overlay-title" aria-hidden="true"
     style="display:none;position:fixed;inset:0;z-index:2000;background:#fff;align-items:center;justify-content:center;flex-direction:column;padding:24px;">
    <button type="button" id="join-qr-close" class="btn btn-default" style="position:absolute;top:16px;right:16px;"><?= htmlspecialchars(__('Close')) ?></button>
    <h2 id="join-qr-overlay-title" style="margin-top:0;"><?= htmlspecialchars(__('Scan to join')) ?></h2>
    <div id="join-qr-large"></div>
    <p style="margin:18px 0 0;font-size:2.4em;letter-spacing:0.12em;">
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
<?php if ( ! empty($qr_lib) && ! empty($qr_js) && $join_url !== '' ) { ?>
<script src="<?= htmlspecialchars($qr_lib) ?>"></script>
<script src="<?= htmlspecialchars($qr_js) ?>"></script>
<script>
tsugiShowJoinQr(<?= json_encode($join_url) ?>, <?= json_encode($pin) ?>);
</script>
<?php } ?>
