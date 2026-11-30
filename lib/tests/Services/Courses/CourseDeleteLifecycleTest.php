<?php

use Tsugi\Services\Courses\CourseDelete;
use Tsugi\Util\PDOX;

/**
 * Soft delete, restore, and purge against SQLite.
 *
 * SHOW COLUMNS and the MySQL message DELETE are rewritten for SQLite.
 * The course row, files, messages, and badges are the real CourseDelete calls.
 */
class CourseDeleteLifecycleTest extends \PHPUnit\Framework\TestCase
{
    private $originalCFG;
    private $originalPDOX;
    private $dataroot;

    protected function setUp(): void
    {
        global $CFG, $PDOX;

        $this->originalCFG = $CFG ?? null;
        $this->originalPDOX = $PDOX ?? null;
        $this->dataroot = sys_get_temp_dir().'/tsugi-course-delete-'.bin2hex(random_bytes(4));
        mkdir($this->dataroot, 0770, true);

        if ( ! in_array('sqlite', \PDO::getAvailableDrivers(), true) ) {
            $this->markTestSkipped('pdo_sqlite is not available');
        }

        $CFG = new CourseDeleteFixtureConfig();
        $CFG->dataroot = $this->dataroot;

        $PDOX = new PDOX('sqlite::memory:');
        $PDOX->exec('PRAGMA foreign_keys = ON');
        $this->registerNow($PDOX);
        $PDOX->sqlPatch = array($this, 'sqlitePatch');
        $this->createTables();
    }

    protected function tearDown(): void
    {
        global $CFG, $PDOX;
        $CFG = $this->originalCFG;
        $PDOX = $this->originalPDOX;
        if ( is_string($this->dataroot) && is_dir($this->dataroot) ) {
            $this->removeTree($this->dataroot);
        }
    }

    public function testDeleteMarksTheCourseAndLeavesItsRows()
    {
        $course = $this->insertCourse('Doomed', 'course-doomed');
        $link = $this->insertLink($course);
        $blob = $this->insertBlob(hash('sha256', 'keep-me'), 'keep-me');
        $file = $this->insertFile($course, $link, hash('sha256', 'keep-me'), $blob, 'notes.txt', 'text/plain', null, null);
        $this->insertMessage($link, 'hello');
        $badge = $this->insertBadge($course, 'Gold');

        CourseDelete::delete($course);

        $row = $this->course($course);
        $this->assertSame(1, (int) $row['deleted']);
        $this->assertNotEmpty($row['deleted_at']);
        $this->assertSame('notes.txt', $this->scalar('SELECT file_name FROM blob_file WHERE file_id = :ID', array(':ID' => $file)));
        $this->assertSame('keep-me', $this->scalar('SELECT content FROM blob_blob WHERE blob_id = :ID', array(':ID' => $blob)));
        $this->assertSame('hello', $this->scalar('SELECT body FROM lti_message WHERE link_id = :ID', array(':ID' => $link)));
        $this->assertSame($course, (int) $this->scalar('SELECT context_id FROM badges WHERE badge_id = :ID', array(':ID' => $badge)));

        $stamp = $row['deleted_at'];
        CourseDelete::delete($course);
        $again = $this->course($course);
        $this->assertSame(1, (int) $again['deleted']);
        $this->assertSame($stamp, $again['deleted_at']);
    }

