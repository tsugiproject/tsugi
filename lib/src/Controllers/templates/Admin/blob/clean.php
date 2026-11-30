<?php
use \Tsugi\Util\U;
use \Tsugi\Blob\Access;


use \Tsugi\Core\LTIX;
LTIX::getConnection();

// https://stackoverflow.com/questions/3133209/how-to-flush-output-after-each-echo-call
@ini_set('zlib.output_compression',0);
@ini_set('implicit_flush',1);
@ob_end_clean();
set_time_limit(0);

$OUTPUT->header();
?>
</head>
<body>
<h1>Blob cleanup</h1>
<p>This tool removes unused blobs from the <b>blob_blob</b> table and
unreferenced <code>blob_file</code> rows whose course or link is already gone.
A file in the Public Files folder is left in place.
</p>
<?php
if ( U::get($_POST,'migrate') ) {
    if ( ! \Tsugi\Controllers\Tool::checkCsrf() ) {
        echo("<p>Missing or invalid CSRF token</p>\n");
    } else {
        $start = time();
        $files = $PDOX->allRowsDie(\Tsugi\Blob\Cleanup::orphanBlobSql(100));

        echo("<pre>\n");
        foreach ( $files as $row ) {
            $blob_id = $row['blob_id'];
            $blob_sha256 = $row['blob_sha256'];
            if ( ! $blob_id ) continue;

            \Tsugi\Blob\Cleanup::deleteOrphanBlob($blob_id);

            $note = "Unreferenced blob removed blob_id=$blob_id sha=$blob_sha256";
            error_log($note);
            echo("$note\n");

            $delta = time() - $start;
            if ( $delta > 10 ) {
                echo("Migration stopped at 10 seconds ellapsed time\n");
                break;
            }
        }
        echo("</pre>\n");
    }
}

$row = $PDOX->rowDie(\Tsugi\Blob\Cleanup::orphanBlobCountSql());
$file_count = $row ? $row['count'] : 0;

?>
<p>Un-referenced blobs to delete: <?= $file_count ?></p>
<p>This screen deletes at most 100. To do more, from <code>admin/blob-maint</code>:</p>
<pre>
php clean_blob_blob.php
php clean_blob_blob.php remove
</pre>
<?php if ( $file_count > 0 ) { ?>
<p>
<form method="post">
<?= \Tsugi\Controllers\Tool::csrfField() ?>
<input type="submit" onclick="$('#myspinner').show();return true;" name="migrate" value="Delete Blobs"/>
<input type="submit" onclick="$('#myspinner').show();return true;" name="reset" value="Clear Results"/>
<img id="myspinner" src="<?= $OUTPUT->getSpinnerUrl() ?>" alt="" role="presentation" style="display:none">
</form>
</p>
<?php
}
?>
<hr>
<?php
if ( U::get($_POST,'unreferenced') ) {
    if ( ! \Tsugi\Controllers\Tool::checkCsrf() ) {
        echo("<p>Missing or invalid CSRF token</p>\n");
    } else {
        $start = time();
        $files = $PDOX->allRowsDie(\Tsugi\Blob\Cleanup::unreferencedSql(100));

        echo("<pre>\n");
        foreach ( $files as $row ) {
            $file_id = (int) $row['file_id'];
            if ( $file_id < 1 ) continue;
            $name = isset($row['file_name']) ? $row['file_name'] : '';

            if ( ! \Tsugi\Blob\Cleanup::deleteUnreferenced($file_id) ) {
                echo(htmlentities("FAIL file_id=$file_id")."\n");
            } else {
                $note = "Unreferenced blob_file removed file_id=$file_id name=$name";
                error_log($note);
                echo(htmlentities($note)."\n");
            }

            $delta = time() - $start;
            if ( $delta > 10 ) {
                echo("Stopped at 10 seconds ellapsed time\n");
                break;
            }
        }
        echo("</pre>\n");
    }
}

$row = $PDOX->rowDie(\Tsugi\Blob\Cleanup::unreferencedCountSql());
$unreferenced_count = $row ? $row['count'] : 0;
?>
<p>Unreferenced <code>blob_file</code> rows to delete: <?= (int) $unreferenced_count ?></p>
<p>
A row is unreferenced when its course or its link is already gone. A file in the Public
Files folder is kept. This does not delete <code>blob_blob</code> rows or disk files.
This screen deletes at most 100. To do more, from <code>admin/blob-maint</code>:
</p>
<pre>
php clean_unreferenced.php
php clean_unreferenced.php remove
</pre>
<?php if ( $unreferenced_count > 0 ) { ?>
<p>
<form method="post">
<?= \Tsugi\Controllers\Tool::csrfField() ?>
<input type="submit" onclick="$('#myspinner2').show();return true;" name="unreferenced" value="Delete unreferenced files"/>
<img id="myspinner2" src="<?= $OUTPUT->getSpinnerUrl() ?>" alt="" role="presentation" style="display:none">
</form>
</p>
<?php
}

if ( isset($CFG->dataroot) && U::strlen($CFG->dataroot) > 0 ) {
?>
<hr>
<p>
Files in <code>dataroot</code> with no <code>blob_file</code> row are not deleted by the buttons above.
That scan walks the disk and can take a long time. From <code>admin/blob-maint</code>, run <code>clean_blob_file.php</code> first, then:
</p>
<pre>
php clean_dataroot_blobs.php
php clean_dataroot_blobs.php remove
</pre>
<?php
}
