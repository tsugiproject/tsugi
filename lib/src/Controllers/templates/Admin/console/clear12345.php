<?php

use \Tsugi\Util\U;
use \Tsugi\Core\LTIX;
use \Tsugi\Services\Courses\CourseDelete;
LTIX::getConnection();

$key_sha256 = lti_sha256('12345');
$row = $PDOX->rowDie("SELECT key_id FROM
    {$CFG->dbprefix}lti_key
    WHERE key_sha256 = :KSH",
    array(':KSH' => $key_sha256)
);
if ( ! $row ) {
    die('Could not find key 12345');
}
$key_id = $row['key_id'];

$error = false;
$report = false;
if ( U::get($_GET,'delete') ) {
    try {
        $report = CourseDelete::purgeKey((int) $key_id, true);
    } catch ( \Throwable $e ) {
        $error = $e->getMessage();
    }
}

$OUTPUT->header();
$OUTPUT->bodyStart();
// No Nav - this is in a frame

if ( $error ) {
    echo("Not all records were deleted:<br/>\n");
    echo("<p>\n");
    echo(htmlentities($error));
    echo("</p>\n");
}

if ( is_array($report) ) {
    foreach ( $report['lines'] as $line ) {
        echo(htmlentities($line)."<br/>\n");
    }
    if ( $report['failed'] > 0 || $report['users_failed'] > 0 ) {
        echo("<p>Not everything was deleted. Run this again for what is left.</p>\n");
    }
}

echo("Scanning for courses and users on key 12345...<br/>\n");
echo("Each course is removed on its own, including its files, and then the next course. Users on this key are removed after those courses.<br/>\n");

$row = $PDOX->rowDie("SELECT count(*) AS count FROM
    {$CFG->dbprefix}blob_file AS B
    JOIN {$CFG->dbprefix}lti_context AS C ON B.context_id = C.context_id
    WHERE C.key_id = :KID",
    array(':KID' => $key_id)
);

$blob_count = 0;
if ( $row ) {
    $blob_count = $row['count']+0;
}
$row = $PDOX->rowDie("SELECT count(*) AS count FROM
    {$CFG->dbprefix}lti_context
    WHERE key_id = :KID",
    array(':KID' => $key_id)
);

$context_count = 0;
if ( $row ) {
    $context_count = $row['count']+0;
}

$row = $PDOX->rowDie("SELECT count(*) AS count FROM
    {$CFG->dbprefix}lti_user
    WHERE key_id = :KID",
    array(':KID' => $key_id)
);

$user_count = 0;
if ( $row ) {
    $user_count = $row['count']+0;
}

echo("<p>Context=$context_count user=$user_count file=$blob_count</p>\n");

if ( $context_count > 0 || $user_count > 0 ) {
?>
<p>
<form method="get">
<input type="submit" onclick="$('#myspinner').show();return true;" name="delete" value="Delete Courses and Users"/>
<img id="myspinner" src="<?= $OUTPUT->getSpinnerUrl() ?>" alt="" role="presentation" style="display:none">
</form>
</p>
<?php
} else {
    echo("<p>No courses or users to delete</p>\n");
}
$OUTPUT->footer();
