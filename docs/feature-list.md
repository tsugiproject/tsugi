# Feature list

A checklist for a live or recorded Tsugi demo. Each bullet is something you can show. Items marked **when configured** appear only after that integration is turned on for the site.

A course you create inside Tsugi is a manifest course. A site can also run one file-based `lessons.json`. Both are real. Plus always uses the manifest course.

## Getting in

- Google login, then the course list
- Create a course and open its home
- Course switcher widget, once the course has more than one membership
- An LTI launch from an LMS opens that tool, or Plus, in its own session
- Profile
- Logout

## Course home

- Instructor layout: hero, a page, a file, the month calendar, the due list, and a note to self
- Due list keeps the latest late item and the next upcoming ones, with View all for the rest
- A student can hide the due list; today's item stays on the calendar
- Student View (green frame): the student due list, and the instructor note and settings gear stay off that view
- Leave Student View returns to the instructor, note still there

## Student Features

Open Student View, or log in as a student. The instructor gear is a different control. A student cannot rearrange the course.

- Home button, always upper left. It shows the course icon when one is set, plus the Home label the instructor chose, and it returns to this course's home.
- Home settings, the gear on Home. It only changes what this person sees.
- Show or hide each block the instructor placed: the course image, the calendar, the due list, the note to self, and each page or file on Home
- Hide every block and the page says to open the gear to bring them back
- When the instructor offers two or more reading views, pick Default, Card View, Content, or Outline. That pick becomes the one Lessons link in the menu. Until they pick, the menu stays on the default.
- Show progress checkboxes. The boxes sit on readings, media, quizzes, and tools, and Mark this done is remembered across Card View, Content, and Outline. The instructor can turn the boxes off for the whole course in Navigation.
- A note to self, up to 500 characters, stored for this person in this course

## Lessons

Three views of the same outline. Students see one link: the default view, or another view they pick on Home. Card View is the default when none is marked.

- Card View, Content, and Outline
- Late, Up next, and Completed on the outline and on Content
- Author: add a module, reorder, expand and collapse, save or discard
- Item types: heading, web link, page, file, discussion, Quiz1 quiz, LTI tool
- Web-link kinds: reference, video, slides, assignment, solution
- Video can carry a YouTube id and a Kaltura id. A Tsugi Video is a different kind of link: the course lists that collection's catalog, Search catalog on the item writes the embed address and fills an empty title, and the student plays that same address. The Tsugi Video section at the end is the other half of this.
- Open a link in a new window, the same window, a modal, or embedded
- Pick a page, a file, a quiz, or an already-installed tool from the course
- Search a JSON catalog the course has listed. The lesson stores the chosen item's address, not the catalog address.
- Import and export `lessons.json`, including the v2 export
- Put a due date on a lesson item; apply weekly due dates
- Anonymous lessons: anyone can read the outline, including from the catalog preview. Files, discussions, and tools ask for login. Quizzes stay closed.

## Pages

- Create, edit, and publish
- Mark a main page and a front page
- History, and restore an earlier version
- An unpublished page stays off the student view and off MCP

## Files

- Folders, upload, replace, and delete
- Student: the folder students browse
- Public: not listed for students; anyone with the link can open it. Badge PNGs live here.
- Private: instructors only, including a direct link
- An HTML file asks you to type "I am sure" before it is served

## Quizzes

Quiz1 is the course quiz editor. The store entry named Quizzes is Gift, a separate LTI tool.

- Six question types: one answer, several answers, true/false, essay, fill in the blank, pattern match
- Create the sample quiz that has all six
- Take, view, and print
- Automatic score, with an essay left for manual grading
- The grade book shows that percent
- Import questions from GIFT or QTI, and export either format
- A due date shows on Home, the calendar, Content, Outline, and Student View

## Discussions

- The course discussions list
- A lesson discussion launches the Threaded Discussion tool
- A thread written in the tool shows in the course list, and the other way around

## Assignments, calendar, and announcements

- Assignments list, from lesson items marked as assignments
- Calendar month, and the full due list (View all on Home)
- Post an announcement, edit the title, mark it read
- Previously seen count after it is marked read

## Grade book

- A student sees their own grades
- Class grades, and one activity across students
- Click a grade and store a new point total
- Student progress
- On a Plus course: server grade, server updated time, and the error when a send failed
- Grade book log on a Plus course: line-item creates and score posts

## Roster

- People in the course
- An instructor can mark a membership deleted, and clear that flag
- On a Plus course, a Roster log: last pull, errors, and Refresh now
- Plus pulls the LMS roster after launch (about every 5 minutes for an instructor)

## Navigation

Settings → Navigation.

- Home label, always upper left. Avatar menu always on the right.
- Place a tool upper left, upper right, or in the avatar menu. Widgets only go left or right.
- Instructor only hides an item from students
- Student View and Settings stay in the avatar menu for instructors
- Add a nav link to a module, a web link, a discussion, an LTI tool, a quiz, a page, or a file
- A web link or an LTI tool in the menu can open in a new window or a modal
- Lessons views: one default, others available, and an instructor-only test link
- Leave course closes the window. Exit course returns to the site home.

## Catalog

- Public catalog cards, with an image or a title placeholder
- Enrolled and other courses on separate tabs when you have both
- Join a listed course
- A course with anonymous lessons can offer a preview
- Settings → Catalogs: a name and a URL for each JSON catalog this course searches from a lesson. A Tsugi Video collection is one of those URLs.
- Admin → Course Catalog: which courses are listed

## Course settings

