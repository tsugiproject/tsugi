<?php

require_once __DIR__ . '/../../include/setup_i18n.php';

use Tsugi\Blob\Access;
use Tsugi\Blob\BlobUtil;
use Tsugi\Util\PDOX;

/**
 * Single-instance store: where bytes live, when they are reused, and when
 * they are removed.
 *
 * SQLite in memory. Dataroot is a temp directory. serveContent() and
 * serveContentOld() are not called: both require a live LTI launch and
 * then exit the process. They read through openContent().
 */
class BlobInstanceTest extends \PHPUnit\Framework\TestCase
{
    private $originalCFG;
    private $originalPDOX;
    private $originalContext;
    private $originalLink;
    private $dataroot;

    protected function setUp(): void
    {
        global $CFG, $PDOX, $CONTEXT, $LINK;

        $this->originalCFG = $CFG ?? null;
        $this->originalPDOX = $PDOX ?? null;
        $this->originalContext = $CONTEXT ?? null;
        $this->originalLink = $LINK ?? null;
        $this->dataroot = null;

        if ( ! in_array('sqlite', \PDO::getAvailableDrivers(), true) ) {
            $this->markTestSkipped('pdo_sqlite is not available');
        }

        $this->boot(true);
    }

    protected function tearDown(): void
    {
        global $CFG, $PDOX, $CONTEXT, $LINK;
        $CFG = $this->originalCFG;
        $PDOX = $this->originalPDOX;
        $CONTEXT = $this->originalContext;
        $LINK = $this->originalLink;
        if ( is_string($this->dataroot) && is_dir($this->dataroot) ) {
            $this->removeTree($this->dataroot);
        }
    }

    public function testContextLaunchKeyIsTheTenantKey()
    {
        global $CFG, $PDOX;

        unset($CFG->testblobs);
        $PDOX->exec("CREATE TABLE lti_key (key_id INTEGER PRIMARY KEY, key_key TEXT)");
        $PDOX->exec("CREATE TABLE lti_context (context_id INTEGER PRIMARY KEY, key_id INTEGER)");
        $PDOX->exec("INSERT INTO lti_key (key_id, key_key) VALUES (1, '12345'), (2, 'school')");
        $PDOX->exec("INSERT INTO lti_context (context_id, key_id) VALUES (9, 1), (12345, 2)");

        $this->assertSame('12345', BlobUtil::contextLaunchKey(9));
        $this->assertTrue(BlobUtil::isTestKey(BlobUtil::contextLaunchKey(9)));
        $this->assertSame('school', BlobUtil::contextLaunchKey(12345));
        $this->assertFalse(BlobUtil::isTestKey(BlobUtil::contextLaunchKey(12345)));
        $this->assertNull(BlobUtil::contextLaunchKey(0));
        $this->assertNull(BlobUtil::contextLaunchKey(99));
    }

    public function testIsTestKeyAndUploadCap()
    {
        global $CFG, $CONTEXT;

        unset($CFG->testblobs);
        unset($CFG->dataroot);
        $this->assertTrue(BlobUtil::isTestKey('12345'));
        $this->assertFalse(BlobUtil::isTestKey('school'));
        $this->assertSame(1024 * 1024, BlobUtil::maxUploadBytes());
        $this->assertSame(1, BlobUtil::maxUpload());

        $CFG->testblobs = false;
        $this->assertFalse(BlobUtil::isTestKey('12345'));

        $CFG->testblobs = 'school.edu';
        $this->assertTrue(BlobUtil::isTestKey('school.edu'));
        $this->assertFalse(BlobUtil::isTestKey('12345'));

        $CFG->testblobs = array('alpha', 'beta');
        $this->assertTrue(BlobUtil::isTestKey('beta'));
        $this->assertFalse(BlobUtil::isTestKey('12345'));

        $CFG->testblobs = 1;
        $this->assertTrue(BlobUtil::isTestKey('12345'));
        $this->assertFalse(BlobUtil::isTestKey('school'));

        unset($CFG->testblobs);
        $this->useDataroot();
        $CONTEXT->key = '12345';
        $this->assertSame(1024 * 1024, BlobUtil::maxUploadBytes());

        $CONTEXT->key = 'school';
        $expected = min(
            BlobUtil::return_bytes(ini_get('upload_max_filesize')),
            BlobUtil::return_bytes(ini_get('post_max_size')),
            BlobUtil::return_bytes(ini_get('memory_limit'))
        );
        $this->assertSame($expected, BlobUtil::maxUploadBytes());
        $this->assertGreaterThan(0, BlobUtil::phpUploadLimitBytes());

        unset($CONTEXT->key);
        $this->assertSame(1024 * 1024, BlobUtil::maxUploadBytes());

        $this->assertSame(0, BlobUtil::return_bytes(''));
        $this->assertSame(2 * 1024 * 1024, BlobUtil::return_bytes('2M'));
        $this->assertSame(1024 * 1024 * 1024, BlobUtil::return_bytes('1G'));
        $this->assertSame(10 * 1024, BlobUtil::return_bytes('10kb'));
        $this->assertStringContainsString('12345', BlobUtil::testKeyExcludeSql('K.key_key'));
        $this->assertSame(512, BlobUtil::return_bytes('512'));

        $CFG->wwwroot = 'https://example.test/tsugi';
        $this->assertSame(
            'https://example.test/tsugi/util/blob_serve?id=42',
            BlobUtil::getAccessUrlForBlob(42)
        );
        $this->assertSame('/files/serve.php?id=42', BlobUtil::getAccessUrlForBlob(42, '/files/serve.php'));
    }

