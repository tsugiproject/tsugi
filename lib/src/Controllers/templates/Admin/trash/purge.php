<?php

use Tsugi\Controllers\Tool;

$id = (int) $course['context_id'];
$title = isset($course['title']) && $course['title'] !== '' ? $course['title'] : '(no title)';

$OUTPUT->header();
$OUTPUT->bodyStart();
$OUTPUT->topNav();
$OUTPUT->flashMessages();
?>
<h1>Permanently delete course</h1>
<p>
  <a href="<?= $CFG->wwwroot ?>/admin/trash/" class="btn btn-default">Context Trash Can</a>
</p>
<p>
<strong><?= htmlentities($title) ?></strong>
(id <?= $id ?>) was deleted <?= htmlentities((string) $course['deleted_at']) ?>.
It has <?= (int) $course['members'] ?> members,
<?= (int) $course['files'] ?> files, and
<?= (int) $course['folders'] ?> folders.
</p>
<?php if ( $site_home ) { ?>
<p>The site home course cannot be permanently deleted. Restore it instead.</p>
<?php } else { ?>
<p>
This removes the course row, its files and folders, and its messages. Minted badges stay, with the course id cleared. This cannot be undone.
</p>
<form method="post">
<?= Tool::csrfField() ?>
<input type="hidden" name="context_id" value="<?= $id ?>">
<label for="confirm">Type <?= $id ?> to confirm</label><br>
<input type="text" id="confirm" name="confirm" value="" autocomplete="off" size="12">
<button type="submit" name="purge" value="1" class="btn btn-danger">Permanently delete</button>
</form>
<?php } ?>
<?php
$OUTPUT->footer();
