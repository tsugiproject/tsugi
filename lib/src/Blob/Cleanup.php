<?php

namespace Tsugi\Blob;

/**
 * Orphan blob_blob rows and Files folder rows whose course or link is gone.
 *
 * The admin Blob cleanup screen and the blob-maint scripts share these
 * statements. Listing is the dry run. The delete methods are the real remove.
 */
class Cleanup
{
    /**
     * blob_blob rows with no blob_file pointing at the same id and hash.
     *
     * @param int $limit 0 means every row
     * @return string
     */
    public static function orphanBlobSql($limit = 0)
    {
        global $CFG;
        $p = $CFG->dbprefix;
        $sql = "SELECT BB.blob_id, BB.blob_sha256, BB.created_at, BB.accessed_at
            FROM {$p}blob_blob AS BB
            LEFT JOIN {$p}blob_file AS BF
                ON BB.blob_sha256 = BF.file_sha256 AND BB.blob_id = BF.blob_id
            WHERE BF.blob_id IS NULL";
        return self::withLimit($sql, $limit);
    }

    /**
     * @return string
     */
    public static function orphanBlobCountSql()
    {
        global $CFG;
        $p = $CFG->dbprefix;
        return "SELECT COUNT(BB.blob_id) AS count
            FROM {$p}blob_blob AS BB
            LEFT JOIN {$p}blob_file AS BF
                ON BB.blob_sha256 = BF.file_sha256 AND BB.blob_id = BF.blob_id
            WHERE BF.blob_id IS NULL";
    }

    /**
     * inode/directory rows whose course or link no longer exists.
     *
     * A folder stays when both its course and its link still exist, including a
     * course in the trash. A missing link lists the folder even when the course
     * row is still there.
     *
     * @param int $limit 0 means every row
     * @return string
     */
    public static function unreferencedFolderSql($limit = 0)
    {
        global $CFG;
        $p = $CFG->dbprefix;
        $sql = "SELECT BF.file_id, BF.file_name, BF.context_id, BF.link_id, BF.created_at
            FROM {$p}blob_file AS BF
            LEFT JOIN {$p}lti_context AS C ON C.context_id = BF.context_id
            LEFT JOIN {$p}lti_link AS L ON L.link_id = BF.link_id
            WHERE ".self::folderWhere()."
            ORDER BY BF.file_id";
        return self::withLimit($sql, $limit);
    }

    /**
     * @return string
     */
    public static function unreferencedFolderCountSql()
    {
        global $CFG;
        $p = $CFG->dbprefix;
        return "SELECT COUNT(*) AS count
            FROM {$p}blob_file AS BF
            LEFT JOIN {$p}lti_context AS C ON C.context_id = BF.context_id
            LEFT JOIN {$p}lti_link AS L ON L.link_id = BF.link_id
            WHERE ".self::folderWhere();
    }

    /**
     * @param int $blobId
     * @return void
     */
    public static function deleteOrphanBlob($blobId)
    {
        global $CFG, $PDOX;
        $stmt = $PDOX->prepare("DELETE FROM {$CFG->dbprefix}blob_blob WHERE blob_id = :ID");
        $stmt->execute(array(':ID' => $blobId));
    }

    /**
     * Delete one folder row only if it is still unreferenced.
     *
     * @param int $fileId
     * @return bool
     */
    public static function deleteUnreferencedFolder($fileId)
    {
        global $CFG, $PDOX;
        $p = $CFG->dbprefix;
        $stmt = $PDOX->queryReturnError(
            "DELETE BF FROM {$p}blob_file AS BF
             LEFT JOIN {$p}lti_context AS C ON C.context_id = BF.context_id
             LEFT JOIN {$p}lti_link AS L ON L.link_id = BF.link_id
             WHERE BF.file_id = :FID
               AND ".self::folderWhere(),
            array(':FID' => (int) $fileId)
        );
        if ( ! is_object($stmt) || empty($stmt->success) ) {
            return false;
        }
        $removed = $stmt->rowCount() > 0;
        $stmt->closeCursor();
        return $removed;
    }

    /**
     * @return string
     */
    private static function folderWhere()
    {
        return "BF.contenttype = 'inode/directory'
            AND BF.path IS NULL AND BF.blob_id IS NULL
            AND (C.context_id IS NULL OR L.link_id IS NULL)";
    }

    /**
     * @param string $sql
     * @param int $limit
     * @return string
     */
    private static function withLimit($sql, $limit)
    {
        $limit = (int) $limit;
        if ( $limit > 0 ) {
            $sql .= " LIMIT $limit";
        }
        return $sql;
    }
}
