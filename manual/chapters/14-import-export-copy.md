# Import, export, copy, and delete

These four tabs move a course, or retire it.

## Import a Common Cartridge

Settings > Import accepts an IMS Common Cartridge, `.imscc` or `.zip`. The upload can bring files, pages, quizzes, web links, LTI links, discussions, and the outline.

1. Upload the cartridge.
2. Tsugi holds the file for up to one hour.
3. Choose **Add this import to the course's content**, or **Delete this course's content before importing**.
4. Import all modules, or select the modules you want.
5. Confirm if you chose to empty the course first.

Delete-before-import is the dangerous option. The confirmation asks you to type the site domain, the course title, and the member count.

A cartridge exported from localhost may carry localhost URLs. Those addresses will not open from a cloud LMS.

## Export a Common Cartridge

Settings > Export downloads a cartridge. Choose the LMS that will use it:

- Generic (CC 1.2)
- Canvas (CC 1.2)
- Sakai (CC 1.2)
- Tsugi (CC 1.2)
- Generic (CC 1.1)
- Moodle (CC 1.1)

Generic (CC 1.2) is a standards-only cartridge. Generic (CC 1.1) and Moodle are that same Generic content as Common Cartridge 1.1. Tsugi and Canvas share Canvas’s cartridge format. When the destination LMS is not on the list, use a Generic format.

You can download all modules, or any combination. Native quizzes that appear in Lessons are packaged as QTI. Quizzes that are not in the outline stay out of the cartridge.

Canvas does not implement pattern match. A Canvas export writes those questions as fill in the blank.

## Lessons JSON

The Lessons author screen can export the stored outline, export Lessons JSON v2, or import a `lessons.json` file. That path is for the outline document. It is separate from Common Cartridge.

A file-based site course can export Lessons JSON v2 for reading. It still does not become authorable in the browser.

## Course copy

Settings > Course Copy copies content into this course from the site course, or from another course you own.

1. Choose the source course.
2. Pick the modules.
3. Add them, or delete this course’s content first.

Copy uses the same module picker as import. Treat delete-before-copy with the same care.

## Delete the course

Settings > Delete hides the course from course lists, the catalog, and new launches. You are sent back to the app home. An administrator can permanently remove it later.

Delete does not immediately erase pages, files, quizzes, resource links, grade-book results, membership, lessons, images, or published badges. Those stay until an administrator clears deleted courses.

The site home course cannot be deleted.

To delete, type the site domain, the course title, and the member count. Delete stays disabled until all three match exactly.

## A safe order

If you are rebuilding a course from a cartridge:

1. Export the current course, if anything in it matters.
2. Import into a fresh course when you can.
3. Use delete-before-import only when this course is the one you mean to empty.
