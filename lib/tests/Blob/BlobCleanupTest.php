<?php

use Tsugi\Blob\Cleanup;
use Tsugi\Util\PDOX;

/**
 * A course is removed with a raw DELETE, not purge.
 *
 * Folder rows and ordinary file rows become unreferenced. A file in the
 * Public folder stays. blob_blob bytes stay until the file row is removed
 * and clean_blob_blob runs. A second course is left alone.
 */
class BlobCleanupTest extends \PHPUnit\Framework\TestCase
{
    private $originalCFG;
    private $originalPDOX;

    protected function setUp(): void
    {
        global $CFG, $PDOX;

        $this->originalCFG = $CFG ?? null;
        $this->originalPDOX = $PDOX ?? null;

        if ( ! in_array('sqlite', \PDO::getAvailableDrivers(), true) ) {
            $this->markTestSkipped('pdo_sqlite is not available');
        }

        $CFG = new \stdClass();
        $CFG->dbprefix = '';
        $CFG->DEVELOPER = true;

        $PDOX = new PDOX('sqlite::memory:');
        $PDOX->exec('PRAGMA foreign_keys = ON');
        $PDOX->sqlPatch = array($this, 'sqlitePatch');
        $this->createTables();
    }

    protected function tearDown(): void
    {
        global $CFG, $PDOX;
        $CFG = $this->originalCFG;
        $PDOX = $this->originalPDOX;
    }

