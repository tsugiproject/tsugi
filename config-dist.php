<?php
// Configuration file - copy from config-dist.php to config.php
// and then edit.  Since config.php has passwords and other secrets
// never check config.php into a source repository

use \Tsugi\Util\U;

// uncomment for 500 error debugging during early install steps
/*
function __the_end(){
    if(($err=error_get_last()))
        die('<pre>'.print_r($err,true).'</pre>');
}
register_shutdown_function('__the_end');
*/

// If this file is symbolically linked you'll need to manually define the absolute path,
// otherwise this will resolve incorrectly.

$dirroot = realpath(dirname(__FILE__));

// New for 2021 - We may need to do some tweaking before the autoloader wakes up
// So we need to add this require to config.php before requiring autoload.php

// Prior to 21-Jan-2026, this was:
// require_once $dirroot."/vendor/tsugi/lib/include/pre_config.php";
require_once $dirroot."/lib/include/pre_config.php";

// Activate the autoloader...
$loader = require_once($dirroot."/vendor/autoload.php");

// If we just are using Tsugi but not part of another site
$apphome = false;
// $apphome = "https://www.tsugicloud.org";
// $apphome = "http://localhost:8888/tsugi-org";

// Set the path to the Tsugi folder without a trailing slash
if ( $apphome ) {
    $wwwroot = $apphome . '/tsugi';
} else if ( U::get($_SERVER,'SERVER_PORT') == 8888 ) {
    $wwwroot = 'http://localhost:8888/tsugi'; // Mac XAMP
} else {
    $wwwroot = "http://localhost/tsugi";
}
// Once you are on a real server delete the above if statement
// and set the wwwroot directly.  This must be the actual URL used
// on the Internet for LTI signatures to compute correctly
// $wwwroot = "https://www.tsugicloud.org/tsugi";
// $wwwroot = "https://fb610139.ngrok.io/tsugi";  // To test with ngrok

// We store the configuration in a global object
// Additional documentation on these fields is in the docblocks
// on Tsugi\Config\ConfigInfo.
// https://tsugiproject.github.io/tsugi/classes/Tsugi-Config-ConfigInfo.html
unset($CFG);
global $CFG;
$CFG = new \Tsugi\Config\ConfigInfo($dirroot, $wwwroot);
unset($wwwroot);
unset($dirroot);
$CFG->loader = $loader;
$embedded_layout = (bool) $apphome;
if ( $apphome ) {
    $CFG->apphome = $apphome; // Embedded Tsugi
}
unset($apphome);

// If the web server is NOT behind a reverse proxy, you may optionally wish
// to ignore forwarded IP headers such as x-forwarded-for and variations by
// setting this to false. This will help to preserve authenticity of IPs by
// only trusting IP addresses directly seen by the server.
//
// Never set this to false if you ARE behind a reverse proxy, otherwise all
// requests will appear to originate from the same IP address (the proxy).
//
// If behind a reverse proxy, set to `true`:
//     $CFG->trust_forwarded_ip = true; // (default)
//
// If not using a reverse proxy, set to `false`:
//     $CFG->trust_forwarded_ip = false;

// Database connection information to configure the PDO connection
// You need to point this at a database with an account and password
// that can create tables.   To make the initial tables go into Admin
// to run the upgrade.php script which auto-creates the tables.
$CFG->pdo       = getenv('TSUGI_PDO') ?: 'mysql:host=127.0.0.1;dbname=tsugi';
// $CFG->pdo       = getenv('TSUGI_PDO') ?: 'mysql:host=127.0.0.1;port=8889;dbname=tsugi'; // MAMP
$CFG->dbuser    = getenv('TSUGI_DB_USER') ?: 'ltiuser';
$CFG->dbpass    = getenv('TSUGI_DB_PASS') ?: 'ltipassword';

// Sometimes the PDO constructor call needs additional parameters
// $CFG->pdo_options = array(\PDO::MYSQL_ATTR_SSL_CA => './BaltimoreCyberTrustRoot.crt.pem'))
$CFG->pdo_options  = false;

// These URLs are used in your app store, they are optional but
// strongly recommended - you can borrow from the samples below
// for some wording - but be honest in your pages.  These will
// be necessary when/if you integrate with Google Classroom
// so you might as well make them now :)
// $CFG->privacy_url = 'https://www.tsugicloud.org/services/policies/privacy';
// $CFG->sla_url = 'https://www.tsugicloud.org/services/policies/service-level-agreement';
// Tools to hide in the store for non-admin users.  Each tool sets their status
// in their register.php with a line like:
//     "tool_phase" => "sample",
// If this is false, then all tools are shown.
$CFG->storehide = false; // A regex like - '/dev/sample|test|beta/';

