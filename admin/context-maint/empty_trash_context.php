<?php

/**
 * Permanently delete courses that have been in the trash longer than N days.
 *
 * The site home course is skipped. Without "remove" this only prints the rows.
 *
 * Usage (from tsugi/admin/context-maint):
 *   php empty_trash_context.php              dry run, 90 days
 *   php empty_trash_context.php 30           dry run, 30 days
 *   php empty_trash_context.php remove       purge courses in the trash for 90 days
 *   php empty_trash_context.php 30 remove    purge courses in the trash for 30 days
 */

use \Tsugi\Core\LTIX;
use \Tsugi\Services\Courses\CourseDelete;
use \Tsugi\Util\U;

require_once __DIR__ . '/../../config.php';

if ( ! U::isCli() ) {
    die("Must be command line\n");
}

$days = 90;
$apply = false;
foreach ( array_slice($argv, 1) as $arg ) {
    if ( $arg === 'remove' ) {
        $apply = true;
        continue;
    }
    if ( preg_match('/^[0-9]+$/', $arg) === 1 ) {
        $days = (int) $arg;
        continue;
    }
    fwrite(STDERR, "Unknown argument: {$arg}\n");
    fwrite(STDERR, "Usage: php empty_trash_context.php [days] [remove]\n");
    fwrite(STDERR, "  days defaults to 90. Without remove, this is a dry run.\n");
    exit(1);
}
if ( $days < 1 ) {
    fwrite(STDERR, "days must be at least 1\n");
    exit(1);
}

LTIX::getConnection();
$t0 = microtime(true);
$p = $CFG->dbprefix;

if ( ! $apply ) {
    echo("This is a dry run, use 'php empty_trash_context.php {$days} remove' to actually remove the courses.\n");
} else {
    echo("This IS NOT A DRILL! Purging courses in the trash for {$days} days or more.\n");
    sleep(5);
    echo("...\n");
    sleep(5);
}

$sql = "SELECT context_id, title, context_key, deleted_at
    FROM {$p}lti_context
    WHERE deleted = 1
      AND deleted_at IS NOT NULL
      AND deleted_at < DATE_SUB(NOW(), INTERVAL {$days} DAY)
    ORDER BY deleted_at, context_id";
$stmt = $PDOX->queryReturnError($sql);
if ( $stmt === false ) {
    die("Query failed\n");
}

$checked = 0;
$skipped_home = 0;
$purged = 0;
$failed = 0;

while ( $row = $stmt->fetch(\PDO::FETCH_ASSOC) ) {
    $checked++;
    $context_id = (int) $row['context_id'];
    $title = isset($row['title']) && $row['title'] !== '' ? $row['title'] : '(no title)';
    $when = (string) $row['deleted_at'];
    if ( CourseDelete::isSiteHomeKey(isset($row['context_key']) ? $row['context_key'] : '') ) {
        $skipped_home++;
        echo("SKIP site home context_id={$context_id} deleted_at={$when} title={$title}\n");
        continue;
    }
    if ( ! $apply ) {
        echo("PURGE context_id={$context_id} deleted_at={$when} title={$title}\n");
        $purged++;
        continue;
    }

    $still = $PDOX->rowDie(
        "SELECT context_id FROM {$p}lti_context
         WHERE context_id = :CID AND deleted = 1
           AND deleted_at IS NOT NULL
           AND deleted_at < DATE_SUB(NOW(), INTERVAL {$days} DAY)",
        array(':CID' => $context_id)
    );
    if ( ! is_array($still) ) {
        echo("SKIP no longer eligible context_id={$context_id} title={$title}\n");
        continue;
    }
    try {
        CourseDelete::purge($context_id, $days);
        $purged++;
        echo("PURGE context_id={$context_id} deleted_at={$when} title={$title}\n");
    } catch ( \InvalidArgumentException $e ) {
        if ( $e->getMessage() === 'Course is not old enough to purge.' ) {
            echo("SKIP no longer eligible context_id={$context_id} title={$title}\n");
            continue;
        }
        $failed++;
        echo("FAIL context_id={$context_id} title={$title} ".$e->getMessage()."\n");
        error_log('empty_trash_context context_id='.$context_id.' '.$e->getMessage());
    } catch ( \Throwable $e ) {
        $failed++;
        echo("FAIL context_id={$context_id} title={$title} ".$e->getMessage()."\n");
        error_log('empty_trash_context context_id='.$context_id.' '.$e->getMessage());
    }
}
$stmt->closeCursor();

$verb = $apply ? 'purged' : 'would_purge';
echo("# courses older_than_{$days}d={$checked} skip_site_home={$skipped_home} {$verb}={$purged} failed={$failed} elapsed=".
    sprintf('%.2fs', microtime(true) - $t0)."\n");