    public function testNamesFoldersAndDiskPaths()
    {
        global $CFG;

        $this->assertSame('ZIP', BlobUtil::zipOrTarKind('week.zip'));
        $this->assertSame('TAR', BlobUtil::zipOrTarKind('week.tar.gz'));
        $this->assertNull(BlobUtil::zipOrTarKind(''));
        $this->assertNull(BlobUtil::zipOrTarKind(null));
        $this->assertSame('a_b_c__d', BlobUtil::fixFileName("a/b\\c  d"));
        $this->assertSame('__x_y', BlobUtil::fixFileName("../x y\n"));

        $this->useDataroot();
        $folder = BlobUtil::getFolderName();
        $this->assertSame($this->dataroot.'/lti_files/7', $folder);
        $this->assertTrue(is_dir($this->dataroot.'/lti_files'));
        $this->assertSame($folder, BlobUtil::getFolderName());

        $sha = hash('sha256', 'folder-bytes');
        unset($CFG->dataroot);
        $this->assertFalse(BlobUtil::getBlobFolder($sha));
        $this->assertFalse(BlobUtil::mkdirSha256($sha));
        $CFG->dataroot = $this->dataroot;
        $expected = $this->dataroot.'/'.substr($sha, 0, 2).'/'.substr($sha, 2, 2);
        $this->assertSame($expected, BlobUtil::getBlobFolder($sha));
        $this->assertSame($this->dataroot.'/0a/00', BlobUtil::getBlobFolder('a'));
        $this->assertSame($expected, BlobUtil::mkdirSha256($sha));
        $this->assertTrue(is_dir($expected));

        chmod($this->dataroot, 0555);
        $this->assertFalse(BlobUtil::mkdirSha256(hash('sha256', 'no-write')));
        chmod($this->dataroot, 0770);

        $this->assertFalse(BlobUtil::absoluteBlobPathFromStored(''));
        $this->assertFalse(BlobUtil::absoluteBlobPathFromStored(null));
        $this->assertSame($this->dataroot.'/aa/bb/hash', BlobUtil::absoluteBlobPathFromStored('aa/bb/hash'));
        $this->assertSame('/already/absolute', BlobUtil::absoluteBlobPathFromStored('/already/absolute'));

        $rel = substr($sha, 0, 2).'/'.substr($sha, 2, 2).'/'.$sha;
        file_put_contents($expected.'/'.$sha, 'folder-bytes');
        $this->assertSame($expected.'/'.$sha, BlobUtil::resolveDiskBlobPath($rel));
        $this->assertSame($expected.'/'.$sha, BlobUtil::resolveDiskBlobPath($expected.'/'.$sha, true));
        $this->assertFalse(BlobUtil::resolveDiskBlobPath(''));
        $this->assertFalse(BlobUtil::resolveDiskBlobPath('/a/b'));

        $stored = '/old/tree/'.substr($sha, 0, 2).'/'.substr($sha, 2, 2).'/'.$sha;
        $this->assertSame($expected.'/'.$sha, BlobUtil::resolveDiskBlobPath($stored, true));
    }

    public function testUploadValidationHelpers()
    {
        $method = $_SERVER['REQUEST_METHOD'] ?? null;
        $post = $_POST;
        $get = $_GET;
        $files = $_FILES ?? array();
        try {
            $_SERVER['REQUEST_METHOD'] = 'POST';
            $_POST = array();
            unset($_GET[session_name()]);
            $this->assertTrue(BlobUtil::emptyPost());
            $this->assertTrue(BlobUtil::emptyPostSessionLost());
            $_GET[session_name()] = 'abc';
            $this->assertFalse(BlobUtil::emptyPostSessionLost());
            $_POST['keep'] = '1';
            $this->assertFalse(BlobUtil::emptyPost());
            $_SERVER['REQUEST_METHOD'] = 'GET';
            $_POST = array();
            $this->assertFalse(BlobUtil::emptyPost());

            $_FILES['up'] = array('error' => 1);
            $this->assertTrue(BlobUtil::uploadTooLarge('up'));
            $_FILES['up']['error'] = 0;
            $this->assertFalse(BlobUtil::uploadTooLarge('up'));
            $this->assertFalse(BlobUtil::uploadTooLarge('missing'));
        } finally {
            $this->restoreServer($method, $post, $get, $files);
        }

        $good = $this->descriptor('notes.txt', 'hello');
        $this->assertTrue(BlobUtil::validateUpload($good));
        $this->assertSame('hello', BlobUtil::uploadFileToString($good));
        $this->assertFalse(BlobUtil::uploadFileToString(array('name' => 'x.txt', 'error' => 1, 'tmp_name' => $good['tmp_name'])));
        $this->assertFalse(BlobUtil::uploadFileToString(array('name' => 'x.txt', 'error' => 3, 'tmp_name' => $good['tmp_name'])));

        $this->assertSame('General upload failure', BlobUtil::validateUpload(array(
            'name' => 'notes.txt', 'error' => 1, 'size' => 5, 'type' => 'text/plain',
        )));
        $this->assertSame('Missing file, make sure to select file(s) before pressing submit', BlobUtil::validateUpload(array(
            'name' => 'notes.txt', 'error' => 4, 'size' => 0, 'type' => 'text/plain',
        )));
        $this->assertSame('Uploaded file has no name', BlobUtil::validateUpload(array(
            'error' => 0, 'size' => 5, 'type' => 'text/plain',
        )));
        $this->assertSame('File is empty: notes.txt', BlobUtil::validateUpload(array(
            'name' => 'notes.txt', 'error' => 0, 'size' => 0, 'type' => 'text/plain',
        )));
        $this->assertSame('File suffix not allowed', BlobUtil::validateUpload($this->descriptor('app.php', '<?php')));
        $this->assertTrue(BlobUtil::validateUpload($this->descriptor('app.php', '<?php'), false));
        $this->assertSame('Upload failure=3', BlobUtil::validateUpload(array(
            'name' => 'notes.txt', 'error' => 3, 'size' => 5, 'type' => 'text/plain',
        )));

        $png = $this->descriptor('pixel.png', 'png', 'image/png');
        $this->assertTrue(BlobUtil::checkFileSafety($png));
        $png['type'] = 'text/plain';
        $this->assertSame('Content type text/plain not allowed', BlobUtil::checkFileSafety($png));
        $this->assertSame('File is empty: pixel.png', BlobUtil::checkFileSafety(array(
            'name' => 'pixel.png', 'error' => 0, 'size' => 0, 'type' => 'image/png',
        )));

        $pngPath = $this->writeBytes(base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='
        ));
        $this->assertTrue(BlobUtil::isPngOrJpeg(array('name' => 'pixel.png', 'tmp_name' => $pngPath)));
        $gifPath = $this->writeBytes(base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7'));
        $this->assertFalse(BlobUtil::isPngOrJpeg(array('name' => 'pixel.gif', 'tmp_name' => $gifPath)));
        $this->assertFalse(BlobUtil::isPngOrJpeg(array('tmp_name' => $pngPath)));
        $this->assertFalse(BlobUtil::isPngOrJpeg(array('name' => 'pixel.png')));
        @unlink($pngPath);
        @unlink($gifPath);
        @unlink($good['tmp_name']);
    }

