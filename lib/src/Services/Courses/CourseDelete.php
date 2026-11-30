<?php

namespace Tsugi\Services\Courses;

use Tsugi\Blob\BlobUtil;
use Tsugi\Blob\Cleanup;
use Tsugi\Core\LTIX;
use Tsugi\Services\Cartridge\Wipe;

/**
 * Soft-delete a course, or permanently remove one.
 *
 * delete() only sets lti_context.deleted and deleted_at. It does not remove
 * blob_file rows, lti_message rows, or badge rows.
 *
 * restore() clears that flag. The admin Context Trash Can screen calls it.
 *
 * purge() is the admin hard delete. Child tables with ON DELETE CASCADE go
 * away with the context row. blob_file is ON DELETE SET NULL, so file bytes
 * are removed first. lti_message has no foreign key on link_id, so those
 * rows are deleted first. Minted badges have no foreign key: context_id is
 * set to NULL and the denormalized row stays. Until that purge, badge reads
 * join lti_context and do not filter deleted. Disk files for this course are
 * removed after the commit when no other blob_file row uses that hash.
 * Purge does not leave them for a maintenance script. Unused blob_blob rows
 * are removed after the commit, and only when no blob_file still uses that
 * blob_id.
 */
class CourseDelete {

    /**
     * Hide a course. Sets deleted and deleted_at together.
     *
     * Does not delete files, lti_message rows, or badges.
     *
     * @param int $context_id
     * @return void
     */
    public static function delete($context_id) {
        global $CFG, $PDOX;

        $context_id = (int) $context_id;
        if ( $context_id < 1 ) {
            throw new \InvalidArgumentException('A course is required.');
        }
        LTIX::getConnection();
        if ( ! isset($PDOX) || ! is_object($PDOX) ) {
            throw new \RuntimeException('Database is not available.');
        }

        $row = $PDOX->rowDie(
            "SELECT context_id, deleted FROM {$CFG->dbprefix}lti_context WHERE context_id = :CID",
            array(':CID' => $context_id)
        );
        if ( ! is_array($row) ) {
            throw new \InvalidArgumentException('Course not found.');
        }
        if ( (int) ($row['deleted'] ?? 0) === 1 ) {
            return;
        }

        $stmt = $PDOX->queryReturnError(
            "UPDATE {$CFG->dbprefix}lti_context
             SET deleted = 1, deleted_at = NOW(), updated_at = NOW()
             WHERE context_id = :CID AND (deleted IS NULL OR deleted = 0)",
            array(':CID' => $context_id)
        );
        if ( ! $stmt->success ) {
            $detail = isset($stmt->errorImplode) ? (string) $stmt->errorImplode : 'delete failed';
            throw new \RuntimeException('Could not delete course: '.$detail);
        }
        $stmt->closeCursor();

        $left = $PDOX->rowDie(
            "SELECT deleted, deleted_at FROM {$CFG->dbprefix}lti_context WHERE context_id = :CID",
            array(':CID' => $context_id)
        );
        if ( ! is_array($left) || (int) ($left['deleted'] ?? 0) !== 1 || empty($left['deleted_at']) ) {
            throw new \RuntimeException('Course was not marked deleted.');
        }
    }

    /**
     * True for the Google site-login course. That course is not purged.
     *
     * @param mixed $context_key
     * @return bool
     */
    public static function isSiteHomeKey($context_key) {
        global $CFG;
        if ( ! is_string($context_key) || $context_key === '' ) {
            return false;
        }
        if ( ! is_object($CFG) || ! method_exists($CFG, 'hasSiteContextTitle') || ! $CFG->hasSiteContextTitle() ) {
            return false;
        }
        $title = isset($CFG->context_title) ? trim((string) $CFG->context_title) : '';
        if ( $title === '' ) {
            return false;
        }
        $expected = 'course:'.md5($title);
        if ( strlen($context_key) !== strlen($expected) ) {
            return false;
        }
        return hash_equals($expected, $context_key);
    }