// You can use the CDN copy of the static content - it is the
// default unless you override it.
// $CFG->staticroot = 'https://static.tsugi.org';

// If you check out a copy of the static content locally and do not
// want to use the CDN copy (perhaps you are on a plane or are otherwise
// not connected) use this configuration option instead of the above:
// $CFG->staticroot = 'http://localhost/tsugi-static';  // For normal
// $CFG->staticroot = 'http://localhost:8888/tsugi-static';   // For MAMP

// The slow_query setting indicated when we want PDOX to log a query for
// being too slow.  Set to -1 to log all queries.
$CFG->slow_query = 10.0;   //  Set to zero for no logging at all

// The dbprefix allows you to give all the tables a prefix
// in case your hosting only gives you one database.  This
// can be short like "t_" and can even be an empty string if you
// can make a separate database for each instance of TSUGI.
// This allows you to host multiple instances of TSUGI in a
// single database if your hosting choices are limited.
$CFG->dbprefix  = '';

// This is the PW that you need to access the Administration
// features of this application. It can be the plaintext password
// or a sha256 hash of the admin password.  Please don't use either
// the 'tsugi' or the sha256 of 'tsugi' example values below.
$CFG->adminpw = getenv('TSUGI_ADMIN_PW') ?: false;
// $CFG->adminpw = 'tsugi';
// $CFG->adminpw = 'sha256:9c0ccb0d53dd71b896cde69c78cf977acbcb36546c96bedec1619406145b5e9e';

// Optional: only these Google emails may unlock admin (default false = any email).
// $CFG->adminemails = array('you@umich.edu');

// Theme Tsugi to your institutions colors. If not set, default colors will be used.
/*$CFG->theme = array(
    "primary" => "#0D47A1", //default color for nav background, splash background, buttons, text of tool menu
    "secondary" => "#EEEEEE", // Nav text and nav item border color, background of tool menu
    "text" => "#111111", // Standard copy color
    "text-light" => "#5E5E5E", // A lighter version of the standard text color for elements like "small"
    "font-url" => "https://fonts.googleapis.com/css?family=Muli:400,900", // Optional custom font url for using Google fonts
    "font-family" => "'Muli', sans-serif", // Font family
    "font-size" => "14px", // This is the base font size used for body copy. Headers,etc. are scaled off this value
);*/
// $CFG->theme_base = "#0d47a1"; // Tsugi Blue
// $CFG->theme_dark_mode = false;

// If we are running Embedded Tsugi we need to set the
// "course title" for the course that represents
// the "local" students that log in through Google.
// $CFG->context_title = "Web Applications for Everybody";

// Site-menu waffle (tsugi-courses). Leave false in production until there is
// more than one course to switch between. Course-nav editing is separate.
// $CFG->show_courses_widget = true;
// Legacy: $CFG->setExtension('show_courses_widget', true);

// Instructor home: "Add Course" when the user may create one, otherwise
// "Apply to add course". Off leaves both links out. Separate from the waffle.
// $CFG->allow_course_create = true;

// Course catalog link in the courses waffle footer. Catalog itself is public.
// $CFG->show_course_catalog = true;
// Legacy: $CFG->setExtension('show_course_catalog', true);

// Where the Home brand (and Exit course) go. Any URL. Unset = apphome, then wwwroot.
// $CFG->home_path = $CFG->apphome;
// $CFG->home_path = $CFG->wwwroot;
// $CFG->home_path = 'https://example.com/';
// Legacy: $CFG->setExtension('home_path', $CFG->apphome);

// Temporary ReqScope dump at /reqscope and tool/reqscope. Remove around December 2026.
// /admin lists this with the QA settings when it is on.
// $CFG->setExtension('reqscope_debug', true);

// If we are going to use the lessons tool and/or badges, we need to
// create and point to a lessons.json file
// $CFG->lessons = $CFG->dirroot.'/../lessons.json';

// Student View inbox. {user} is the inbox name, such as nancy-drew-11565.
// $CFG->mailinator_template = 'https://www.mailinator.com/v4/public/inboxes.jsp?to={user}';

