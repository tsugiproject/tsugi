<?php

use \Tsugi\Core\LTIX;
LTIX::getConnection();

// https://stackoverflow.com/questions/3133209/how-to-flush-output-after-each-echo-call
@ini_set('zlib.output_compression',0);
@ini_set('implicit_flush',1);
@ob_end_clean();
set_time_limit(0);

?>
<html>
<head>
<?php echo($OUTPUT->togglePreScript()); ?>
</head>
<body>
<h1>Blob Status</h1>
<p>Blobs are being stored
<?php
if ( ! isset($CFG->dataroot) || ! $CFG->dataroot ) {
    echo('in the database (should only be used for small sites)');
} else {
    echo(' on disk at ');
    echo(htmlentities($CFG->dataroot));
}
?>
</p>
<?php
$row = $PDOX->rowDie("SELECT COUNT(*) AS count FROM {$CFG->dbprefix}blob_file");
$file_count = $row ? $row['count'] : 0;

$row = $PDOX->rowDie("SELECT COUNT(*) AS count FROM {$CFG->dbprefix}blob_file WHERE context_id IS NULL");
$blob_no_context = $row ? $row['count'] : 0;

$row = $PDOX->rowDie("SELECT COUNT(*) AS count FROM {$CFG->dbprefix}blob_file WHERE link_id IS NULL");
$blob_no_link = $row ? $row['count'] : 0;

$row = $PDOX->rowDie("SELECT COUNT(DISTINCT(file_sha256)) AS count FROM {$CFG->dbprefix}blob_file WHERE path IS NOT NULL");
$blob_disk = $row ? $row['count'] : 0;

$row = $PDOX->rowDie("SELECT COUNT(*) AS count FROM {$CFG->dbprefix}blob_blob");
$blob_single = $row ? $row['count'] : 0;

$row = $PDOX->rowDie("SELECT count(BB.blob_id) AS count
    FROM {$CFG->dbprefix}blob_blob AS BB
    LEFT JOIN {$CFG->dbprefix}blob_file AS BF
        ON BB.blob_sha256 = BF.file_sha256 AND BB.blob_id = BF.blob_id
    WHERE BF.blob_id IS NULL");
$blob_wasted = $row ? $row['count'] : 0;

$row = $PDOX->rowDie("SELECT COUNT(*) AS count FROM {$CFG->dbprefix}blob_file
    WHERE contenttype = 'inode/directory' AND path IS NULL AND blob_id IS NULL");
$folder_count = $row ? $row['count'] : 0;

$row = $PDOX->rowDie(\Tsugi\Blob\Cleanup::unreferencedCountSql());
$blob_unreferenced = $row ? $row['count'] : 0;

$row = $PDOX->rowDie("SELECT COUNT(*) AS count FROM {$CFG->dbprefix}blob_file
    WHERE path IS NULL AND blob_id IS NULL
      AND (contenttype IS NULL OR contenttype <> 'inode/directory')");
$blob_multi = $row ? $row['count'] : 0;

// Pre-2018 installs kept file bytes in blob_file.content. A new install has no such column.
// migrate.php can drop the column after this check, so a failed count hides the line
// instead of killing the rest of the status page.
$blob_content_column = $PDOX->columnExists('content', "{$CFG->dbprefix}blob_file");
$blob_content = 0;
if ( $blob_content_column ) {
    $stmt = $PDOX->queryReturnError(
        "SELECT COUNT(*) AS count FROM {$CFG->dbprefix}blob_file WHERE content IS NOT NULL"
    );
    if ( is_object($stmt) && ! empty($stmt->success) ) {
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        $stmt->closeCursor();
        $blob_content = $row ? $row['count']+0 : 0;
    } else {
        $blob_content_column = false;
        if ( is_object($stmt) && method_exists($stmt, 'closeCursor') ) {
            $stmt->closeCursor();
        }
    }
}

$blob_reused = $file_count - ($blob_disk + $blob_single + $blob_multi + $folder_count) + $blob_wasted;
?>
<ul>
<li>Total blobs (<code>blob_file</code>) <?= $file_count ?></li>
<li>Reused blobs (<code>blob_file</code>) <?= $blob_reused ?></li>
<li>No context_id (<code>blob_file</code>) <?= $blob_no_context ?></li>
<li>No link_id (<code>blob_file</code>) <?= $blob_no_link ?></li>
<li>Blobs on disk (<code>dataroot</code>) <?= $blob_disk ?></li>
<li>Single instance blobs (<code>blob_blob</code>) <?= $blob_single ?></li>
<li>Unused blobs (<code>blob_blob</code>) <?= $blob_wasted ?></li>
<li>Files folder rows (<code>blob_file</code>, <code>inode/directory</code>) <?= $folder_count ?></li>
<li>Unreferenced blob_file rows <?= $blob_unreferenced ?></li>
<li>Legacy blobs (<code>blob_file</code>) <?= $blob_multi ?></li>
<?php if ( $blob_content_column ) { ?>
<li>blob_file.content exists: <?= $blob_content ?> non null rows<?php if ( $blob_content > 0 ) { ?> (run php migrate.php)<?php } ?></li>
<?php } ?>
</ul>
<?php
if ( isset($CFG->migrateblobs) && $CFG->migrateblobs ) {
    echo("<p>Blobs are being automatically migrated as they are used</p>\n");
}
?>
<p>Note that even when blobs are going to disk, the 12345 blobs will be
stored in <b>blob_blob</b> unless you override the <b>$CFG->testblobs</b> value.
</p>
</body>
</html>
