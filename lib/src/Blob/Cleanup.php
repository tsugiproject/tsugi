<?php

namespace Tsugi\Blob;

/**
 * Orphan blob_blob rows and blob_file rows whose course or named link is gone.
 *
 * The admin Blob cleanup screen and the blob-maint scripts share these
 * statements. Listing is the dry run. The delete methods are the real remove.
 * Deleting a blob_file row does not delete its blob_blob or its disk file.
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
     * blob_file rows whose course is gone, or whose named link is gone.
     *
     * A row with a null link_id stays while its course exists. Access still
     * serves those course-scoped files. A row stays when both its course and
     * its named link still exist, including a course in the trash. A file in
     * the Public Files folder also stays: its URL is resolved from the
     * blob_file row after the course is gone.
     *
     * @param int $limit 0 means every row
     * @return string
     */
    public static function unreferencedSql($limit = 0)
    {
        global $CFG;
        $p = $CFG->dbprefix;
        $sql = "SELECT BF.file_id, BF.file_name, BF.context_id, BF.link_id, BF.contenttype, BF.created_at
            FROM {$p}blob_file AS BF
            LEFT JOIN {$p}lti_context AS C ON C.context_id = BF.context_id
            LEFT JOIN {$p}lti_link AS L ON L.link_id = BF.link_id
            WHERE ".self::unreferencedWhere()."
            ORDER BY BF.file_id";
        return self::withLimit($sql, $limit);
    }

    /**
     * @return string
     */
    public static function unreferencedCountSql()
    {
        global $CFG;
        $p = $CFG->dbprefix;
        return "SELECT COUNT(*) AS count
            FROM {$p}blob_file AS BF
            LEFT JOIN {$p}lti_context AS C ON C.context_id = BF.context_id
            LEFT JOIN {$p}lti_link AS L ON L.link_id = BF.link_id
            WHERE ".self::unreferencedWhere();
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
     * Delete one blob_file row only if it is still unreferenced.
     *
     * Does not delete blob_blob or the file on disk.
     *
     * @param int $fileId
     * @return bool
     */
    public static function deleteUnreferenced($fileId)
    {
        global $CFG, $PDOX;
        $p = $CFG->dbprefix;
        $stmt = $PDOX->queryReturnError(
            "DELETE BF FROM {$p}blob_file AS BF
             LEFT JOIN {$p}lti_context AS C ON C.context_id = BF.context_id
             LEFT JOIN {$p}lti_link AS L ON L.link_id = BF.link_id
             WHERE BF.file_id = :FID
               AND ".self::unreferencedWhere(),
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
     * Course is gone, or a named link is gone, and the row is not a public Files URL.
     *
     * A null link_id is not a missing link. JSON_EXTRACT decodes Public\/Sub
     * the same way json_encode stored it.
     *
     * @return string
     */
    private static function unreferencedWhere()
    {
        $folder = "IFNULL(JSON_UNQUOTE(JSON_EXTRACT(BF.json, '$.folder')), '')";
        return "(C.context_id IS NULL OR (BF.link_id IS NOT NULL AND L.link_id IS NULL))
            AND (
                IFNULL(BF.backref, '') <> 'files'
                OR IFNULL(BF.contenttype, '') = 'inode/directory'
                OR BF.json IS NULL
                OR (
                    {$folder} <> 'Public'
                    AND {$folder} NOT LIKE 'Public/%'
                )
            )";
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
