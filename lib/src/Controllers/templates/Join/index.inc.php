<?php
/**
 * Student join form. Login already happened.
 *
 * Expected: $token, $course_title, $need_token, $open, $action
 */
if ( ! isset($token) ) {
    $token = '';
}
if ( ! isset($course_title) || ! is_string($course_title) ) {
    $course_title = '';
}
if ( ! isset($need_token) ) {
    $need_token = true;
}
if ( ! isset($open) ) {
    $open = true;
}
if ( ! isset($action) ) {
    $action = '';
}
?>
<main class="container" id="main-content">
<h1><?= htmlspecialchars(__('Join a course')) ?></h1>
<?php if ( ! $open ) { ?>
<p><?= htmlspecialchars(__('This join PIN has expired. Ask the instructor to extend it.')) ?></p>
<?php } else if ( $course_title !== '' ) { ?>
<p><?= htmlspecialchars(sprintf(__('Enter the PIN for %s.'), $course_title)) ?></p>
<?php } else { ?>
<p><?= htmlspecialchars(__('Paste the join URL from your instructor, then enter the PIN.')) ?></p>
<?php } ?>
<?php if ( $open ) { ?>
<form method="post" action="<?= htmlspecialchars($action) ?>" style="max-width:32em;">
    <?= \Tsugi\Controllers\Join::csrfField() ?>
    <?php if ( $need_token ) { ?>
    <div class="form-group">
        <label for="join_url"><?= htmlspecialchars(__('Join URL or code')) ?></label>
        <input type="text" class="form-control" id="join_url" name="join_url" required autocomplete="off">
    </div>
    <?php } ?>
    <div class="form-group">
        <label for="pin"><?= htmlspecialchars(__('PIN')) ?></label>
        <input type="text" class="form-control" id="pin" name="pin" required autocomplete="one-time-code" inputmode="text" maxlength="16">
    </div>
    <p>
        <button type="submit" class="btn btn-primary"><?= htmlspecialchars(__('Join')) ?></button>
    </p>
</form>
<?php } ?>
</main>