    /**
     * Put a soft-deleted course back on the normal lists.
     *
     * @param int $context_id
     * @return void
     */
    public static function restore($context_id) {
        global $CFG, $PDOX;

        $context_id = (int) $context_id;
        if ( $context_id < 1 ) {
            throw new \InvalidArgumentException('A course is required.');
        }
        LTIX::getConnection();
        if ( ! isset($PDOX) || ! is_object($PDOX) ) {
            throw new \RuntimeException('Database is not available.');
        }

        if ( ! $PDOX->beginTransaction() ) {
            throw new \RuntimeException('Could not lock the course.');
        }
        try {
            $row = $PDOX->rowDie(
                "SELECT context_id, deleted FROM {$CFG->dbprefix}lti_context
                 WHERE context_id = :CID".self::rowLock(),
                array(':CID' => $context_id)
            );
            if ( ! is_array($row) ) {
                throw new \InvalidArgumentException('Course not found.');
            }
            if ( (int) ($row['deleted'] ?? 0) !== 1 ) {
                throw new \InvalidArgumentException('Course is not in the trash.');
            }

            $stmt = $PDOX->queryReturnError(
                "UPDATE {$CFG->dbprefix}lti_context
                 SET deleted = 0, deleted_at = NULL, updated_at = NOW()
                 WHERE context_id = :CID AND deleted = 1",
                array(':CID' => $context_id)
            );
            if ( ! $stmt->success ) {
                $detail = isset($stmt->errorImplode) ? (string) $stmt->errorImplode : 'restore failed';
                throw new \RuntimeException('Could not restore course: '.$detail);
            }
            $stmt->closeCursor();

            $left = $PDOX->rowDie(
                "SELECT deleted, deleted_at FROM {$CFG->dbprefix}lti_context WHERE context_id = :CID",
                array(':CID' => $context_id)
            );
            if ( ! is_array($left) || (int) ($left['deleted'] ?? 0) !== 0 || ! empty($left['deleted_at']) ) {
                throw new \RuntimeException('Course was not restored.');
            }
            $PDOX->commit();
        } catch ( \Throwable $e ) {
            if ( $PDOX->inTransaction() ) {
                $PDOX->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Permanently remove a course, including files and lti_message rows.
     *
     * The course must still be in the trash, and it cannot be the site home.
     * The row stays locked until the database rows are gone, so a restore
     * cannot land in between. Disk files are removed after the commit when
     * no remaining blob_file row uses that hash. Unused blob_blob rows are
     * removed after the commit.
     *
     * $min_days, when set, requires deleted_at to be at least that many days
     * ago. The check runs while the course row is locked.
     *
     * Settings delete does not call this. The admin Context Trash Can screen does.
     *
     * @param int $context_id
     * @param int|null $min_days
     * @return void
     */
    public static function purge($context_id, $min_days = null) {
        global $CFG, $PDOX;

        $context_id = (int) $context_id;
        if ( $context_id < 1 ) {
            throw new \InvalidArgumentException('A course is required.');
        }
        LTIX::getConnection();
        if ( ! isset($PDOX) || ! is_object($PDOX) ) {
            throw new \RuntimeException('Database is not available.');
        }

        self::prepareBadges();

        $after = array('blobs' => array(), 'disk' => array());
        if ( ! $PDOX->beginTransaction() ) {
            throw new \RuntimeException('Could not lock the course.');
        }
        try {
            $row = $PDOX->rowDie(
                "SELECT context_id, context_key, deleted FROM {$CFG->dbprefix}lti_context
                 WHERE context_id = :CID".self::rowLock(),
                array(':CID' => $context_id)
            );
            if ( ! is_array($row) ) {
                throw new \InvalidArgumentException('Course not found.');
            }
            if ( (int) ($row['deleted'] ?? 0) !== 1 ) {
                throw new \InvalidArgumentException('Course is not in the trash.');
            }
            if ( self::isSiteHomeKey(isset($row['context_key']) ? $row['context_key'] : '') ) {
                throw new \InvalidArgumentException('The site home course cannot be permanently deleted.');
            }
            if ( $min_days !== null && ! self::deletedLongEnough($context_id, (int) $min_days) ) {
                throw new \InvalidArgumentException('Course is not old enough to purge.');
            }

            $after = self::blobs($context_id);
            self::badges($context_id);
            self::messages($context_id);

            $stmt = $PDOX->queryReturnError(
                "DELETE FROM {$CFG->dbprefix}lti_context
                 WHERE context_id = :CID AND deleted = 1",
                array(':CID' => $context_id)
            );
            if ( ! $stmt->success ) {
                $detail = isset($stmt->errorImplode) ? (string) $stmt->errorImplode : 'delete failed';
                throw new \RuntimeException('Could not delete course: '.$detail);
            }
            $stmt->closeCursor();

            $left = $PDOX->rowDie(
                "SELECT context_id FROM {$CFG->dbprefix}lti_context WHERE context_id = :CID",
                array(':CID' => $context_id)
            );
            if ( is_array($left) ) {
                throw new \RuntimeException('Course row was not deleted.');
            }
            $PDOX->commit();
        } catch ( \Throwable $e ) {
            if ( $PDOX->inTransaction() ) {
                $PDOX->rollBack();
            }
            throw $e;
        }

        foreach ( $after['disk'] as $disk ) {
            BlobUtil::unlinkUnreferencedDisk($disk['path'], $disk['sha'], 0);
        }
        foreach ( $after['blobs'] as $blobId ) {
            Cleanup::deleteOrphanBlob($blobId);
        }
    }

    /**
     * True when the locked course has been in the trash for $min_days.
     *
     * @param int $context_id
     * @param int $min_days
     * @return bool
     */
    private static function deletedLongEnough($context_id, $min_days) {
        global $CFG, $PDOX;

        $min_days = (int) $min_days;
        if ( $min_days < 1 ) {
            throw new \InvalidArgumentException('days must be at least 1.');
        }
        $row = $PDOX->rowDie(
            "SELECT context_id FROM {$CFG->dbprefix}lti_context
             WHERE context_id = :CID AND deleted = 1
               AND deleted_at IS NOT NULL
               AND deleted_at < ".self::daysAgoSql($min_days),
            array(':CID' => (int) $context_id)
        );
        return is_array($row);
    }

    /**
     * @param int $days
     * @return string
     */
    private static function daysAgoSql($days) {
        global $PDOX;
        $days = (int) $days;
        try {
            if ( isset($PDOX) && is_object($PDOX)
                && $PDOX->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'sqlite' ) {
                return "datetime('now', '-".$days." days')";
            }
        } catch ( \Throwable $e ) {
            // MySQL below.
        }
        return "DATE_SUB(NOW(), INTERVAL ".$days." DAY)";
    }

    /**
     * MySQL row lock so restore and purge cannot pass each other.
     *
     * @return string
     */
    private static function rowLock() {
        global $PDOX;
        try {
            if ( isset($PDOX) && is_object($PDOX)
                && $PDOX->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'mysql' ) {
                return ' FOR UPDATE';
            }
        } catch ( \Throwable $e ) {
            // SQLite tests lock by the transaction alone.
        }
        return '';
    }

    /**
     * Delete file rows. Disk paths and blob_blob ids are removed after commit.
     *
     * @param int $context_id
     * @return array{blobs: array<int, int>, disk: array<int, array{path: string, sha: string}>}
     */
    private static function blobs($context_id) {
        global $CFG, $PDOX;

        $empty = array('blobs' => array(), 'disk' => array());
        if ( $PDOX->metadata("{$CFG->dbprefix}blob_file") === false ) {
            return $empty;
        }
        $rows = $PDOX->allRowsDie(
            "SELECT file_id, file_name, contenttype, json, file_sha256, path, blob_id
             FROM {$CFG->dbprefix}blob_file
             WHERE context_id = :CID
                OR link_id IN (
                    SELECT link_id FROM {$CFG->dbprefix}lti_link WHERE context_id = :CID2
                )",
            array(
                ':CID' => (int) $context_id,
                ':CID2' => (int) $context_id,
            )
        );
        if ( ! is_array($rows) ) {
            return $empty;
        }
        $seen = array();
        $blobs = array();
        $disk = array();
        foreach ( $rows as $row ) {
            $file_id = (int) ($row['file_id'] ?? 0);
            if ( $file_id < 1 || isset($seen[$file_id]) ) {
                continue;
            }
            $seen[$file_id] = true;
            if ( Wipe::isFolderRow($row) ) {
                $PDOX->queryDie(
                    "DELETE FROM {$CFG->dbprefix}blob_file WHERE file_id = :ID",
                    array(':ID' => $file_id)
                );
                continue;
            }
            $blob_id = (int) ($row['blob_id'] ?? 0);
            if ( $blob_id > 0 ) {
                $blobs[$blob_id] = $blob_id;
            }
            $path = isset($row['path']) ? (string) $row['path'] : '';
            $sha = isset($row['file_sha256']) ? (string) $row['file_sha256'] : '';
            if ( $path !== '' && $sha !== '' ) {
                $disk[$sha] = array('path' => $path, 'sha' => $sha);
            }
            $PDOX->queryDie(
                "DELETE FROM {$CFG->dbprefix}blob_file WHERE file_id = :FID",
                array(':FID' => $file_id)
            );
        }
        return array('blobs' => array_values($blobs), 'disk' => array_values($disk));
    }

    /**
     * badges.context_id is made nullable by the database upgrade.
     *
     * Purge does not ALTER. An un-upgraded table would reject the NULL update,
     * and ALTER would commit any open transaction.
     *
     * @return void
     */
    private static function prepareBadges() {
        global $CFG, $PDOX;

        $table = "{$CFG->dbprefix}badges";
        if ( $PDOX->metadata($table) === false ) {
            return;
        }
        if ( $PDOX->columnExists('context_id', $table)
            && $PDOX->columnIsNull('context_id', $table) === false ) {
            throw new \RuntimeException('Run the database upgrade before purging a course. badges.context_id must allow NULL.');
        }
    }

    /**
     * Keep minted badges. Clear context_id so they no longer point at this course.
     *
     * The public assertion URL is the badge GUID. Name, email, course title,
     * and badge title are already stored on the row.
     *
     * @param int $context_id
     * @return void
     */
    private static function badges($context_id) {
        global $CFG, $PDOX;

        $table = "{$CFG->dbprefix}badges";
        if ( $PDOX->metadata($table) === false ) {
            return;
        }
        $stmt = $PDOX->queryReturnError(
            "UPDATE {$table} SET context_id = NULL WHERE context_id = :CID",
            array(':CID' => (int) $context_id)
        );
        if ( ! $stmt->success ) {
            $detail = isset($stmt->errorImplode) ? (string) $stmt->errorImplode : 'badge update failed';
            throw new \RuntimeException('Could not detach course badges: '.$detail);
        }
        $stmt->closeCursor();
    }

    /**
     * Chat rows point at link_id with no foreign key.
     *
     * @param int $context_id
     * @return void
     */
    private static function messages($context_id) {
        global $CFG, $PDOX;

        if ( $PDOX->metadata("{$CFG->dbprefix}lti_message") === false ) {
            return;
        }
        $stmt = $PDOX->queryReturnError(
            "DELETE m FROM {$CFG->dbprefix}lti_message m
             INNER JOIN {$CFG->dbprefix}lti_link l ON l.link_id = m.link_id
             WHERE l.context_id = :CID",
            array(':CID' => (int) $context_id)
        );
        if ( ! $stmt->success ) {
            $detail = isset($stmt->errorImplode) ? (string) $stmt->errorImplode : 'message delete failed';
            throw new \RuntimeException('Could not delete course messages: '.$detail);
        }
        $stmt->closeCursor();
    }
}
