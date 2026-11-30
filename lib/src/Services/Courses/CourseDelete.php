<?php

namespace Tsugi\Services\Courses;

use Tsugi\Blob\BlobUtil;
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
 * join lti_context and do not filter deleted. Disk files are removed after
 * the purge transaction commits, and only when the hash is still unused.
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
     * The course must still be in the trash. The row stays locked until the
     * database rows are gone, so a restore cannot land in between. Disk files
     * are removed after the commit, once nothing still references their hash.
     * Settings delete does not call this. The admin Context Trash Can screen does.
     *
     * @param int $context_id
     * @return void
     */
    public static function purge($context_id) {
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

        $disk = array();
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

            $disk = self::blobs($context_id);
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

        foreach ( $disk as $item ) {
            BlobUtil::unlinkUnreferencedDisk($item['path'], $item['sha']);
        }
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
     * Delete file rows. Disk paths are returned and removed after commit.
     *
     * @param int $context_id
     * @return array<int, array{path:string, sha:string}>
     */
    private static function blobs($context_id) {
        global $CFG, $PDOX;

        if ( $PDOX->metadata("{$CFG->dbprefix}blob_file") === false ) {
            return array();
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
            return array();
        }
        $seen = array();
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
            $sha = isset($row['file_sha256']) ? (string) $row['file_sha256'] : '';
            $path = isset($row['path']) ? (string) $row['path'] : '';
            $blob_id = (int) ($row['blob_id'] ?? 0);
            $count_row = $PDOX->rowDie(
                "SELECT COUNT(*) AS count FROM {$CFG->dbprefix}blob_file
                 WHERE file_sha256 = :SHA",
                array(':SHA' => $sha)
            );
            $count = is_array($count_row) ? (int) $count_row['count'] : 0;
            if ( $count <= 1 ) {
                if ( $path !== '' && strlen($sha) === 64 ) {
                    $disk[] = array('path' => $path, 'sha' => $sha);
                }
                if ( $blob_id > 0 ) {
                    $PDOX->queryDie(
                        "DELETE FROM {$CFG->dbprefix}blob_blob WHERE blob_id = :BID",
                        array(':BID' => $blob_id)
                    );
                }
            }
            $PDOX->queryDie(
                "DELETE FROM {$CFG->dbprefix}blob_file WHERE file_id = :FID",
                array(':FID' => $file_id)
            );
        }
        return $disk;
    }

    /**
     * Make context_id nullable before the purge lock.
     *
     * ALTER TABLE commits the current MySQL transaction, which would drop the
     * row lock before the files are removed.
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
            $alter = $PDOX->queryReturnError(
                "ALTER TABLE {$table} MODIFY context_id INTEGER NULL"
            );
            if ( ! $alter->success ) {
                $detail = isset($alter->errorImplode) ? (string) $alter->errorImplode : 'badge alter failed';
                throw new \RuntimeException('Could not detach course badges: '.$detail);
            }
            $alter->closeCursor();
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