- Theme, course images, and the course title
- Badges: a PNG in Public, a completion percent, and the assignments that count. Completion badges can offer Add to LinkedIn.
- External tools: add an LTI 1.1 or 1.3 tool, name and email privacy, a test launch, deep link, and a privacy launch
- Same-server dynamic registration with a one-time unlock code
- External links
- Import an IMS Common Cartridge (`.imscc` or `.zip`): files, pages, quizzes, web links, LTI links, discussions, and the outline
- Export: Generic (CC 1.2), Canvas (CC 1.2), Sakai (CC 1.2), Tsugi (CC 1.2), Generic (CC 1.1), Moodle (CC 1.1)
- Course copy
- Delete, after typing the confirmation
- Allow anonymous viewing of lessons

## Tsugi Plus

One LMS course, taught inside Tsugi. The LMS keeps the roster, the grade columns, and the notifications.

- Admin turns Plus on for the tenant, with an optional time zone
- Dynamic registration places a resource link titled Tsugi Plus
- Canvas developer-key JSON, when Plus is on and the unlock code is set
- Deep link → Other launches shows Tsugi Plus on that tenant
- First launch creates the course and opens it. An iframe launch offers a button that opens a real window.
- A second Plus link in the same LMS course opens that same Tsugi course
- Leave course closes the window
- Roster pull, then the people list and the Roster log
- A grade column appears when the first result is stored, or from Manage grade book before anyone has scored
- The course-navigation link itself is not a grade column
- A numeric score is posted up. Released grades send; an unreleased grade stays local.
- The due date goes out with the column, and a later due-date edit updates it
- Grade book shows server grade, and the Grade book log shows what was sent

## Tool store

No site login. Try It picks an identity and runs the tool in the frame.

- Quizzes (Gift): configure a quiz, take it, send a grade
- Peer-Graded Dropbox: configure, student upload, peer rating, gallery
- Threaded Discussion: add a thread
- Visit URL: open a page and record that the student went
- MCP: the student token page for an LTI launch
- Deep link a tool into a course
- **When configured:** Install in Google Classroom from a store card

## MCP

The assistant talks to `/mcp`. The student decides what it can see.

- A student launch shows Generate, then Show token after they type the acknowledgement
- Share this course, and unshare it. The token is the person; each course is shared on its own.
- An instructor launch has no token and no share box
- `ping` with no token
- With the token: who am I, which courses I shared, published pages, files a student can open, the outline, and the due list
- Private files and unpublished pages stay out
- A past quiz with no score is Late on that due list; a scored quiz is not

## Badges, notifications, map, analytics

- Course badge list, and earning one from assignment scores
- **When configured:** Open Badges 2.0 and 3.0 assertion URLs, and Add to LinkedIn
- Admin → Badges Awarded
- Notifications, including the nav widget
- **When configured:** browser web push (VAPID)
- Map of the class
- Analytics for a file or a tool link

## Google Classroom

**When configured.** Google login and Classroom are two connections on the same account.

- Settings → Connect to Google Classroom
- A Classroom icon on a lesson tool installs it as a Classroom assignment
- The student opens that assignment already logged into Tsugi
- A score in Tsugi is patched onto the Classroom submission
- The grade book can show that the Classroom grade was sent

## Admin

Unlock the console, then:

- Edit Site Config
- Course Catalog
- Organizations: a tree under a tenant, a child org, place a course on an org, and move the course and the child out before delete
- Access keys: a tenant for Canvas, Sakai, Moodle, Brightspace, Blackboard, or manual; Plus and time zone; one-time unlock code; dynamic registration
- Client ID Check: duplicate issuer, client id, and deployment id
- Platform snapshots
- Key requests and approve a key
- Permissions: grant, revoke, and applications
- Users, profiles, and recent logins
- Contexts, membership, a context mailing list, and bulk mail to a context
- Context trash
- Data expiry: old logins, and PII
- Activity, and launch activity
- Mail: a test message, bulk campaigns, suppressed addresses, the sent log, and SES events **when configured**
- Installed modules
- Upgrade database
- Send beacon
- BLOB status, move blobs, and clean unreferenced blobs
- Keyset (the public JWKS)

Leave these off a product demo unless someone asks: session cache, object cache, encrypt/decrypt, nonces, database size, GUID status, PHP info, remove 12345 data, and remote Tsugi tools.

## Also on a configured site

- **When configured:** Stripe Checkout from Profile, which extends supporter time
- **When configured:** Amazon SES as the outbound mailer, with the SES event list under Admin → Mail

## Tsugi Video

Tsugi Video is its own site. A lesson does not launch it. In the course, Settings → Catalogs holds the collection catalog. In the lesson author, Search catalog picks one finished video, and the item keeps that video's embed address. Opening the item plays it the same way as any other web link: a new window, the same window, a modal, or embedded.

- On the video site, the Library has a JSON Catalog link for the collection you have open. The address looks like `/watch/{collection}/catalog.json` and stays put as videos are added, reordered, or replaced.
- That list is public. It contains finished videos only, in playlist order. Each row's address is `/embed/{collection}/{key}`.
- Watch, embed, the collection playlist, and the catalog need no login
- One catalog opens straight into the video list. Several catalogs ask which one first. The box filters on title and description.
- Choosing a row writes the embed address onto the lesson item and fills the title when the title is still empty
- Taking the catalog off the course does not change links already saved. Course copy and a Common Cartridge export carry those video addresses, and the catalog list comes along as course metadata.
- The embed page is the player, with captions when that video has them
- On the video site, when the recording has time: sign in, open a collection, upload or process `media.yaml`, wait until the job is finished, and show a caption track
