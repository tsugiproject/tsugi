<?php

use Tsugi\Controllers\Tool;

$OUTPUT->header();
$OUTPUT->bodyStart();
$OUTPUT->topNav();
$OUTPUT->flashMessages();
?>
<h1>Context Trash Can</h1>
<p>
  <a href="<?= $CFG->wwwroot ?>/admin/" class="btn btn-default">Admin</a>
</p>
<p>
Soft-deleted courses stay here with their files and folders. Restore puts a course back on the normal lists. Permanent delete removes the course row, its files, and its messages.
</p>
<p>
Courses that have been here for a while can be removed from the server:
</p>
<pre>
cd admin/context-maint
php empty_trash_context.php
php empty_trash_context.php 90 remove
</pre>
<p>
The first command is a dry run. The age defaults to 90 days.
</p>
<?php if ( count($rows) < 1 ) { ?>
<p>The trash is empty.</p>
<?php } else { ?>
<table class="table table-striped table-bordered">
<thead>
<tr>
<th>Id</th>
<th>Title</th>
<th>Key</th>
<th>Members</th>
<th>Files</th>
<th>Folders</th>
<th>Deleted</th>
<th></th>
</tr>
</thead>
<tbody>
<?php foreach ( $rows as $row ) {
    $id = (int) $row['context_id'];
    $title = isset($row['title']) && $row['title'] !== '' ? $row['title'] : '(no title)';
?>
<tr>
<td><?= $id ?></td>
<td><?= htmlentities($title) ?></td>
<td><?= (int) $row['key_id'] ?></td>
<td><?= (int) $row['members'] ?></td>
<td><?= (int) $row['files'] ?></td>
<td><?= (int) $row['folders'] ?></td>
<td><?= htmlentities((string) $row['deleted_at']) ?></td>
<td>
<form method="post" style="display:inline">
<?= Tool::csrfField() ?>
<input type="hidden" name="context_id" value="<?= $id ?>">
<button type="submit" name="restore" value="1" class="btn btn-xs btn-default">Restore</button>
</form>
<a class="btn btn-xs btn-danger" href="purge?context_id=<?= $id ?>">Purge</a>
</td>
</tr>
<?php } ?>
</tbody>
</table>
<?php } ?>
<?php
$OUTPUT->footer();