    public function testDeleteAndRestoreRejectUnknownCourses()
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Course not found.');
        CourseDelete::delete(44);
    }

    public function testRestorePutsTheCourseBack()
    {
        $course = $this->insertCourse('Doomed', 'course-doomed');
        $link = $this->insertLink($course);
        $file = $this->insertFile($course, $link, hash('sha256', 'still'), null, 'still.txt', 'text/plain', null, null);

        try {
            CourseDelete::restore($course);
            $this->fail('A live course is not in the trash.');
        } catch ( \InvalidArgumentException $ex ) {
            $this->assertSame('Course is not in the trash.', $ex->getMessage());
        }

        CourseDelete::delete($course);
        CourseDelete::restore($course);

        $row = $this->course($course);
        $this->assertSame(0, (int) $row['deleted']);
        $this->assertEmpty($row['deleted_at']);
        $this->assertSame('still.txt', $this->scalar('SELECT file_name FROM blob_file WHERE file_id = :ID', array(':ID' => $file)));

        CourseDelete::delete($course);
        $this->assertSame(1, (int) $this->course($course)['deleted']);
    }

    public function testRestoreRejectsAMissingCourse()
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Course not found.');
        CourseDelete::restore(44);
    }

    public function testPurgeRemovesTheCourseAndKeepsAnotherCourse()
    {
        $doomed = $this->insertCourse('Doomed', 'course-doomed', 1);
        $keeper = $this->insertCourse('Keeper', 'course-keeper');
        $doomedLink = $this->insertLink($doomed);
        $keeperLink = $this->insertLink($keeper);

        $onlySha = hash('sha256', 'only-doomed');
        $sharedSha = hash('sha256', 'shared-bytes');
        $onlyBlob = $this->insertBlob($onlySha, 'only-doomed');
        $sharedBlob = $this->insertBlob($sharedSha, 'shared-bytes');

        $onlyFile = $this->insertFile($doomed, $doomedLink, $onlySha, $onlyBlob, 'only.txt', 'text/plain', null, null);
        $this->insertFile($doomed, $doomedLink, $sharedSha, $sharedBlob, 'shared.txt', 'text/plain', null, null);
        $keeperFile = $this->insertFile($keeper, $keeperLink, $sharedSha, $sharedBlob, 'kept.txt', 'text/plain', null, null);

        $folder = $this->insertFile($doomed, $doomedLink, hash('sha256', 'folder'), null, 'Public', 'inode/directory', null, null);
        $jsonFolder = $this->insertFile(null, $doomedLink, hash('sha256', 'lectures'), null, 'lectures', null, null, '{"kind":"folder"}');

        $diskSha = hash('sha256', 'disk-only');
        $diskPath = $this->diskFile($diskSha, 'disk-only');
        $this->insertFile($doomed, $doomedLink, $diskSha, null, 'disk.txt', 'text/plain', $diskPath, null);

        $sharedDiskSha = hash('sha256', 'disk-shared');
        $sharedDisk = $this->diskFile($sharedDiskSha, 'disk-shared');
        $this->insertFile($doomed, $doomedLink, $sharedDiskSha, null, 'shared-disk.txt', 'text/plain', $sharedDisk, null);
        $this->insertFile($keeper, $keeperLink, $sharedDiskSha, null, 'kept-disk.txt', 'text/plain', $sharedDisk, null);

        $this->insertMessage($doomedLink, 'bye');
        $this->insertMessage($keeperLink, 'stay');
        $doomedBadge = $this->insertBadge($doomed, 'Gold');
        $keeperBadge = $this->insertBadge($keeper, 'Silver');

        CourseDelete::purge($doomed);

        $this->assertFalse($this->course($doomed));
        $this->assertSame('Keeper', $this->course($keeper)['title']);
        $this->assertFalse($this->scalar('SELECT file_id FROM blob_file WHERE file_id = :ID', array(':ID' => $onlyFile)));
        $this->assertFalse($this->scalar('SELECT file_id FROM blob_file WHERE file_id = :ID', array(':ID' => $folder)));
        $this->assertFalse($this->scalar('SELECT file_id FROM blob_file WHERE file_id = :ID', array(':ID' => $jsonFolder)));
        $this->assertFalse($this->scalar('SELECT blob_id FROM blob_blob WHERE blob_id = :ID', array(':ID' => $onlyBlob)));
        $this->assertSame('shared-bytes', $this->scalar('SELECT content FROM blob_blob WHERE blob_id = :ID', array(':ID' => $sharedBlob)));
        $this->assertSame($keeperFile, (int) $this->scalar('SELECT file_id FROM blob_file WHERE file_id = :ID', array(':ID' => $keeperFile)));
        $this->assertFileDoesNotExist($diskPath);
        $this->assertFileExists($sharedDisk);
        $this->assertFalse($this->scalar('SELECT message_id FROM lti_message WHERE link_id = :ID', array(':ID' => $doomedLink)));
        $this->assertSame('stay', $this->scalar('SELECT body FROM lti_message WHERE link_id = :ID', array(':ID' => $keeperLink)));
        $this->assertFalse($this->scalar('SELECT link_id FROM lti_link WHERE link_id = :ID', array(':ID' => $doomedLink)));
        $this->assertSame($keeperLink, (int) $this->scalar('SELECT link_id FROM lti_link WHERE link_id = :ID', array(':ID' => $keeperLink)));
        $this->assertNull($this->scalar('SELECT context_id FROM badges WHERE badge_id = :ID', array(':ID' => $doomedBadge)));
        $this->assertSame('Gold', $this->scalar('SELECT title FROM badges WHERE badge_id = :ID', array(':ID' => $doomedBadge)));
        $this->assertSame($keeper, (int) $this->scalar('SELECT context_id FROM badges WHERE badge_id = :ID', array(':ID' => $keeperBadge)));
    }

    public function testPurgeRejectsAMissingCourse()
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Course not found.');
        CourseDelete::purge(44);
    }

    public function testPurgeLeavesALiveCourseAlone()
    {
        $course = $this->insertCourse('Live', 'course-live');
        $link = $this->insertLink($course);
        $sha = hash('sha256', 'live-bytes');
        $blob = $this->insertBlob($sha, 'live-bytes');
        $file = $this->insertFile($course, $link, $sha, $blob, 'live.txt', 'text/plain', null, null);

        try {
            CourseDelete::purge($course);
            $this->fail('A course that is not in the trash was purged.');
        } catch ( \InvalidArgumentException $e ) {
            $this->assertSame('Course is not in the trash.', $e->getMessage());
        }

        $this->assertSame('Live', $this->course($course)['title']);
        $this->assertSame($file, (int) $this->scalar('SELECT file_id FROM blob_file WHERE file_id = :ID', array(':ID' => $file)));
        $this->assertSame('live-bytes', $this->scalar('SELECT content FROM blob_blob WHERE blob_id = :ID', array(':ID' => $blob)));
    }

    public function testPurgeRollbackLeavesTheDiskFile()
    {
        global $PDOX;

        $course = $this->insertCourse('Doomed', 'course-rollback', 1);
        $link = $this->insertLink($course);
        $sha = hash('sha256', 'still-on-disk');
        $path = $this->diskFile($sha, 'still-on-disk');
        $file = $this->insertFile($course, $link, $sha, null, 'disk.txt', 'text/plain', $path, null);
        $PDOX->exec(
            "CREATE TRIGGER abort_context_delete BEFORE DELETE ON lti_context
             BEGIN SELECT RAISE(ABORT, 'stop purge'); END"
        );

        try {
            CourseDelete::purge($course);
            $this->fail('The course delete should have stopped.');
        } catch ( \Throwable $e ) {
            $this->assertStringContainsString('Could not delete course', $e->getMessage());
        }

        $this->assertFileExists($path);
        $this->assertSame($file, (int) $this->scalar('SELECT file_id FROM blob_file WHERE file_id = :ID', array(':ID' => $file)));
        $this->assertSame(1, (int) $this->course($course)['deleted']);
    }

    public function testPurgeRefusesTheSiteHomeCourse()
    {
        global $CFG;

        $CFG->hasTitle = true;
        $CFG->context_title = 'Site Home';
        $course = $this->insertCourse('Site Home', 'course:'.md5('Site Home'), 1);
        $link = $this->insertLink($course);
        $sha = hash('sha256', 'home-bytes');
        $blob = $this->insertBlob($sha, 'home-bytes');
        $file = $this->insertFile($course, $link, $sha, $blob, 'home.txt', 'text/plain', null, null);

        try {
            CourseDelete::purge($course);
            $this->fail('The site home course was purged.');
        } catch ( \InvalidArgumentException $e ) {
            $this->assertSame('The site home course cannot be permanently deleted.', $e->getMessage());
        }

        $this->assertSame(1, (int) $this->course($course)['deleted']);
        $this->assertSame($file, (int) $this->scalar('SELECT file_id FROM blob_file WHERE file_id = :ID', array(':ID' => $file)));
        $this->assertSame('home-bytes', $this->scalar('SELECT content FROM blob_blob WHERE blob_id = :ID', array(':ID' => $blob)));
    }

    public function testPurgeHonorsTheAgeCutoffWhileLocked()
    {
        global $PDOX;

        $recent = $this->insertCourse('Recent', 'course-recent', 1);
        $stmt = $PDOX->prepare("UPDATE lti_context SET deleted_at = datetime('now') WHERE context_id = :CID");
        $stmt->execute(array(':CID' => $recent));
        try {
            CourseDelete::purge($recent, 90);
            $this->fail('A course deleted today was purged.');
        } catch ( \InvalidArgumentException $e ) {
            $this->assertSame('Course is not old enough to purge.', $e->getMessage());
        }
        $this->assertSame('Recent', $this->course($recent)['title']);

        $old = $this->insertCourse('Old', 'course-old', 1);
        $stmt = $PDOX->prepare('UPDATE lti_context SET deleted_at = :AT WHERE context_id = :CID');
        $stmt->execute(array(':AT' => '2000-01-01 00:00:00', ':CID' => $old));
        CourseDelete::purge($old, 90);
        $this->assertFalse($this->course($old));
    }

    public function testIsSiteHomeKey()
    {
        global $CFG;

        $this->assertFalse(CourseDelete::isSiteHomeKey(null));
        $this->assertFalse(CourseDelete::isSiteHomeKey(''));
        $this->assertFalse(CourseDelete::isSiteHomeKey(1));

        $key = 'course:'.md5('Site Home');
        $CFG->hasTitle = false;
        $CFG->context_title = 'Site Home';
        $this->assertFalse(CourseDelete::isSiteHomeKey($key));

        $CFG->hasTitle = true;
        $CFG->context_title = '';
        $this->assertFalse(CourseDelete::isSiteHomeKey($key));

        $CFG->context_title = 'Site Home';
        $this->assertTrue(CourseDelete::isSiteHomeKey($key));
        $CFG->context_title = '  Site Home  ';
        $this->assertTrue(CourseDelete::isSiteHomeKey($key));
        $CFG->context_title = '   ';
        $this->assertFalse(CourseDelete::isSiteHomeKey($key));
        $CFG->context_title = 'Site Home';
        $this->assertFalse(CourseDelete::isSiteHomeKey('course:'.md5('Other Title')));
        $this->assertFalse(CourseDelete::isSiteHomeKey('short'));

        $CFG = new \stdClass();
        $this->assertFalse(CourseDelete::isSiteHomeKey($key));
    }

    /**
     * MySQL SHOW COLUMNS and the message DELETE, expressed for SQLite.
     *
     * @param \PDO $pdo
     * @param string $sql
     * @return string
     */
    public function sqlitePatch($pdo, $sql)
    {
        if ( preg_match('/SHOW COLUMNS FROM\s+([A-Za-z0-9_]+)/i', $sql, $match) ) {
            $table = $match[1];
            $info = $pdo->query('PRAGMA table_info('.$table.')')->fetchAll(\PDO::FETCH_ASSOC);
            if ( ! is_array($info) || count($info) < 1 ) {
                return 'SELECT NULL AS "Field", NULL AS "Null" WHERE 0';
            }
            $parts = array();
            foreach ( $info as $i => $col ) {
                $field = str_replace("'", "''", (string) $col['name']);
                $null = ((int) $col['notnull'] === 0) ? 'YES' : 'NO';
                if ( $i === 0 ) {
                    $parts[] = "SELECT '$field' AS \"Field\", '$null' AS \"Null\"";
                } else {
                    $parts[] = "SELECT '$field', '$null'";
                }
            }
            return implode(' UNION ALL ', $parts);
        }
        if ( stripos($sql, 'DELETE m FROM') !== false ) {
            return "DELETE FROM lti_message WHERE link_id IN (SELECT link_id FROM lti_link WHERE context_id = :CID)";
        }
        return $sql;
    }

    private function createTables()
    {
        global $PDOX;
        $PDOX->exec(
            "CREATE TABLE lti_context (
                context_id INTEGER PRIMARY KEY AUTOINCREMENT,
                context_key TEXT,
                title TEXT,
                deleted INTEGER,
                deleted_at TEXT,
                updated_at TEXT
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
                created_at TEXT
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
                json TEXT
            )"
        );
        $PDOX->exec(
            "CREATE TABLE lti_message (
                message_id INTEGER PRIMARY KEY AUTOINCREMENT,
                link_id INTEGER,
                body TEXT
            )"
        );
        $PDOX->exec(
            "CREATE TABLE badges (
                badge_id INTEGER PRIMARY KEY AUTOINCREMENT,
                context_id INTEGER,
                title TEXT
            )"
        );
    }

    /**
     * @param string $title
     * @param string $key
     * @param int $deleted
     * @return int
     */
    private function insertCourse($title, $key, $deleted = 0)
    {
        global $PDOX;
        $stmt = $PDOX->prepare(
            "INSERT INTO lti_context (context_key, title, deleted, deleted_at) VALUES (:KEY, :TITLE, :DEL, NULL)"
        );
        $stmt->execute(array(':KEY' => $key, ':TITLE' => $title, ':DEL' => $deleted));
        return (int) $PDOX->lastInsertId();
    }

    /**
     * @param int $contextId
     * @return int
     */
    private function insertLink($contextId)
    {
        global $PDOX;
        $stmt = $PDOX->prepare("INSERT INTO lti_link (context_id) VALUES (:CID)");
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
        $stmt = $PDOX->prepare(
            "INSERT INTO blob_blob (blob_sha256, content, created_at) VALUES (:SHA, :CONTENT, :AT)"
        );
        $stmt->execute(array(':SHA' => $sha, ':CONTENT' => $content, ':AT' => '2000-01-01 00:00:00'));
        return (int) $PDOX->lastInsertId();
    }

    /**
     * @param int|null $contextId
     * @param int|null $linkId
     * @param string $sha
     * @param int|null $blobId
     * @param string $name
     * @param string|null $type
     * @param string|null $path
     * @param string|null $json
     * @return int
     */
    private function insertFile($contextId, $linkId, $sha, $blobId, $name, $type, $path, $json)
    {
        global $PDOX;
        $stmt = $PDOX->prepare(
            "INSERT INTO blob_file
                (context_id, link_id, file_sha256, file_name, contenttype, path, blob_id, json)
             VALUES (:CID, :LID, :SHA, :NAME, :TYPE, :PATH, :BID, :JSON)"
        );
        $stmt->execute(array(
            ':CID' => $contextId,
            ':LID' => $linkId,
            ':SHA' => $sha,
            ':NAME' => $name,
            ':TYPE' => $type,
            ':PATH' => $path,
            ':BID' => $blobId,
            ':JSON' => $json,
        ));
        return (int) $PDOX->lastInsertId();
    }

    /**
     * @param int $linkId
     * @param string $body
     * @return int
     */
    private function insertMessage($linkId, $body)
    {
        global $PDOX;
        $stmt = $PDOX->prepare("INSERT INTO lti_message (link_id, body) VALUES (:LID, :BODY)");
        $stmt->execute(array(':LID' => $linkId, ':BODY' => $body));
        return (int) $PDOX->lastInsertId();
    }

    /**
     * @param int $contextId
     * @param string $title
     * @return int
     */
    private function insertBadge($contextId, $title)
    {
        global $PDOX;
        $stmt = $PDOX->prepare("INSERT INTO badges (context_id, title) VALUES (:CID, :TITLE)");
        $stmt->execute(array(':CID' => $contextId, ':TITLE' => $title));
        return (int) $PDOX->lastInsertId();
    }

    /**
     * @param string $sha
     * @param string $bytes
     * @return string
     */
    private function diskFile($sha, $bytes)
    {
        $dir = $this->dataroot.'/'.substr($sha, 0, 2).'/'.substr($sha, 2, 2);
        mkdir($dir, 0770, true);
        $path = $dir.'/'.$sha;
        file_put_contents($path, $bytes);
        return $path;
    }

    /**
     * @param int $contextId
     * @return array|false
     */
    private function course($contextId)
    {
        global $PDOX;
        $stmt = $PDOX->prepare("SELECT * FROM lti_context WHERE context_id = :CID");
        $stmt->execute(array(':CID' => $contextId));
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        return $row === false ? false : $row;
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

    /**
     * @param \PDO $pdo
     */
    private function registerNow($pdo)
    {
        set_error_handler(function ($severity, $message) {
            if ( $severity === E_DEPRECATED && is_string($message) && strpos($message, 'sqliteCreateFunction') !== false ) {
                return true;
            }
            return false;
        });
        try {
            $pdo->sqliteCreateFunction('NOW', function () {
                return gmdate('Y-m-d H:i:s');
            });
        } finally {
            restore_error_handler();
        }
    }

    /**
     * @param string $dir
     */
    private function removeTree($dir)
    {
        if ( ! is_dir($dir) ) {
            return;
        }
        foreach ( scandir($dir) as $item ) {
            if ( $item === '.' || $item === '..' ) {
                continue;
            }
            $path = $dir.'/'.$item;
            if ( is_dir($path) ) {
                $this->removeTree($path);
            } else {
                @unlink($path);
            }
        }
        @rmdir($dir);
    }
}

class CourseDeleteFixtureConfig
{
    public $dbprefix = '';
    public $DEVELOPER = true;
    public $context_title = '';
    public $dataroot = '';
    public $hasTitle = false;

    public function hasSiteContextTitle()
    {
        return $this->hasTitle;
    }
}
