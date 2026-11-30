<?php
use \Tsugi\Util\U;
use \Tsugi\Blob\BlobUtil;


$todisk = isset($CFG->dataroot) && U::strlen($CFG->dataroot) > 0;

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
<h1>Blob Migration</h1>
<?php if ( $todisk ) { ?>
<p>Blobs are being stored at <?= htmlentities($CFG->dataroot) ?>.
</p>
<p>This tool migrates blobs from the blob_file (multi-instance) and/or
blob_blob (single-instance) tables to disk.
Files for a test key, <code>12345</code> unless <code>$CFG->testblobs</code> says otherwise, stay in <code>blob_blob</code>.
</p>
<?php } else { ?>
<p>This tool migrates blobs from the blob_file table (multi-instance) to the
blob_blob table (single-instance).
</p>
<?php } ?>
<?php
// Folders are inode/directory rows with no bytes. Leave them alone.
$not_folder = "(BF.contenttype IS NULL OR BF.contenttype <> 'inode/directory')";
$where = "BF.path IS NULL AND BF.blob_id IS NULL AND $not_folder"; // Leave disk blobs alone
if ( $todisk ) $where = "BF.path IS NULL AND $not_folder AND ".BlobUtil::testKeyExcludeSql('K.key_key');
$from = "{$CFG->dbprefix}blob_file AS BF
    LEFT JOIN {$CFG->dbprefix}lti_context AS C ON C.context_id = BF.context_id
    LEFT JOIN {$CFG->dbprefix}lti_key AS K ON K.key_id = C.key_id";

if ( U::get($_POST,'migrate') ) {
    if ( ! \Tsugi\Controllers\Tool::checkCsrf() ) {
        echo("<p>Missing or invalid CSRF token</p>\n");
    } else {
        $start = time();
        $files = $PDOX->allRowsDie("SELECT BF.file_id, BF.context_id FROM $from WHERE $where LIMIT 100");
        echo("<pre>\n");
        foreach ( $files as $row ) {
            $id = $row['file_id'];
            $context_id = $row['context_id'];
            if ( ! $id ) continue;
            $key = BlobUtil::contextLaunchKey($context_id);
            if ( $todisk && BlobUtil::isTestKey($key) ) {
                echo("File stays in blob_blob file_id=$id key=".htmlentities((string) $key)."\n");
                continue;
            }
            $retval = BlobUtil::migrate($id, false);
            if ( is_string($retval) ) {
                echo("Could not Migrate file_id=$id ".htmlentities($retval)."\n");
                break;
            }
            if ( $retval == true ) {
                echo("File migrated file_id=$id\n");
                error_log("File migrated file_id=$id");
            } else {
                echo("File did not migrate file_id=$id\n");
                error_log("File did not migrate file_id=$id");
            }
            $delta = time() - $start;
            if ( $delta > 10 ) {
                echo("Migration stopped at 10 seconds ellapsed time\n");
                break;
            }
        }
        echo("</pre>\n");
    }
}

$row = $PDOX->rowDie("SELECT count(BF.file_id) AS count FROM $from WHERE $where");
$file_count = $row ? $row['count'] : 0;

?>
<p>Blobs to migrate: <?= $file_count ?></p>
</p>
<?php if ( $file_count > 0 ) { ?>
<p>
<form method="post">
<?= \Tsugi\Controllers\Tool::csrfField() ?>
<input type="submit" onclick="$('#myspinner').show();return true;" name="migrate" value="Migrate Blobs"/>
<input type="submit" onclick="$('#myspinner').show();return true;" name="reset" value="Clear Results"/>
<img id="myspinner" src="<?= $OUTPUT->getSpinnerUrl() ?>" alt="" role="presentation" style="display:none">
</form>
</p>
<?php
}

if ( ! U::get($_POST,'migrate') && $file_count > 100 ) {
?>
<p>
Migrating a large number of blobs is a resource intensive task
so we only do a limited number of migrations each time this tool
is executed.  If you want to migrate a large number of files
all at once, you can log into the server
and do the following:
<pre>
cd tsugi/admin/blob-maint
php migrate.php
</pre>
This <b>migrate.php</b> tool has a dry run mode and must be
run under the same account (UID) as the web server process so
that the web server can read and write the
resulting files.
</p>
<?php
}

$OUTPUT->footer();