// Lessons discussion links open the discussions controller.
// Set true in dev to send those links through an LTI launch of tool/tdiscus instead.
// $CFG->setExtension('discussion_lti_launch', true);

// Classroom icons on file-based lessons ($CFG->lessons, no course manifest).
// False hides the link and assignment install icons. Manifest courses are unchanged.
// Course and module install icons are only shown on a manifest course.
// $CFG->setExtension('lessons_global_classroom', false);

// If we are going to use the Topics section, we need to create and
// point to the topics.json file
// $CFG->topics = $CFG->dirroot.'/../topics.json';

// YouTube playlist ID - when set, added to watch URLs so the full playlist appears
// $CFG->youtube_playlist = 'PLlRFEj9h3CjHjgV3xeKMJGj7HHoQhCQZ';
// This allows you to include various tool folders.  These are scanned
// for register.php, database.php and index.php files to do automatic
// table creation as well as making lists of tools in various UI places
// such as ContentItem.
//
// 1) Standalone Tsugi (default): admin/, mod/, and tool/ under this checkout.
// 2) Embedded Tsugi: set $apphome near the top of this file; then $embedded_layout is true
//    and we use ../tools and ../mod (sibling folders next to this tsugi/ tree).
//
// To add more roots (e.g. samples), extend $CFG->tool_folders after the embedded block.
// These are loaded in order - in the case of duplicates, last wins
$CFG->tool_folders = array("mod", "admin", "tool");
$CFG->install_folder = $CFG->dirroot.'/mod';

if ( $embedded_layout ) {
    $CFG->tool_folders = array("../tools", "../mod", "admin", "tool");
    $CFG->install_folder = $CFG->dirroot.'/../mod';
}
// Set to true to redirect to the upgrading.php script
// Also copy upgrading-dist.php to upgrading.php and add your message
$CFG->upgrading = false;

// This is how the system will refer to itself.
$CFG->servicename = 'TSUGI';
$CFG->servicedesc = false;

// If the launch experiences an error and there is not return_url in the launch, the user
// is sent to this URL with a detail= parameter
// $CFG->launcherror = "https://www.tsugi.org/launcherror";
// $CFG->launcherror = $CFG->apphome . "/launcherror";

// Define the default language for the site
$CFG->lang='en';

// Information on the owner of this system and whether we
// allow folks to request keys for the service
$CFG->ownername = false;  // 'Charles Severance'
$CFG->owneremail = false; // 'csev@example.com'
$CFG->providekeys = false;  // true
$CFG->autoapprovekeys = false; // A regex like - '/.+@gmail\\.com/'

// Go to https://console.developers.google.com/apis/credentials
// create a new OAuth 2.0 credential for a web application,
// get the key and secret, and put them here:
$CFG->google_client_id = false; // '96041-nljpjj8jlv4.apps.googleusercontent.com';
$CFG->google_client_secret = false; // '6Q7w_x4ESrl29a';

// QA back doors. Names start with qa_. Never enable these on a production
// system. /admin shows a warning when any of them are on.
//
// Simulated Google site login (no Google account).
// /login/simulate is always HTTP 403 unless qa_demo_login is true AND
// qa_demo_secret is a non-empty string.
$CFG->qa_demo_login = false;
$CFG->qa_demo_secret = false; // 'a-long-random-string' or 'sha256:...';

// LTI Advantage token grants fetch the tool jwks_uri over HTTPS and refuse
// loopback, private, and reserved addresses. Set true only on a development
// machine so a local tool can publish its key set on this host.
$CFG->qa_allow_local_jwks = false;

// Google OAuth redirect URI configuration
// If you want explicit control over the redirect URI, set this to match exactly
// what you configure in Google's OAuth console (Authorized redirect URIs).
// If not set, the redirect URI is automatically constructed from $wwwroot.
//
// $CFG->google_login_redirect = false; // Use automatic construction (default)
// $CFG->google_login_redirect = 'https://local.ca4e.com/login'; // Explicit redirect URI

// This is a legacy backwards compatibility.   In the round-trip to Google it used to
// come back login.php after login was successful - If this is true, we come back
// to /login. Set this to false if Google's Authorized redirect URI is still login.php.
// Both URLs are served by the Login controller.
// Note: This is ignored if $google_login_redirect is set above.
$CFG->google_login_new = true;
$CFG->login_return_url = false;

// Defaults to $CFG->apphome if defined and $CFG->wwwroot if that is not defined or false
$CFG->logout_return_url = false;