    public function testManualContextDeleteThenDryRunAndRemove()
    {
        $doomed = $this->insertContext('Doomed');
        $doomedLink = $this->insertLink($doomed);
        $keeper = $this->insertContext('Keeper');
        $keeperLink = $this->insertLink($keeper);

        $onlyBlob = $this->insertBlob(hash('sha256', 'only-doomed'), 'only-doomed');
        $sharedBlob = $this->insertBlob(hash('sha256', 'shared-bytes'), 'shared-bytes');
        $keeperBlob = $this->insertBlob(hash('sha256', 'keeper-bytes'), 'keeper-bytes');

        $onlyFile = $this->insertFile($doomed, $doomedLink, hash('sha256', 'only-doomed'), $onlyBlob, 'only.txt', 'text/plain');
        $sharedFile = $this->insertFile($doomed, $doomedLink, hash('sha256', 'shared-bytes'), $sharedBlob, 'shared.txt', 'text/plain');
        $keeperFile = $this->insertFile($keeper, $keeperLink, hash('sha256', 'shared-bytes'), $sharedBlob, 'kept-shared.txt', 'text/plain');
        $this->insertFile($keeper, $keeperLink, hash('sha256', 'keeper-bytes'), $keeperBlob, 'kept.txt', 'text/plain');

        $student = $this->insertFile($doomed, $doomedLink, hash('sha256', 'student'), null, 'Student', 'inode/directory');
        $lectures = $this->insertFile($doomed, $doomedLink, hash('sha256', 'lectures'), null, 'lectures', 'inode/directory');
        $keeperFolder = $this->insertFile($keeper, $keeperLink, hash('sha256', 'public'), null, 'Public', 'inode/directory');
        $publicBlob = $this->insertBlob(hash('sha256', 'public-bytes'), 'public-bytes');
        $publicFile = $this->insertFile(
            $doomed, $doomedLink, hash('sha256', 'public-bytes'), $publicBlob,
            'handout.pdf', 'application/pdf', '{"kind":"file","folder":"Public"}', 'files'
        );
        $nestedBlob = $this->insertBlob(hash('sha256', 'nested-public'), 'nested-public');
        $nestedFile = $this->insertFile(
            $doomed, $doomedLink, hash('sha256', 'nested-public'), $nestedBlob,
            'notes.pdf', 'application/pdf', json_encode(array('kind' => 'file', 'folder' => 'Public/Sub')), 'files'
        );
        $courseWide = $this->insertFile($keeper, null, hash('sha256', 'course-wide'), null, 'course-wide.txt', 'text/plain');
        $dangling = $this->insertFile($keeper, 99999, hash('sha256', 'dangling-link'), null, 'dangling.txt', 'text/plain');

        $this->exec('DELETE FROM lti_context WHERE context_id = :CID', array(':CID' => $doomed));

        $this->assertFalse($this->scalar('SELECT context_id FROM lti_context WHERE context_id = :CID', array(':CID' => $doomed)));
        $this->assertFalse($this->scalar('SELECT link_id FROM lti_link WHERE link_id = :ID', array(':ID' => $doomedLink)));
        $this->assertNull($this->scalar('SELECT context_id FROM blob_file WHERE file_id = :ID', array(':ID' => $onlyFile)));
        $this->assertSame('only-doomed', $this->scalar('SELECT content FROM blob_blob WHERE blob_id = :ID', array(':ID' => $onlyBlob)));
        $this->assertSame($keeper, (int) $this->scalar('SELECT context_id FROM blob_file WHERE file_id = :ID', array(':ID' => $keeperFolder)));

        $unreferenced = $this->rows(Cleanup::unreferencedSql());
        $names = array();
        foreach ( $unreferenced as $row ) {
            $names[] = $row['file_name'];
        }
        sort($names);
        $this->assertSame(array('Student', 'dangling.txt', 'lectures', 'only.txt', 'shared.txt'), $names);
        $this->assertSame($courseWide, (int) $this->scalar('SELECT file_id FROM blob_file WHERE file_id = :ID', array(':ID' => $courseWide)));
        $this->assertSame(0, $this->countRows(Cleanup::orphanBlobCountSql()));
        $this->assertSame($student, (int) $this->scalar('SELECT file_id FROM blob_file WHERE file_id = :ID', array(':ID' => $student)));
        $this->assertSame($lectures, (int) $this->scalar('SELECT file_id FROM blob_file WHERE file_id = :ID', array(':ID' => $lectures)));

        $this->exec(
            'UPDATE blob_file SET context_id = :CID, link_id = :LID WHERE file_id = :FID',
            array(':CID' => $keeper, ':LID' => $keeperLink, ':FID' => $student)
        );
        $this->assertFalse(Cleanup::deleteUnreferenced($student));
        $this->assertSame($student, (int) $this->scalar('SELECT file_id FROM blob_file WHERE file_id = :ID', array(':ID' => $student)));

        $this->assertFalse(Cleanup::deleteUnreferenced($publicFile));
        $this->assertSame($publicFile, (int) $this->scalar('SELECT file_id FROM blob_file WHERE file_id = :ID', array(':ID' => $publicFile)));
        $this->assertSame('public-bytes', $this->scalar('SELECT content FROM blob_blob WHERE blob_id = :ID', array(':ID' => $publicBlob)));
        $this->assertFalse(Cleanup::deleteUnreferenced($nestedFile));
        $this->assertSame($nestedFile, (int) $this->scalar('SELECT file_id FROM blob_file WHERE file_id = :ID', array(':ID' => $nestedFile)));
        $this->assertSame('nested-public', $this->scalar('SELECT content FROM blob_blob WHERE blob_id = :ID', array(':ID' => $nestedBlob)));
        $this->assertFalse(Cleanup::deleteUnreferenced($courseWide));
        $this->assertTrue(Cleanup::deleteUnreferenced($dangling));

        $this->assertTrue(Cleanup::deleteUnreferenced($lectures));
        $this->assertFalse($this->scalar('SELECT file_id FROM blob_file WHERE file_id = :ID', array(':ID' => $lectures)));
        $this->assertSame($keeperFolder, (int) $this->scalar('SELECT file_id FROM blob_file WHERE file_id = :ID', array(':ID' => $keeperFolder)));
        $this->assertSame($onlyFile, (int) $this->scalar('SELECT file_id FROM blob_file WHERE file_id = :ID', array(':ID' => $onlyFile)));
        $this->assertSame('only-doomed', $this->scalar('SELECT content FROM blob_blob WHERE blob_id = :ID', array(':ID' => $onlyBlob)));

        $this->assertTrue(Cleanup::deleteUnreferenced($onlyFile));
        $this->assertTrue(Cleanup::deleteUnreferenced($sharedFile));

        $orphans = $this->rows(Cleanup::orphanBlobSql());
        $this->assertCount(1, $orphans);
        $this->assertSame($onlyBlob, (int) $orphans[0]['blob_id']);
        $this->assertSame('only-doomed', $this->scalar('SELECT content FROM blob_blob WHERE blob_id = :ID', array(':ID' => $onlyBlob)));
        $this->assertSame('shared-bytes', $this->scalar('SELECT content FROM blob_blob WHERE blob_id = :ID', array(':ID' => $sharedBlob)));

        Cleanup::deleteOrphanBlob($orphans[0]['blob_id']);

        $this->assertSame(0, $this->countRows(Cleanup::orphanBlobCountSql()));
        $this->assertFalse($this->scalar('SELECT blob_id FROM blob_blob WHERE blob_id = :ID', array(':ID' => $onlyBlob)));
        $this->assertSame('shared-bytes', $this->scalar('SELECT content FROM blob_blob WHERE blob_id = :ID', array(':ID' => $sharedBlob)));
        $this->assertSame('keeper-bytes', $this->scalar('SELECT content FROM blob_blob WHERE blob_id = :ID', array(':ID' => $keeperBlob)));
        $this->assertSame($keeperFile, (int) $this->scalar('SELECT file_id FROM blob_file WHERE file_id = :ID', array(':ID' => $keeperFile)));
        $this->assertSame($publicFile, (int) $this->scalar('SELECT file_id FROM blob_file WHERE file_id = :ID', array(':ID' => $publicFile)));
        $this->assertSame('public-bytes', $this->scalar('SELECT content FROM blob_blob WHERE blob_id = :ID', array(':ID' => $publicBlob)));
        $this->assertSame('Keeper', $this->scalar('SELECT title FROM lti_context WHERE context_id = :CID', array(':CID' => $keeper)));
    }