    public function testUploadPathStoresInTheDatabaseAndReusesTheRow()
    {
        $first = $this->writeBytes('shared-bytes');
        $id = BlobUtil::uploadPathToBlob($first, 'text/plain', 'peer_submit::submit_id::-1');
        $this->assertGreaterThan(0, $id);
        $this->assertFileExists($first);
        @unlink($first);

        $sha = hash('sha256', 'shared-bytes');
        $this->assertSame($sha, $this->fileColumn($id, 'file_sha256'));
        $this->assertSame(7, (int) $this->fileColumn($id, 'context_id'));
        $this->assertSame(3, (int) $this->fileColumn($id, 'link_id'));
        $this->assertSame('text/plain', $this->fileColumn($id, 'contenttype'));
        $this->assertSame('peer_submit::submit_id::-1', $this->fileColumn($id, 'backref'));
        $this->assertNull($this->fileColumn($id, 'path'));
        $blobId = (int) $this->fileColumn($id, 'blob_id');
        $this->assertSame('shared-bytes', $this->blobContent($blobId));
        $this->assertSame(1, $this->blobCount($sha));

        BlobUtil::setBackref($id, 'peer_submit::submit_id::9');
        $this->assertSame('peer_submit::submit_id::9', $this->fileColumn($id, 'backref'));
        $this->withLink(99, function () use ($id) {
            BlobUtil::setBackref($id, 'peer_submit::submit_id::nope');
        });
        $this->assertSame('peer_submit::submit_id::9', $this->fileColumn($id, 'backref'));

        $secondPath = $this->writeBytes('shared-bytes');
        $second = BlobUtil::uploadPathToBlob($secondPath, 'text/plain');
        $this->assertGreaterThan(0, $second);
        $this->assertNotSame($id, $second);
        $this->assertSame($blobId, (int) $this->fileColumn($second, 'blob_id'));
        $this->assertSame(1, $this->blobCount($sha));
        $this->assertSame(2, $this->fileCount($sha));
        $this->assertFileExists($secondPath);
        @unlink($secondPath);
    }

    public function testUploadFileToBlobStoresReusesAndRejects()
    {
        $good = $this->descriptor('notes.txt', 'upload-bytes');
        $stored = BlobUtil::uploadFileToBlob($good, true, 'back');
        $this->assertIsArray($stored);
        $this->assertSame(hash('sha256', 'upload-bytes'), $stored[1]);
        $this->assertSame('notes.txt', $this->fileColumn($stored[0], 'file_name'));
        $this->assertSame('back', $this->fileColumn($stored[0], 'backref'));
        $this->assertSame('upload-bytes', $this->blobContent((int) $this->fileColumn($stored[0], 'blob_id')));

        $again = $this->descriptor('other.txt', 'upload-bytes');
        $reused = BlobUtil::uploadToBlob($again);
        $this->assertSame($stored[0] + 1, $reused);
        $this->assertSame(
            (int) $this->fileColumn($stored[0], 'blob_id'),
            (int) $this->fileColumn($reused, 'blob_id')
        );
        $this->assertSame(1, $this->blobCount(hash('sha256', 'upload-bytes')));

        $this->assertFalse(BlobUtil::uploadFileToBlob($this->descriptor('app.php', '<?php')));
        $this->assertFalse(BlobUtil::uploadFileToBlob(array(
            'name' => 'notes.txt', 'type' => 'text/plain', 'tmp_name' => $good['tmp_name'],
            'error' => 1, 'size' => 4,
        )));
        $this->assertFalse(BlobUtil::uploadToBlob(array(
            'name' => 'notes.txt', 'type' => 'text/plain', 'tmp_name' => $good['tmp_name'],
            'error' => 4, 'size' => 0,
        )));
        $this->assertSame(2, $this->fileCount(hash('sha256', 'upload-bytes')));
    }