// Go to https://console.developers.google.com/apis/credentials
// Create and configure an API key and enter it here
$CFG->google_map_api_key = false; // 'Ve8eH490843cIA9IGl8';

$CFG->google_translate = false;

// Enable service worker for push notifications and offline support
// When set to true, enables the service worker registration script in the page footer.
// The service worker is required for web push notifications to work.
// Defaults to false. Set to true to enable service worker functionality.
// Note: You must also configure VAPID keys for push notifications to work.
// $CFG->service_worker = false;

// Notification de-duplication time window (in seconds)
// When two notifications with the same dedupe_key are created for the same user
// within this time window, the second will update the first instead of creating
// a new notification.
// Defaults to 900 seconds (15 minutes). Set to 0 to disable de-duplication.
// $CFG->notification_dedupe_window = 900;

// Notification expiration period (in days)
// Notifications older than this number of days will be automatically deleted
// during opportunistic cleanup operations. Cleanup runs when notifications are
// accessed, but at most once per hour to avoid performance impact.
// Defaults to 30 days (1 month). Set to 0 to disable expiration.
// $CFG->notification_expiration_days = 30;

// VAPID keys for push notifications
// VAPID (Voluntary Application Server Identification) keys are required for web push notifications.
// These keys identify your server to push notification services.
//
// To generate VAPID keys:
// 1. Use an online generator: https://giga.tools/developer-tools/vapid-key-generator
// 2. Or use Node.js: npm install -g web-push && web-push generate-vapid-keys
// 3. Or use the PHP script: php scripts/generate-vapid-keys.php
//
// See docs/vapid.md for detailed instructions and alternatives.
//
// The vapid_subject should be a mailto: URL with your email address.
// This is used to identify your server to push notification services.
//
// $CFG->vapid_public_key = false; // 'BKx...long_base64_string...';
// $CFG->vapid_private_key = false; // 'xYz...long_base64_string...';
// $CFG->vapid_subject = false; // 'mailto:admin@example.com';

// Site navigation (enclosing application, not Tsugi core)
//
// On cookie-session pages (admin, login, settings, and any page that defines
// COOKIE_SESSION before loading config.php), Output::topNav() builds the top
// menu in this order:
//   (1) $CFG->top_menu_callback when set and callable
//   (2) $CFG->defaultmenu when it is a MenuSet
//   (3) Navigation stored via $OUTPUT->topNavSession() (legacy nav.php pattern)
//   (4) Output::defaultMenuSet() (generic Tsugi menu)
//
// Set top_menu_callback in your site config (e.g. tsugi_settings.php included
// from config.php) or in this file. The callback must return
// a \Tsugi\UI\MenuSet. Tsugi does not load buildmenu.php or other site files
// itself — only your callback does.
//
// Example (WA4E-style site with buildmenu.php next to the tsugi/ folder):
// $CFG->top_menu_callback = function() {
//     global $CFG;
//     $buildmenu = $CFG->dirroot.'/../buildmenu.php';
//     if ( ! file_exists($buildmenu) ) {
//         return false;
//     }
//     require_once $buildmenu;
//     return buildMenu();
// };
//
// Controlling the navigation menu using $CFG->defaultmenu or $OUTPUT->topNavSession()
// Are less reliable that top_menu_callback and sites should move towards
// from these options and towards $CFG->top_menu_callback to insure the top
// menu works across lti launches, login/logout etc.

// If these are not set, the auto expiration scripts in admin/expire-maint
// do nothing.  You can still manually expire data in the admin UI without
// these values. There are software enforced mimimums for these values so you don't
// inadvertently wipe out your whole database using either the auto expire
// scripts or the admin expiry UI.
// $CFG->expire_pii_days = 150;  // Three months  (minimum 20)
// $CFG->expire_user_days = 400;  // One year (minimum 40)
// $CFG->expire_context_days = 600; // 1.5 Years (minimum 60)
// $CFG->expire_tenant_days = 800; // Two years (minimum 80)

// Indicate whether the PHP on this server wants to verify SSL or not
// It seems that PHP > 7 and curl > 7.53 or above want this to be true
// The legacy value for this was false
$CFG->verifypeer = false;

// Legacy: Link Accounts feature (unify) - no longer implemented.
// Previously allowed linking LTI-launched users to site-wide login.
$CFG->unify = false;

