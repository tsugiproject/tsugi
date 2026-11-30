<?php

/**
 * Remove Files folder rows whose course or link is already gone.
 *
 * An inode/directory row has no bytes. It is unreferenced when its course
 * or its link no longer exists. It stays when both still exist, including a
 * course sitting in the trash.
 *
 * Usage (from tsugi/admin/blob-maint):
 *   php clean_unreferenced_folders.php           dry run
 *   php clean_unreferenced_folders.php remove    delete those blob_file rows
 */

use \Tsugi\Core\LTIX;
use \Tsugi\Util\U;
use \Tsugi\Blob\Cleanup;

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
    fwrite(STDERR, "Usage: php clean_unreferenced_folders.php [remove]\n");
    exit(1);
}

LTIX::getConnection();
$t0 = microtime(true);

if ( ! $apply ) {
    echo("This is a dry run, use 'php clean_unreferenced_folders.php remove' to actually remove the rows.\n");
} else {
    echo("This IS NOT A DRILL! Removing unreferenced folder rows.\n");
    sleep(5);
    echo("...\n");
    sleep(5);
}

$stmt = $PDOX->queryReturnError(Cleanup::unreferencedFolderSql());
if ( ! is_object($stmt) || ! $stmt->success ) {
    fwrite(STDERR, "Query failed\n");
    exit(1);
}

$found = 0;
$deleted = 0;
$failed = 0;

while ( $row = $stmt->fetch(\PDO::FETCH_ASSOC) ) {
    $found++;
    $file_id = (int) $row['file_id'];
    $name = isset($row['file_name']) && $row['file_name'] !== '' ? $row['file_name'] : '(no name)';
    $context_id = $row['context_id'] === null ? 'NULL' : (string) (int) $row['context_id'];
    $link_id = $row['link_id'] === null ? 'NULL' : (string) (int) $row['link_id'];
    echo("DELETE blob_file file_id={$file_id} name={$name} context_id={$context_id} link_id={$link_id}\n");
    if ( ! $apply ) {
        $deleted++;
        continue;
    }
    try {
        if ( ! Cleanup::deleteUnreferencedFolder($file_id) ) {
            $failed++;
            echo("FAIL file_id={$file_id}\n");
            continue;
        }
        $deleted++;
    } catch ( \Throwable $e ) {
        $failed++;
        echo("FAIL file_id={$file_id} ".$e->getMessage()."\n");
        error_log('clean_unreferenced_folders file_id='.$file_id.' '.$e->getMessage());
    }
}
$stmt->closeCursor();

$verb = $apply ? 'deleted' : 'would_delete';
echo("# unreferenced folders found={$found} {$verb}={$deleted} failed={$failed} elapsed=".
    sprintf('%.2fs', microtime(true) - $t0)."\n");
if ( $failed > 0 ) {
    exit(1);
}
