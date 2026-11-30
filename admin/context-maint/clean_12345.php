<?php

/**
 * Permanently delete every course on the 12345 tenant key.
 *
 * One course at a time, through CourseDelete::purgeKey(). That removes the
 * course's blob_file rows and exclusive blob bytes before the course row
 * goes, then starts the next course. Users on the key are removed after
 * the courses. The 12345 key itself stays. The site home course is skipped,
 * and users stay when a course is still on the key.
 *
 * Usage (from tsugi/admin/context-maint):
 *   php clean_12345.php            dry run
 *   php clean_12345.php remove     purge every course on the key
 */

use \Tsugi\Core\LTIX;
use \Tsugi\Services\Courses\CourseDelete;
use \Tsugi\Util\U;

require_once __DIR__ . '/../../config.php';

if ( ! U::isCli() ) {
    die("Must be command line\n");
}

$apply = false;
foreach ( array_slice($argv, 1) as $arg ) {
    if ( $arg === 'remove' ) {
        $apply = true;
        continue;
    }
    fwrite(STDERR, "Unknown argument: {$arg}\n");
    fwrite(STDERR, "Usage: php clean_12345.php [remove]\n");
    fwrite(STDERR, "  Without remove, this is a dry run.\n");
    exit(1);
}

LTIX::getConnection();
$p = $CFG->dbprefix;

try {
    $key = $PDOX->rowThrow(
        "SELECT key_id FROM {$p}lti_key WHERE key_sha256 = :KSH",
        array(':KSH' => lti_sha256('12345'))
    );
} catch ( \Throwable $e ) {
    fwrite(STDERR, "Query failed: ".$e->getMessage()."\n");
    exit(1);
}
if ( ! is_array($key) ) {
    fwrite(STDERR, "Could not find key 12345\n");
    exit(1);
}

if ( ! $apply ) {
    echo("This is a dry run, use 'php clean_12345.php remove' to actually remove the courses.\n");
} else {
    echo("This IS NOT A DRILL! Purging every course on tenant 12345, one course at a time.\n");
    sleep(5);
    echo("...\n");
    sleep(5);
}

$t0 = microtime(true);
try {
    $report = CourseDelete::purgeKey((int) $key['key_id'], $apply);
} catch ( \Throwable $e ) {
    fwrite(STDERR, "Query failed: ".$e->getMessage()."\n");
    exit(1);
}

foreach ( $report['lines'] as $line ) {
    echo($line."\n");
}
$verb = $apply ? 'purged' : 'would_purge';
$userVerb = $apply ? 'users_deleted' : 'would_delete_users';
echo("# courses found={$report['found']} skip_site_home={$report['skipped_home']} {$verb}={$report['purged']} failed={$report['failed']} ".
    "users found={$report['users_found']} {$userVerb}={$report['users_deleted']} users_failed={$report['users_failed']} elapsed=".
    sprintf('%.2fs', microtime(true) - $t0)."\n");
if ( $report['failed'] > 0 || $report['users_failed'] > 0 ) {
    exit(1);
}