    public function testDatarootUploadWritesTheHashOnceAndKeepsTestKeysInTheDatabase()
    {
        global $CONTEXT;

        $this->useDataroot();
        $source = $this->writeBytes('disk-bytes');
        $id = BlobUtil::uploadPathToBlob($source, 'text/plain');
        $sha = hash('sha256', 'disk-bytes');
        $path = $this->fileColumn($id, 'path');
        $this->assertIsString($path);
        $this->assertSame('disk-bytes', file_get_contents($path));
        $this->assertNull($this->fileColumn($id, 'blob_id'));
        $this->assertSame(0, $this->blobCount($sha));
        $this->assertFileDoesNotExist($source);

        $again = $this->writeBytes('disk-bytes');
        $second = BlobUtil::uploadPathToBlob($again, 'text/plain');
        $this->assertSame($path, $this->fileColumn($second, 'path'));
        $this->assertFileExists($again);
        $this->assertSame(0, $this->blobCount($sha));
        @unlink($again);

        $this->boot(true);
        $this->useDataroot();
        $sha = hash('sha256', 'already-db');
        $blobId = $this->insertBlob($sha, 'already-db');
        $dbSource = $this->writeBytes('already-db');
        $dbFile = BlobUtil::uploadPathToBlob($dbSource, 'text/plain');
        $this->assertSame($blobId, (int) $this->fileColumn($dbFile, 'blob_id'));
        $this->assertNull($this->fileColumn($dbFile, 'path'));
        $this->assertFileExists($dbSource);
        $this->assertFileDoesNotExist(BlobUtil::getBlobFolder($sha).'/'.$sha);
        @unlink($dbSource);

        $CONTEXT->key = '12345';
        $testSource = $this->writeBytes('test-key-bytes');
        $testId = BlobUtil::uploadPathToBlob($testSource, 'text/plain');
        $testSha = hash('sha256', 'test-key-bytes');
        $this->assertGreaterThan(0, (int) $this->fileColumn($testId, 'blob_id'));
        $this->assertNull($this->fileColumn($testId, 'path'));
        $this->assertSame('test-key-bytes', $this->blobContent((int) $this->fileColumn($testId, 'blob_id')));
        $this->assertFileExists($testSource);
        $this->assertFileDoesNotExist(BlobUtil::getBlobFolder($testSha).'/'.$testSha);
        @unlink($testSource);

        $CONTEXT->key = 'school';
        $moved = $this->descriptor('moved.txt', 'cannot-move');
        $movedId = BlobUtil::uploadFileToBlob($moved);
        $this->assertIsArray($movedId);
        $this->assertGreaterThan(0, (int) $this->fileColumn($movedId[0], 'blob_id'));
        $this->assertNull($this->fileColumn($movedId[0], 'path'));
        $this->assertSame('cannot-move', $this->blobContent((int) $this->fileColumn($movedId[0], 'blob_id')));
        $moveSha = hash('sha256', 'cannot-move');
        $this->assertFileDoesNotExist(BlobUtil::getBlobFolder($moveSha).'/'.$moveSha);
        $this->assertTrue(is_dir(BlobUtil::getBlobFolder($moveSha)));
    }

    public function testUnwritableDatarootFallsBackToTheDatabase()
    {
        $this->useDataroot();
        chmod($this->dataroot, 0555);
        $source = $this->writeBytes('fallback-bytes');
        $id = BlobUtil::uploadPathToBlob($source, 'text/plain');
        chmod($this->dataroot, 0770);
        $this->assertGreaterThan(0, $id);
        $this->assertGreaterThan(0, (int) $this->fileColumn($id, 'blob_id'));
        $this->assertNull($this->fileColumn($id, 'path'));
        $this->assertSame('fallback-bytes', $this->blobContent((int) $this->fileColumn($id, 'blob_id')));
        $this->assertFileExists($source);
        @unlink($source);
    }

    public function testDeleteRemovesTheLastDiskFileAndHonorsContext()
    {
        $this->useDataroot();
        $source = $this->writeBytes('gone-bytes');
        $id = BlobUtil::uploadPathToBlob($source, 'text/plain');
        $path = $this->fileColumn($id, 'path');
        $this->assertFileExists($path);

        $this->withContext(9, function () use ($id, $path) {
            BlobUtil::deleteBlob($id);
            $this->assertFileExists($path);
            $this->assertNotFalse($this->fileColumn($id, 'file_id'));
        });

        BlobUtil::deleteBlob($id);
        $this->assertFileDoesNotExist($path);
        $this->assertFalse($this->fileColumn($id, 'file_id'));

        $missing = $this->writeBytes('missing-bytes');
        $missingId = BlobUtil::uploadPathToBlob($missing, 'text/plain');
        $missingPath = $this->fileColumn($missingId, 'path');
        unlink($missingPath);
        BlobUtil::deleteBlob($missingId, 'admin_bypass');
        $this->assertFalse($this->fileColumn($missingId, 'file_id'));

        $keep = $this->writeBytes('keep-disk');
        $drop = $this->writeBytes('drop-disk');
        $keepId = BlobUtil::uploadPathToBlob($keep, 'text/plain');
        $dropId = BlobUtil::uploadPathToBlob($drop, 'text/plain');
        $this->withContext(9, function () use ($dropId) {
            BlobUtil::deleteBlob($dropId, 'admin_bypass');
        });
        $this->assertFalse($this->fileColumn($dropId, 'file_id'));
        $this->assertFileExists($this->fileColumn($keepId, 'path'));
        $this->assertSame('keep-disk', file_get_contents($this->fileColumn($keepId, 'path')));
    }