    /**
     * SQLite has no MySQL DELETE ... JOIN. Same rows, same bound :FID.
     *
     * @param \PDO $pdo
     * @param string $sql
     * @return string
     */
    public function sqlitePatch($pdo, $sql)
    {
        $sql = preg_replace(
            '/JSON_UNQUOTE\(JSON_EXTRACT\(([^)]+)\)\)/',
            'json_extract($1)',
            $sql
        );
        if ( preg_match('/DELETE\s+BF\s+FROM/i', $sql) ) {
            return "DELETE FROM blob_file
                WHERE file_id = :FID
                  AND (
                    NOT EXISTS (SELECT 1 FROM lti_context AS C WHERE C.context_id = blob_file.context_id)
                    OR (
                      blob_file.link_id IS NOT NULL
                      AND NOT EXISTS (SELECT 1 FROM lti_link AS L WHERE L.link_id = blob_file.link_id)
                    )
                  )
                  AND (
                    IFNULL(backref, '') <> 'files'
                    OR IFNULL(contenttype, '') = 'inode/directory'
                    OR json IS NULL
                    OR (
                      IFNULL(json_extract(json, '$.folder'), '') <> 'Public'
                      AND IFNULL(json_extract(json, '$.folder'), '') NOT LIKE 'Public/%'
                    )
                  )";
        }
        return $sql;
    }

