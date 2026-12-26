# Theme, images, badges, tools, and catalogs

This chapter covers the Settings tabs that dress the course and connect it to the outside world.

## Theme

Settings > Theme offers palettes such as Tsugi Blue, Django Green, Postgres Blue, Navy, Electric, Light Grey, and two high-contrast palettes. Site default keeps the site colors.

A person can still choose a high-contrast override on their own profile. The course theme is the default dress.

## Images

Settings > Images takes a PNG or JPEG. The browser crops it to the required shape and converts it to JPEG. The server checks the same limits.

- The **16×9 course image** is used on the all-courses list and can appear as the Home hero.
- The **square icon** appears on the course card and on the Home button when one is set.

Upload both if you can. A title placeholder works, and a real picture is easier to find in a list of courses.

## Configuration

Settings > Configuration holds the course title and **Allow anonymous viewing of lessons**.

Anonymous viewing lets anyone open the lessons, including people who are not logged in and people who are not in the class. The catalog can then offer a preview. Course files show Login Required, and a file URL still requires a login. Published pages are included. Unpublished pages stay closed. Discussions and external tools show Login Required. Quizzes stay closed.

Use anonymous viewing for an open course or a catalog preview. Leave it off for a closed class.

## Badges

A badge is a picture a student earns from assignment scores.

1. Upload a PNG into Files > Public. Name it with letters, numbers, and underscores.
2. Open Settings > Badges.
3. Add a badge, pick the picture, set the completion percent, and choose the assignments that count.

A completion badge can offer Add to LinkedIn when the site is configured for that. Students open Badges from the menu once you place it.

## Catalogs

Settings > Catalogs holds named JSON catalogs this course can search from a lesson. A catalog is a source of URLs, published as JSON Feed 1.1.

When you add a web link, **Search catalog** lists those catalogs. Choosing a row writes that item’s address onto the lesson and fills an empty title.

A Tsugi Video collection is one of those URLs. The address looks like `/watch/{collection}/catalog.json`. Taking the catalog off the course does not change links already saved.

## External tools

Settings > External Tools is where LTI tools join the course.

- **+ Add LTI 1.1 Tool** asks for a launch URL and a secret, plus name and email privacy.
- **+ Add LTI 1.3 Tool** is the manual form for a 1.3 tool.
- **LTI Dynamic Registration URL** starts registration from the tool’s register address. The tool is created when registration finishes.

After a tool is installed, open its test launch before you place it in a lesson. Name and email go out only when those privacy boxes are checked.

Same-server dynamic registration uses a one-time unlock code from the tenant. That path is for a tool hosted on this Tsugi.

## External links

Settings > External Links lists placements: lesson links, pages, and the rest. Use it when a tool is installed and you want to see where the course already points.

## Google Classroom

When the site is configured, Settings can connect to Google Classroom. A Classroom icon on a lesson tool installs it as a Classroom assignment. A score in Tsugi can be patched onto the Classroom submission. This is a separate connection from Google login.