    public function testDeleteLeavesASharedDiskFileUntilTheLastRow()
    {
        $this->useDataroot();
        $first = BlobUtil::uploadPathToBlob($this->writeBytes('shared-disk'), 'text/plain');
        $path = $this->fileColumn($first, 'path');
        $secondSource = $this->writeBytes('shared-disk');
        $second = BlobUtil::uploadPathToBlob($secondSource, 'text/plain');
        @unlink($secondSource);

        BlobUtil::deleteBlob($first);
        $this->assertFileExists($path);
        $this->assertSame('shared-disk', file_get_contents($path));
        $this->assertFalse($this->fileColumn($first, 'file_id'));

        BlobUtil::deleteBlob($second);
        $this->assertFileDoesNotExist($path);
    }

    public function testReplaceRefusesAHashCollisionAndUnlinksOnlyTheLastMatchingFile()
    {
        $this->useDataroot();
        $id = BlobUtil::uploadPathToBlob($this->writeBytes('old-bytes'), 'text/plain');
        $oldPath = $this->fileColumn($id, 'path');
        $name = $this->fileColumn($id, 'file_name');

        $new = 'new-bytes';
        $newSha = hash('sha256', $new);
        $folder = BlobUtil::mkdirSha256($newSha);
        file_put_contents($folder.'/'.$newSha, 'corrupt');
        $blocked = BlobUtil::replaceStoredFile($id, $this->writeBytes($new));
        $this->assertSame('Could not store the replacement file', $blocked);
        $this->assertSame(hash('sha256', 'old-bytes'), $this->fileColumn($id, 'file_sha256'));
        $this->assertSame($oldPath, $this->fileColumn($id, 'path'));
        $this->assertSame('corrupt', file_get_contents($folder.'/'.$newSha));
        $this->assertSame('old-bytes', file_get_contents($oldPath));

        $this->assertTrue(BlobUtil::replaceStoredFile($id, $this->writeBytes('fresh-bytes')));
        $this->assertFileDoesNotExist($oldPath);
        $fresh = $this->fileColumn($id, 'path');
        $this->assertSame('fresh-bytes', file_get_contents($fresh));
        $this->assertSame($name, $this->fileColumn($id, 'file_name'));

        $claimed = hash('sha256', 'claimed-bytes');
        $claimedFolder = BlobUtil::mkdirSha256($claimed);
        $claimedPath = $claimedFolder.'/'.$claimed;
        file_put_contents($claimedPath, 'different-bytes');
        $odd = $this->insertFile($claimed, null, 'odd.txt', $claimedPath);
        $this->assertTrue(BlobUtil::replaceStoredFile($odd, $this->writeBytes('replaced-bytes')));
        $this->assertFileExists($claimedPath);
        $this->assertSame('different-bytes', file_get_contents($claimedPath));
        $this->assertSame(hash('sha256', 'replaced-bytes'), $this->fileColumn($odd, 'file_sha256'));
    }

    public function testMigrateLegacyContentIntoBlobBlob()
    {
        global $CFG;

        $sha = hash('sha256', 'legacy-bytes');
        $id = $this->insertLegacy($sha, 'legacy.txt', 'legacy-bytes');
        $this->assertTrue(BlobUtil::migrate($id));
        $blobId = (int) $this->fileColumn($id, 'blob_id');
        $this->assertGreaterThan(0, $blobId);
        $this->assertNull($this->fileColumn($id, 'content'));
        $this->assertSame('legacy-bytes', $this->blobContent($blobId));
        $this->assertFalse(BlobUtil::blob2blob($id));

        $otherSha = hash('sha256', 'already-there');
        $existing = $this->insertBlob($otherSha, 'already-there');
        $other = $this->insertLegacy($otherSha, 'already.txt', 'already-there');
        $this->assertTrue(BlobUtil::blob2blob($other));
        $this->assertSame($existing, (int) $this->fileColumn($other, 'blob_id'));
        $this->assertSame(1, $this->blobCount($otherSha));
        $this->assertNull($this->fileColumn($other, 'content'));

        $this->useDataroot();
        $stuck = $this->insertLegacy(hash('sha256', 'stay'), 'stay.txt', 'stay');
        $this->assertNull(BlobUtil::blob2blob($stuck));
        $this->assertSame('stay', $this->fileColumn($stuck, 'content'));
        unset($CFG->dataroot);

        $this->boot(false);
        $gone = $this->insertFile(str_repeat('a', 64), null, 'nocolumn.txt', null);
        $this->assertFalse(BlobUtil::blob2blob($gone));
        $this->assertFalse(BlobUtil::migrate($gone));
    }