    private function createTables()
    {
        global $PDOX;
        $PDOX->exec(
            "CREATE TABLE lti_context (
                context_id INTEGER PRIMARY KEY AUTOINCREMENT,
                title TEXT
            )"
        );
        $PDOX->exec(
            "CREATE TABLE lti_link (
                link_id INTEGER PRIMARY KEY AUTOINCREMENT,
                context_id INTEGER REFERENCES lti_context(context_id) ON DELETE CASCADE
            )"
        );
        $PDOX->exec(
            "CREATE TABLE blob_blob (
                blob_id INTEGER PRIMARY KEY AUTOINCREMENT,
                blob_sha256 TEXT NOT NULL UNIQUE,
                content BLOB,
                created_at TEXT,
                accessed_at TEXT
            )"
        );
        $PDOX->exec(
            "CREATE TABLE blob_file (
                file_id INTEGER PRIMARY KEY AUTOINCREMENT,
                context_id INTEGER REFERENCES lti_context(context_id) ON DELETE SET NULL,
                link_id INTEGER,
                file_sha256 TEXT,
                file_name TEXT,
                contenttype TEXT,
                path TEXT,
                blob_id INTEGER,
                backref TEXT,
                json TEXT,
                created_at TEXT
            )"
        );
    }

    /**
     * @param string $title
     * @return int
     */
    private function insertContext($title)
    {
        global $PDOX;
        $stmt = $PDOX->prepare('INSERT INTO lti_context (title) VALUES (:TITLE)');
        $stmt->execute(array(':TITLE' => $title));
        return (int) $PDOX->lastInsertId();
    }

    /**
     * @param int $contextId
     * @return int
     */
    private function insertLink($contextId)
    {
        global $PDOX;
        $stmt = $PDOX->prepare('INSERT INTO lti_link (context_id) VALUES (:CID)');
        $stmt->execute(array(':CID' => $contextId));
        return (int) $PDOX->lastInsertId();
    }

    /**
     * @param string $sha
     * @param string $content
     * @return int
     */
    private function insertBlob($sha, $content)
    {
        global $PDOX;
        $stmt = $PDOX->prepare('INSERT INTO blob_blob (blob_sha256, content) VALUES (:SHA, :CONTENT)');
        $stmt->execute(array(':SHA' => $sha, ':CONTENT' => $content));
        return (int) $PDOX->lastInsertId();
    }

    /**
     * @param int $contextId
     * @param int $linkId
     * @param string $sha
     * @param int|null $blobId
     * @param string $name
     * @param string $type
     * @return int
     */
    private function insertFile($contextId, $linkId, $sha, $blobId, $name, $type, $json = null, $backref = null)
    {
        global $PDOX;
        $stmt = $PDOX->prepare(
            "INSERT INTO blob_file
                (context_id, link_id, file_sha256, file_name, contenttype, blob_id, json, backref)
             VALUES (:CID, :LID, :SHA, :NAME, :TYPE, :BID, :JSON, :BACKREF)"
        );
        $stmt->execute(array(
            ':CID' => $contextId,
            ':LID' => $linkId,
            ':SHA' => $sha,
            ':NAME' => $name,
            ':TYPE' => $type,
            ':BID' => $blobId,
            ':JSON' => $json,
            ':BACKREF' => $backref,
        ));
        return (int) $PDOX->lastInsertId();
    }

    /**
     * @param string $sql
     * @param array $params
     */
    private function exec($sql, $params)
    {
        global $PDOX;
        $stmt = $PDOX->prepare($sql);
        $stmt->execute($params);
    }

    /**
     * @param string $sql
     * @return array
     */
    private function rows($sql)
    {
        global $PDOX;
        $stmt = $PDOX->queryReturnError($sql);
        $this->assertTrue((bool) $stmt->success);
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        $stmt->closeCursor();
        return $rows;
    }

    /**
     * @param string $sql
     * @return int
     */
    private function countRows($sql)
    {
        $rows = $this->rows($sql);
        return (int) $rows[0]['count'];
    }

    /**
     * @param string $sql
     * @param array $params
     * @return mixed
     */
    private function scalar($sql, $params)
    {
        global $PDOX;
        $stmt = $PDOX->prepare($sql);
        $stmt->execute($params);
        $value = $stmt->fetchColumn();
        return $value === false ? false : $value;
    }
}