// Badge generation settings - once you set these values to something
// other than false and start issuing badges - don't change these or
// existing badge images that have been downloaded from the system
// will be invalidated.
$CFG->badge_encrypt_password = false; // "somethinglongwithhex387438758974987";
$CFG->badge_assert_salt = false; // "mediumlengthhexstring";

// Email address for Open Badges 2.x issuer (required field for OB2 compliance)
// If not set, defaults to "badge_issuer_email_not_set@example.com"
// $CFG->badge_issuer_email = "info@py4e.com";

// LinkedIn organization/company page URL (optional)
// If set, displays a LinkedIn link on badge pages
// $CFG->linkedin_url = "https://www.linkedin.com/company/py4e/";

// OB3 DataIntegrityProof signing (required for 1EdTech OB3 certification)
// Keygen requires PHP gmp or bcmath extension. Install if needed: apt-get install php-gmp (or php-bcmath)
// Run: php scripts/badge_ob3_keygen.php from tsugi directory, then add the output to config.php
// $CFG->badge_ob3_secret_key = "base64-encoded-64-byte-secret-key";
// $CFG->badge_ob3_verification_method_id = "https://yoursite.com/tsugi/assertions/issuer.json#key-0";

// This folder contains the badge images - This example
// is for Embedded Tsugi and the badge images are in the
// parent folder.
// $CFG->badge_path = $CFG->dirroot . '/../bimages';
// $CFG->badge_url = $CFG->apphome . '/bimages';

// Sets the default locale for users without a locale
// in the launch or in the browser
// If you want to change this and test using the test harness, make sure
// to clear out the '12345' data in Admin in order to make sure the lti_user
// table does not override the new value for this.
// $CFG->fallbacklocale = 'de_DE';

// When this is true it enables a Developer test harness that can launch
// tools using LTI.  It allows quick testing without setting up an LMS
// course, etc.  If this is on, developer-oriented menus and adminstrator
// menus will feature prominently in the UI.  In production, this should be
// set to false so these non-end-user features are less prominent in the
// navigation.
$CFG->DEVELOPER = true;

// Database upgrade posts one unauthenticated JSON beacon to www.tsugi.org
// (site host, service name, owner, Tsugi version, database version). No passwords.
// Set this to false to skip that post. A failed post does not fail the upgrade.
// php upgrade.php beacon still runs the upgrade and sends the beacon
// at the end when this is false. Send Beacon in the admin console
// sends one report without running an upgrade.
// $CFG->beacon = false;
// Send the beacon to another server. /api/beacon/upgrade is added if needed.
// Null keeps www.tsugi.org. False, or any other non-string, skips the post.
// $CFG->upgrade_report_url = 'http://localhost:8888/tsugi-org';
// $CFG->upgrade_report_url = false;

// Is this is true, Tsugi will do a translation log into the table
// tsugi_string while the application is being executed.  This allows
// you to see all of messages that go through the translation methods
// __() and _m() - It can help make translations more complete.
// $CFG->checktranslation = true;

// If you set $CFG->dataroot to a writeable folder, Tsugi will store blobs on disk
// instead of the database using the following folder / file pattern
//     tsugi_blobs/1f/84/00001754/1f84ab151...56a
//     tsugi_blobs/67/fb/00001754/67fba23c8...123b
// The folders are based on the sha256 of file contents

// A normal setup - make sure the folder is writable by the web server,
// backed up and not in the document root hierarchy.
//    mkdir /backedup/tsugi_blobs
// You can turn this on and off (false or unset means store in the database)
// $CFG->dataroot = '/backedup/tsugi_blobs';

// An array of keys that go into blob_blob regardless of the setting of
// dataroot for easy removal, you can override this.  Default if not
// set is that the 12345 key goes into blob_blob regardless. Change this
// to false to store 12345 blobs in the dataroot.
// $CFG->testblobs = array('12345');
// $CFG->testblobs = false;

// It is important to note that changing dataroot does not migrate the data.
// Tsugi stores the blob path in the blob_file table.  Data uploaded to a blob
// will stay there and data uploaded to a path will stay there regardless of
// this setting.  There will are separate migration processes to move data
// between stores - see tsugi/admin/blob-maint for more detail.

// This turns on auto-migration as blobs are accessed
// $CFG->migrateblobs = true;