    public function testBlob2FileCopiesBytesAndLeavesTheDatabaseRow()
    {
        $this->assertNull(BlobUtil::blob2file(1));

        $sha = hash('sha256', 'to-disk');
        $blobId = $this->insertBlob($sha, 'to-disk');
        $id = $this->insertFile($sha, $blobId, 'to-disk.txt', null);
        $this->useDataroot();

        $folder = $this->insertFile(hash('sha256', 'folder'), null, 'Public', null, 'inode/directory');
        $this->assertFalse(BlobUtil::blob2file($folder));

        $empty = $this->insertLegacy(hash('sha256', 'empty'), 'empty.txt', null);
        $this->assertSame(
            'Error: LOB is not a string. fi='.$empty.' bi=',
            BlobUtil::blob2file($empty)
        );

        $this->assertTrue(BlobUtil::blob2file($id));
        $path = $this->fileColumn($id, 'path');
        $this->assertSame('to-disk', file_get_contents($path));
        $this->assertNull($this->fileColumn($id, 'blob_id'));
        $this->assertSame('to-disk', $this->blobContent($blobId));
        $this->assertFalse(BlobUtil::blob2file($id));

        $legacySha = hash('sha256', 'from-row');
        $legacy = $this->insertLegacy($legacySha, 'from-row.txt', 'from-row');
        $this->assertTrue(BlobUtil::migrate($legacy, false));
        $this->assertSame('from-row', file_get_contents($this->fileColumn($legacy, 'path')));
        $this->assertNull($this->fileColumn($legacy, 'blob_id'));
        $this->assertNull($this->fileColumn($legacy, 'content'));

        $keptSha = hash('sha256', 'kept');
        $keptBlob = $this->insertBlob($keptSha, 'kept');
        $kept = $this->insertFile($keptSha, $keptBlob, 'kept.txt', null);
        $this->assertFalse(BlobUtil::migrate($kept, true));
        $this->assertSame($keptBlob, (int) $this->fileColumn($kept, 'blob_id'));
        $this->assertNull($this->fileColumn($kept, 'path'));

        chmod($this->dataroot, 0555);
        $blockedSha = hash('sha256', 'blocked');
        $blockedBlob = $this->insertBlob($blockedSha, 'blocked');
        $blocked = $this->insertFile($blockedSha, $blockedBlob, 'blocked.txt', null);
        $failed = BlobUtil::blob2file($blocked);
        chmod($this->dataroot, 0770);
        $this->assertSame('Error: migrate='.$blocked.' folder failed sha='.$blockedSha, $failed);

        $this->boot(false);
        $this->useDataroot();
        $nocolumn = $this->insertFile(str_repeat('b', 64), null, 'gone.txt', null);
        $this->assertStringContainsString('No content to migrate', BlobUtil::blob2file($nocolumn));
    }

    public function testOpenContentReadsEachHome()
    {
        $launch = $this->launch();

        $this->assertSame('File not found', Access::openContent($launch, 0));
        $this->assertSame('File not loaded', Access::openContent($launch, 999));

        $dbSha = hash('sha256', 'db-bytes');
        $dbBlob = $this->insertBlob($dbSha, 'db-bytes');
        $dbFile = $this->insertFile($dbSha, $dbBlob, 'db.txt', null);
        $fromDb = Access::openContent($launch, $dbFile);
        $this->assertSame('db-bytes', $this->readLob($fromDb));
        $this->assertSame('text/plain', $fromDb[1]);
        $this->assertNotEmpty($this->fileColumn($dbFile, 'accessed_at'));

        $this->useDataroot();
        $diskId = BlobUtil::uploadPathToBlob($this->writeBytes('disk-read'), 'text/plain');
        $fromDisk = Access::openContent($launch, $diskId);
        $this->assertSame('disk-read', $this->readLob($fromDisk));

        $relSha = hash('sha256', 'relative-bytes');
        $relFolder = BlobUtil::mkdirSha256($relSha);
        file_put_contents($relFolder.'/'.$relSha, 'relative-bytes');
        $rel = substr($relSha, 0, 2).'/'.substr($relSha, 2, 2).'/'.$relSha;
        $relId = $this->insertFile($relSha, null, 'rel.txt', $rel);
        $this->assertSame('relative-bytes', $this->readLob(Access::openContent($launch, $relId)));

        $old = '/former/root/'.substr($relSha, 0, 2).'/'.substr($relSha, 2, 2).'/'.$relSha;
        $oldId = $this->insertFile($relSha, null, 'old.txt', $old);
        $this->assertSame('relative-bytes', $this->readLob(Access::openContent($launch, $oldId)));

        $missSha = hash('sha256', 'fallback-to-blob');
        $missBlob = $this->insertBlob($missSha, 'fallback-to-blob');
        $missId = $this->insertFile($missSha, $missBlob, 'miss.txt', $this->dataroot.'/no/such/file');
        $this->assertSame('fallback-to-blob', $this->readLob(Access::openContent($launch, $missId)));

        $legacySha = hash('sha256', 'row-bytes');
        $legacy = $this->insertLegacy($legacySha, 'row.txt', 'row-bytes');
        $this->assertSame('row-bytes', $this->readLob(Access::openContent($launch, $legacy)));

        $unsafe = $this->insertLegacy(hash('sha256', 'alert(1)'), 'app.js', 'alert(1)');
        $this->assertSame('Unsafe file suffix', Access::openContent($launch, $unsafe));
        $this->assertSame('alert(1)', $this->readLob(Access::openContent($launch, $unsafe, true)));

        $nullLink = $this->insertFile(hash('sha256', 'null-link'), $this->insertBlob(hash('sha256', 'null-link'), 'null-link'), 'null.txt', null, 'text/plain', null);
        $this->assertSame('null-link', $this->readLob(Access::openContent($launch, $nullLink)));

        $launch->context->id = 99;
        $this->assertSame('File not loaded', Access::openContent($launch, $dbFile));

        $launch = $this->launch();
        $this->boot(false);
        $this->useDataroot();
        $absent = $this->insertFile(str_repeat('c', 64), null, 'absent.txt', null);
        $this->assertSame('Unable to find file contents', Access::openContent($launch, $absent));
    }

