
How to Test The Blob Storage
----------------------------

Blob Storage is pretty complex since Tsugi supports three ways to store blobs.

* Multi instance store in the database (blob_file)
* Single instance store in the database (blob_blob)
* Single instance store in the file system


Every uploaded file has information like MIME type, file name, etc. in a row
in the blob_file table.

Since we regularly clean out the 12345 key, that key stays in `blob_blob`
even when `$CFG->dataroot` is set. Current installs have no `content` column
on `blob_file`. Override which keys stay in `blob_blob` with:

    $CFG->testblobs = false;  // 12345 uses dataroot when dataroot is set
    $CFG->testblobs = array('12345', '678910');  // These keys stay in blob_blob
    $CFG->testblobs = '12345'; // Same as the default when testblobs is unset

Files folders (`contenttype` `inode/directory`) are not blobs. They have no
`path` and no `blob_id`. `clean_dataroot_blobs.php` does not remove them.
Stranded `blob_file` rows are covered in `README.md` (`clean_unreferenced.php`).


Whether blobs are in the database or on disk is controlled by:

    $CFG->dataroot = '/Users/csev/tsugi_blobs';

The default for this is `false` so blobs are stored in the database.


Test Harness
------------

The easiest way to test the blob store is to use the blob sample code from:

    https://github.com/tsugiproject/tsugi-php-samples

Check it out and install it per its instructions.

Test Scenario
-------------

You will need to look at the database to verify your tests.  Having a relatively empty
makes it easier.

Start with the defaults, dont set either `testblobs` or `dataroot`.

Make two copies of a file with different names.

* Run the test harness and launch the Blob tool - you are in the 12345 key.
* Upload both files and verify that there are two rows in `blob_file` sharing one
`blob_id`, and one row in `blob_blob`. There is no `content` column on `blob_file`.
* Look at each of the files in the browser and verify they both work
* Delete both files and verify that the `blob_file` rows are gone

Then set:

    $CFG->testblobs = false;  // 12345 is no longer kept in blob_blob on purpose

Do not set `$CFG->dataroot`.

* Upload both files again.  There should be two rows in `blob_file` with `path`
null and the same `blob_id`. `blob_blob` should have one row for that id.
* Look at each of the files in the browser and verify they both work
* Navigate to `admin/blob-maint` and run (you should not find any un referenced blobs)

    php clean_blob_blob.php

    This is a dry run, use 'php clean_blob_blob.php remove' to actually remove the rows.
    # orphan blob_blob rows found=0 delete=0

* Delete both files and verify that the `blob_file` rows are gone - but the `blob_blob`
row is still there!
* Navigate to `admin/blob-maint` and run (you should see the unreferenced blob)

    php clean_blob_blob.php
    This is a dry run, use 'php clean_blob_blob.php remove' to actually remove the rows.
    DELETE blob_blob blob_id=5 9dad808bd56037d66276e679f7401c08e8723603627abf8f2f7d63b5ff214fb7
    # orphan blob_blob rows found=1 delete=1

* This should *not* delete the blob - to do so, run:

    php clean_blob_blob.php remove
    This IS NOT A DRILL!
    ...
    DELETE blob_blob blob_id=5 9dad808bd56037d66276e679f7401c08e8723603627abf8f2f7d63b5ff214fb7
    # orphan blob_blob rows found=1 delete=1

* Check in `blob_blob` and make sure the row is not there.

Now set `$CFG->dataroot` and leave `testblobs` false.

* Upload both files again.  There should be two rows in `blob_file` with the same
`path` and a null `blob_id`. Nothing new should land in `blob_blob`. The path is
the sha-256 of the file:

    /Users/csev/tsugi_blobs/9d/ad/9dad808b...

* Check if the file exists and compare it to the original uploaded file.

* Look at each of the files in the Tsugi Blob Tool UI and verify they both work

* Navigate to `admin/blob-maint` and run (you should not find any unreferenced files)

    php clean_dataroot_blobs.php
    This is a dry run, use 'php clean_dataroot_blobs.php remove' to actually remove the files.
    # folders scan=2 skip=0 rm=0
    # files scan=1 skip=0 good=1 rm=0

* Delete both files in the UI and verify that the `blob_file` rows are gone - but the file
on disk is still there!
* Navigate to `admin/blob-maint` and run (you should see the unreferenced file)

    php clean_dataroot_blobs.php
    This is a dry run, use 'php clean_dataroot_blobs.php remove' to actually remove the files.
    rm /Users/csev/tsugi_blobs/9d/ad/9dad808bd56037d66276e679f7401c0....
    # folders scan=2 skip=0 rm=0
    # files scan=1 skip=0 good=0 rm=1

* This should *not* delete the file - to do so, run:

    php clean_dataroot_blobs.php remove
    This IS NOT A DRILL!
    ...
    rm /Users/csev/tsugi_blobs/9d/ad/9dad808bd56037d66276e679f7401c08e8723603627abf8f2f7d63b5ff214fb7
    rmdir /Users/csev/tsugi_blobs/9d/ad
    rmdir /Users/csev/tsugi_blobs/9d
    # folders scan=2 skip=0 rm=2
    # files scan=1 skip=0 good=0 rm=1

* Check to make sure the file (and folders) are not there.