// You can set dataroot to a temporary folder for dev but never for production
/*
if ( $CFG->DEVELOPER && ! isset($CFG->dataroot) ) {
    $tmp = sys_get_temp_dir();
    if (U::strlen($tmp) > 1 && substr($tmp, -1) == '/') $tmp = substr($tmp,0,-1);
    $CFG->dataroot = $tmp . '/tsugi_blobs';
}
*/

// Shared secret for encrypting LTI secrets in the session, signing OIDC state,
// and related tokens. Not a login cookie.
$CFG->cookiesecret = 'warning:please-change-cookie-secret-a289b543';
$CFG->cookiepad = '390b246ea9';

// HMAC secret for student MCP tokens. Dedicated key: do not reuse cookiesecret.
// Shorter than 32 characters, or a value that starts with "warning:", is refused.
$CFG->mcp_secret = 'warning:please-change-mcp-secret';

// Where the bulk mail comes from - should be a real address with a wildcard box you check
$CFG->maildomain = false; // 'mail.example.com';
$CFG->mailsecret = 'warning:please-change-mailsecret-92ds29';
$CFG->maileol = "\n";  // Depends on your mailer - may need to be \r\n

// Optional Amazon SES (async-aws/ses). When ses_region is set, use SES; else PHP mail().
// See docs/ses.md for setup. From address must be a verified SES identity.
$CFG->ses_region = false; // 'us-east-1'
$CFG->ses_key = false;    // optional; omit for IAM role / default credential chain
$CFG->ses_secret = false;
// From / Reply-To for all transports (SES and PHP mail()). From must be a
// verified SES identity when using SES. Reply-To can be any inbox you monitor.
$CFG->mail_from = false;      // defaults to no-reply@$CFG->maildomain
$CFG->mail_reply_to = false;  // optional
// Example:
// $CFG->mail_from = 'C Programming for Everybody <no-reply@cc4e.com>';
// $CFG->mail_reply_to = 'cc4e@dr-chuck.com';
// Configuration Set name so bounce/complaint events reach SNS → {apphome}/ses/sns
$CFG->ses_configuration_set = false; // 'tsugi-mail' (used for transactional; bulk falls back here)
// Optional separate Configuration Set for sendBulk() traffic
$CFG->ses_configuration_set_bulk = false; // 'tsugi-mail-bulk'

// Set the nonce clearing factor and expiry time
$CFG->noncecheck = 100;
$CFG->noncetime = 1800;

// This is used to make sure that our constructed session ids
// based on resource_link_id, oauth_consumer_key, etc are not
// predictable or guessable.   Just make this a long random string.
// See LTIX::getCompositeKey() for detail on how this operates.
$CFG->sessionsalt = "warning:please-change-sessionsalt-89b543";

// Timezone
$CFG->timezone = 'Pacific/Honolulu'; // Nice for due dates

// Effectively an "airplane mode" for the application.
// Setting this to true makes it so that when you are completely
// disconnected, various tools will not access network resources
// like Google's map library and hang.  Also the Google login will
// be faked.  Don't run this in production.

$CFG->OFFLINE = false;

// IMS says that resource_link_id, lti_message_type, and lti_version are required fields,
// and IMS certification fails if we allow a valid launch when either
// of these are not sent (even though in many instances, an application
// can happily do what it needs to do without them).
// Set these to true to make launches fail when either/both are not sent.
$CFG->require_conformance_parameters = true;

// Since IMS certification is capricious at times and has bugs or bad assumptions,
// set this when running certification
$CFG->certification = false;

// A consumer may pass both the LTI 1 lis_outcome_service_url
// and the LTI 2 custom_result_url; in this case we have to decide which
// to use for the gradeSend service.  The LTI 1 method is more established...
$CFG->prefer_lti1_for_grade_send = true;

// 1EdTech Personal Needs & Preferences (PNP) on LTI 1.3 launches.
// The @ sign is a placeholder for the launch user guid, or the email (see below).
// When this is empty, launches omit the PNP claim.
// $CFG->lti_pnp_baseurl = 'https://pnp.amp-up.io/ims/afapnp/v1p0/users/@/activities/default/afapnprecords';
$CFG->lti_pnp_baseurl = false;

// Normally @ is the user guid from the LTI launch. For a dev or test server it
// can be simpler to use the email, so a tester can recreate a user on an
// empty system. Leave this false in production. If the launch does not
// release an email, @ stays the user guid. Has no effect when lti_pnp_baseurl
// is empty.
// $CFG->lti_pnp_use_email = true;
$CFG->lti_pnp_use_email = false;