    public function testOpenContentMigratesBeforeItReads()
    {
        global $CFG;

        $this->useDataroot();
        $CFG->migrateblobs = true;
        $sha = hash('sha256', 'migrate-on-read');
        $blobId = $this->insertBlob($sha, 'migrate-on-read');
        $id = $this->insertFile($sha, $blobId, 'migrate.txt', null);
        $loaded = Access::openContent($this->launch(), $id);
        $this->assertSame('migrate-on-read', $this->readLob($loaded));
        $this->assertNull($this->fileColumn($id, 'blob_id'));
        $this->assertSame('migrate-on-read', file_get_contents($this->fileColumn($id, 'path')));
        $this->assertSame('migrate-on-read', $this->blobContent($blobId));
    }

    public function testUnlinkUnreferencedDiskLeavesAReferencedFileAndRemovesAnOrphan()
    {
        $this->useDataroot();
        $id = BlobUtil::uploadPathToBlob($this->writeBytes('still-here'), 'text/plain');
        $path = $this->fileColumn($id, 'path');
        $sha = $this->fileColumn($id, 'file_sha256');
        BlobUtil::unlinkUnreferencedDisk($path, $sha);
        $this->assertFileExists($path);
        $this->assertSame('still-here', file_get_contents($path));

        $orphanSha = hash('sha256', 'orphan-bytes');
        $folder = BlobUtil::mkdirSha256($orphanSha);
        $orphan = $folder.'/'.$orphanSha;
        file_put_contents($orphan, 'orphan-bytes');
        BlobUtil::unlinkUnreferencedDisk($orphan, $orphanSha);
        $this->assertFileDoesNotExist($orphan);
    }

    public function testPublicMethodsAreNamedInTheBlobTests()
    {
        $text = '';
        foreach ( glob(__DIR__.'/*.php') as $file ) {
            $text .= file_get_contents($file);
        }
        $skip = array('serveContent', 'serveContentOld');
        $methods = array_merge(get_class_methods(BlobUtil::class), get_class_methods(Access::class));
        foreach ( $methods as $method ) {
            if ( in_array($method, $skip, true) ) {
                continue;
            }
            $this->assertMatchesRegularExpression(
                '/::'.preg_quote($method, '/').'\s*\(/',
                $text,
                $method
            );
        }
    }

