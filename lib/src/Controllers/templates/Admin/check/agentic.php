<?php
// Observed agentic-browser logins. Not an academic integrity report.

use \Tsugi\UI\Table;
use \Tsugi\Core\LTIX;
use \Tsugi\Core\AgenticBrowser;

\Tsugi\Core\LTIX::getConnection();

if ( ! \Tsugi\Services\Admin\AdminService::isAdmin() ) {
    \Tsugi\Controllers\Login::setReturnUrl(LTIX::curPageUrlFolder());
    header('Location: '.\Tsugi\Controllers\Login::loginUrl());
    return;
}

$fakePosted = $_POST['fake_agentic'] ?? null;
if ( ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && is_string($fakePosted) ) {
    if ( \Tsugi\Controllers\Tool::csrfRedirect(LTIX::curPageUrlNoQuery()) ) {
        return;
    }
    if ( AgenticBrowser::fakeAgenticCookieAllowed() ) {
        AgenticBrowser::setFakeAgenticCookie($fakePosted === 'on');
    }
    header('Location: '.LTIX::curPageUrlNoQuery());
    return;
}

header('Content-Type: text/html; charset=utf-8');

$query_parms = array();
$searchfields = array('displayname', 'email', 'agentic_json');
$orderfields = array('agentic_at', 'agentic_count', 'login_count', 'displayname', 'email');
$params = $_GET;
if ( ! isset($params['order_by']) && ! isset($params['desc']) ) {
    $params['order_by'] = 'agentic_at';
    $params['desc'] = '1';
}
$sql = "SELECT displayname, email, agentic_json, agentic_at, agentic_count, login_count
    FROM {$CFG->dbprefix}lti_user
    WHERE agentic_at IS NOT NULL";

$newsql = Table::pagedQuery($sql, $query_parms, $searchfields, $orderfields, $params);
$rows = $PDOX->allRowsDie($newsql, $query_parms);
$newrows = array();
foreach ( $rows as $row ) {
    $raw = $row['agentic_json'] ?? '';
    $pretty = is_string($raw) ? $raw : '';
    $decoded = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;
    if ( is_array($decoded) ) {
        $encoded = json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ( is_string($encoded) ) {
            $pretty = $encoded;
        }
    }
    $jsonHtml = '<details><summary>JSON</summary><pre>'
        .htmlspecialchars($pretty, ENT_QUOTES, 'UTF-8')
        .'</pre></details>';
    $newrows[] = array(
        'displayname' => $row['displayname'] ?? '',
        '_header_displayname' => 'Name',
        'email' => $row['email'] ?? '',
        '_header_email' => 'Email',
        'agent' => AgenticBrowser::agenticBrowserName($raw),
        '_header_agent' => 'Agentic browser',
        'agentic_at' => $row['agentic_at'] ?? '',
        '_header_agentic_at' => 'Most recent',
        'agentic_count' => $row['agentic_count'] ?? '',
        '_header_agentic_count' => 'Agentic logins',
        'login_count' => $row['login_count'] ?? '',
        '_header_login_count' => 'Total logins',
        'metadata' => 'JSON',
        '_html_metadata' => $jsonHtml,
        '_header_metadata' => 'Metadata',
    );
}

$OUTPUT->header();
$OUTPUT->bodyStart();
$OUTPUT->topNav();
$OUTPUT->flashMessages();
?>
<h1>Recent Agentic Browser Usage</h1>
<p>Logins and launches that identified an agentic browser. This is an observation, not an academic integrity report.</p>
<?php
$fakeOn = AgenticBrowser::fakeAgenticCookieEnabled();
$fakeCookie = htmlspecialchars(AgenticBrowser::AGENTIC_FAKE_COOKIE, ENT_QUOTES, 'UTF-8');
if ( AgenticBrowser::fakeAgenticCookieAllowed() ) {
?>
<form method="post" style="margin-bottom: 1em;">
<?= \Tsugi\Controllers\Tool::csrfField() ?>
<?php if ( $fakeOn ) { ?>
<p>This browser is pretending. The cookie <code><?= $fakeCookie ?></code> is <code>true</code>, so Tsugi treats it as a fake agentic browser.</p>
<button type="submit" class="btn btn-default" name="fake_agentic" value="off">Stop pretending</button>
<?php } else { ?>
<p>No agentic browser required. This sets <code><?= $fakeCookie ?></code> to <code>true</code> on this browser so you can test the sparkle and the login count on localhost.</p>
<button type="submit" class="btn btn-default" name="fake_agentic" value="on">Pretend this browser is agentic</button>
<?php } ?>
</form>
<?php } ?>
<?php
Table::pagedTable($newrows, $searchfields, $orderfields, false, $params);

$OUTPUT->footer();
