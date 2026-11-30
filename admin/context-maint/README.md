# Context trash

Settings delete sets `lti_context.deleted` and `deleted_at`. The course leaves the normal lists. Its `blob_file` rows stay, including Files folders (`inode/directory`). Nothing in the product clears that flag except the admin screen.

The screen is **Context Trash Can** at `/admin/trash/`.

* **Restore** sets `deleted` back to 0 and clears `deleted_at`.
* **Purge** asks for the context id, then calls `CourseDelete::purge()`. That deletes the course's file rows and folder rows, deletes its messages, clears `context_id` on minted badges, and deletes the `lti_context` row. The site home course can be restored and cannot be purged.

View Contexts lists courses that are not soft-deleted. An LTI launch of a soft-deleted course still finds the same row and does not restore it.

## empty_trash_context.php

Permanently deletes courses that have been in the trash for at least N days. The default is 90. Dry run unless you pass `remove`. The site home course is skipped. A real run waits ten seconds and checks each row again, so a course restored during the wait is left alone.

```bash
cd /path/to/tsugi/admin/context-maint
php empty_trash_context.php              # dry run, 90 days
php empty_trash_context.php 30           # dry run, 30 days
php empty_trash_context.php remove       # purge at 90 days
php empty_trash_context.php 30 remove    # purge at 30 days
```

`days` and `remove` can be in either order. `days` must be at least 1.

This only selects rows that are still in `lti_context` with `deleted = 1` and a `deleted_at` older than the cutoff. Folder rows whose course was deleted without `purge()` have a null `context_id` and are not in this list. Remove those with `admin/blob-maint/clean_unreferenced_folders.php`. See [`../blob-maint/README.md`](../blob-maint/README.md).