    /**
     * @param bool $legacyContent
     */
    private function boot($legacyContent)
    {
        global $CFG, $PDOX, $CONTEXT, $LINK;

        $wwwroot = (isset($CFG) && isset($CFG->wwwroot)) ? $CFG->wwwroot : 'https://example.test/tsugi';
        $dataroot = (isset($CFG) && isset($CFG->dataroot)) ? $CFG->dataroot : null;

        $CFG = new \stdClass();
        $CFG->dbprefix = '';
        $CFG->DEVELOPER = true;
        $CFG->wwwroot = $wwwroot;
        if ( is_string($dataroot) && $dataroot !== '' ) {
            $CFG->dataroot = $dataroot;
        }

        $PDOX = new PDOX('sqlite::memory:');
        $this->registerNow($PDOX);
        $PDOX->exec(
            "CREATE TABLE blob_blob (
                blob_id INTEGER PRIMARY KEY AUTOINCREMENT,
                blob_sha256 CHAR(64) NOT NULL UNIQUE,
                content BLOB,
                created_at TEXT,
                accessed_at TEXT
            )"
        );
        $content = $legacyContent ? "content BLOB," : '';
        $PDOX->exec(
            "CREATE TABLE blob_file (
                file_id INTEGER PRIMARY KEY AUTOINCREMENT,
                context_id INTEGER,
                link_id INTEGER,
                file_sha256 CHAR(64),
                file_name TEXT,
                contenttype TEXT,
                path TEXT,
                backref TEXT,
                blob_id INTEGER,
                bytelen INTEGER,
                created_at TEXT,
                accessed_at TEXT,
                $content
                deleted INTEGER
            )"
        );

        $CONTEXT = new \stdClass();
        $CONTEXT->id = 7;
        $CONTEXT->key = 'school';
        $LINK = new \stdClass();
        $LINK->id = 3;
    }

    /**
     * Production SQL calls NOW(). PHP 8.5 deprecates PDO::sqliteCreateFunction().
     *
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

    private function useDataroot()
    {
        global $CFG;
        if ( ! is_string($this->dataroot) ) {
            $this->dataroot = sys_get_temp_dir().'/tsugi-blob-instance-'.bin2hex(random_bytes(4));
            mkdir($this->dataroot, 0770, true);
        }
        $CFG->dataroot = $this->dataroot;
    }

    /**
     * @param string $bytes
     * @return string
     */
    private function writeBytes($bytes)
    {
        $path = tempnam(sys_get_temp_dir(), 'blob');
        file_put_contents($path, $bytes);
        return $path;
    }

    /**
     * @param string $name
     * @param string $bytes
     * @param string $type
     * @return array
     */
    private function descriptor($name, $bytes, $type = 'text/plain')
    {
        $path = $this->writeBytes($bytes);
        return array(
            'name' => $name,
            'type' => $type,
            'tmp_name' => $path,
            'error' => 0,
            'size' => strlen($bytes),
        );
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
            "INSERT INTO blob_blob (blob_sha256, content, created_at) VALUES (:SHA, :CONTENT, datetime('now'))"
        );
        $stmt->execute(array(':SHA' => $sha, ':CONTENT' => $content));
        return (int) $PDOX->lastInsertId();
    }

    /**
     * @param string $sha
     * @param int|null $blobId
     * @param string $name
     * @param string|null $path
     * @param string $type
     * @param int|null $linkId
     * @return int
     */
    private function insertFile($sha, $blobId, $name, $path, $type = 'text/plain', $linkId = 3)
    {
        global $PDOX, $CONTEXT;
        $stmt = $PDOX->prepare(
            "INSERT INTO blob_file
                (context_id, link_id, file_sha256, file_name, contenttype, path, blob_id, created_at)
             VALUES (:CID, :LID, :SHA, :NAME, :TYPE, :PATH, :BID, datetime('now'))"
        );
        $stmt->execute(array(
            ':CID' => $CONTEXT->id,
            ':LID' => $linkId,
            ':SHA' => $sha,
            ':NAME' => $name,
            ':TYPE' => $type,
            ':PATH' => $path,
            ':BID' => $blobId,
        ));
        return (int) $PDOX->lastInsertId();
    }

    /**
     * @param string $sha
     * @param string $name
     * @param string|null $content
     * @return int
     */
    private function insertLegacy($sha, $name, $content)
    {
        global $PDOX, $CONTEXT, $LINK;
        $stmt = $PDOX->prepare(
            "INSERT INTO blob_file
                (context_id, link_id, file_sha256, file_name, contenttype, path, blob_id, content, created_at)
             VALUES (:CID, :LID, :SHA, :NAME, 'text/plain', NULL, NULL, :CONTENT, datetime('now'))"
        );
        $stmt->execute(array(
            ':CID' => $CONTEXT->id,
            ':LID' => $LINK->id,
            ':SHA' => $sha,
            ':NAME' => $name,
            ':CONTENT' => $content,
        ));
        return (int) $PDOX->lastInsertId();
    }

    /**
     * @param int $fileId
     * @param string $column
     * @return mixed
     */
    private function fileColumn($fileId, $column)
    {
        global $PDOX;
        $stmt = $PDOX->prepare("SELECT $column AS value FROM blob_file WHERE file_id = :FID");
        $stmt->execute(array(':FID' => $fileId));
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        if ( $row === false ) {
            return false;
        }
        return $row['value'];
    }

    /**
     * @param int $blobId
     * @return string|null
     */
    private function blobContent($blobId)
    {
        global $PDOX;
        $stmt = $PDOX->prepare("SELECT content FROM blob_blob WHERE blob_id = :BID");
        $stmt->execute(array(':BID' => $blobId));
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        if ( $row === false ) {
            return null;
        }
        return (string) $row['content'];
    }

    /**
     * @param string $sha
     * @return int
     */
    private function blobCount($sha)
    {
        global $PDOX;
        $stmt = $PDOX->prepare("SELECT COUNT(*) AS count FROM blob_blob WHERE blob_sha256 = :SHA");
        $stmt->execute(array(':SHA' => $sha));
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        return (int) $row['count'];
    }

    /**
     * @param string $sha
     * @return int
     */
    private function fileCount($sha)
    {
        global $PDOX;
        $stmt = $PDOX->prepare("SELECT COUNT(*) AS count FROM blob_file WHERE file_sha256 = :SHA");
        $stmt->execute(array(':SHA' => $sha));
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        return (int) $row['count'];
    }

    /**
     * @return \stdClass
     */
    private function launch()
    {
        $launch = new \stdClass();
        $launch->context = new \stdClass();
        $launch->context->id = 7;
        $launch->context->key = 'school';
        $launch->link = new \stdClass();
        $launch->link->id = 3;
        return $launch;
    }

    /**
     * @param array|string $retval
     * @return string
     */
    private function readLob($retval)
    {
        $this->assertIsArray($retval);
        $lob = $retval[0];
        if ( is_resource($lob) ) {
            $data = stream_get_contents($lob);
            fclose($lob);
            return (string) $data;
        }
        return (string) $lob;
    }

    /**
     * @param int $contextId
     * @param callable $fn
     */
    private function withContext($contextId, $fn)
    {
        global $CONTEXT;
        $saved = $CONTEXT->id;
        $CONTEXT->id = $contextId;
        try {
            $fn();
        } finally {
            $CONTEXT->id = $saved;
        }
    }

    /**
     * @param int $linkId
     * @param callable $fn
     */
    private function withLink($linkId, $fn)
    {
        global $LINK;
        $saved = $LINK->id;
        $LINK->id = $linkId;
        try {
            $fn();
        } finally {
            $LINK->id = $saved;
        }
    }

    /**
     * @param mixed $method
     * @param array $post
     * @param array $get
     * @param array $files
     */
    private function restoreServer($method, $post, $get, $files)
    {
        if ( $method === null ) {
            unset($_SERVER['REQUEST_METHOD']);
        } else {
            $_SERVER['REQUEST_METHOD'] = $method;
        }
        $_POST = $post;
        $_GET = $get;
        $_FILES = $files;
    }

    /**
     * @param string $dir
     */
    private function removeTree($dir)
    {
        if ( ! is_dir($dir) ) {
            return;
        }
        @chmod($dir, 0770);
        $items = scandir($dir);
        if ( ! is_array($items) ) {
            return;
        }
        foreach ( $items as $item ) {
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