// On a Mac localhost, if you have git installed, you should be able to
// use the auto-install with no further configuration.

// On Windows, to run the automatic install of modules:
// (1) Make sure Git is installed (https://git-scm.com/download/win
// Maybe also install a GIT GUI https://git-scm.com/downloads/guis
// (2) Open "cmd" and type "git --version"
// this should give you the current version of git. If this fails
// then git is not setup in your path
// (Control Panel > System and Security > System > Advanced System Settings > Environment Variables)
// (3) Then here in "config.php":
// $CFG->git_command = 'git';

// In order to run git from the a PHP script, we may need a setuid version
// of git - example commands if you are not root:
//
//    cd /home/csev
//    cp /usr/bin/git .
//    chmod a+s git
//
// If you are root, your web area and git must belong to the user that owns
// the web process.  You can check this using:
//
// apache2ctl -S
//  ..
//  User: name="www-data" id=33
//  Group: name="www-data" id=33
//
// cd /var/www/html
// chown -R 33:33 site-folder
// chown 33:33 /home/csev/git
//
// This of course is something to consider carefully.
// $CFG->git_command = '/home/csev/git';

// By default tools and tusgi are auto-upgraded to the master branch,
// but you can override this on a repo by repo basis in the following
// array - if you remove an entry from this array the next auto-update
// will switch back to master.
$CFG->branch_override = array(
    // "https://github.com/tsugiproject/tsugi.git" => "beta",
);

// Should we record launch activity - multi-bucket lossy historgram
$CFG->launchactivity = true;

// See if our apphome folder has any opinions about settings and fall back to this
// folder's version
if ( isset($CFG->apphome) && $CFG->apphome ) {
    $tsugi_settings = $CFG->dirroot."/../tsugi_settings.php";
    if ( file_exists($tsugi_settings) ) {
        require_once $tsugi_settings;
    }
} else { 
    $tsugi_settings = $CFG->dirroot."/tsugi_settings.php";
    if ( file_exists($tsugi_settings) ) {
        require_once $tsugi_settings;
    }
}

// See if our installation has some extra settings stashed somewhere
$extra_settings = false;
if ( is_string($extra_settings) && file_exists($extra_settings) ) {
    require_once $extra_settings;
}

// Store sessions in memcache - this seems like the fastest, best, and simplest
// way when running on AWS.  There are two approaches - choose one.

// $CFG->memcache = 'tcp://memcache-tsugi.4984vw.cfg.use2.cache.amazonaws.com:11211';
if ( isset($CFG->memcache) && U::strlen($CFG->memcache) > 0 ) {
    ini_set('session.save_handler', 'memcache');
    ini_set('session.save_path', $CFG->memcache);
}

// Note no "tcp://" for the memcached version of the url
// $CFG->memcached = 'memcache-tsugi.4984vw.cfg.use2.cache.amazonaws.com:11211';
if ( isset($CFG->memcached) && strlen($CFG->memcached) > 0 ) {
    ini_set('session.save_handler', 'memcached');
    ini_set('session.save_path', $CFG->memcached);
    // https://github.com/php-memcached-dev/php-memcached/issues/269
    ini_set('memcached.sess_locking', '0');
}

// Redis sessions configuration
// $CFG->redis = 'tcp://localhost:6379?auth=addYourRedisPasswordHere';
if ( isset($CFG->redis) AND strlen($CFG->redis) > 0 ) {
   ini_set('session.save_handler', 'redis');
   ini_set('session.save_path', $CFG->redis);
}

// Store sessions in a database -  Keep this false until the DB upgrade
// has run once or you won't be able to get into the admin. The
// connection used should should be a different database or at
// least a different connection since the Symfony PdoSessionHandler
// messes with how the connection handles transactions for its own purposes.
// $CFG->sessions_in_db = false;
if ( isset($CFG->sessions_in_db) && $CFG->sessions_in_db ) {
    $session_save_pdo = new PDO($CFG->pdo, $CFG->dbuser, $CFG->dbpass);
    $session_save_pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    session_set_save_handler(
        new \Symfony\Component\HttpFoundation\Session\Storage\Handler\PdoSessionHandler(
            $session_save_pdo,
            array('db_table' => $CFG->dbprefix . "sessions")
        )
    );
}

// Leave these here
require_once $CFG->dirroot."/lib/include/setup.php";
require_once $CFG->dirroot."/lib/include/lms_lib.php";
// No trailing tag to avoid inadvertent white space
