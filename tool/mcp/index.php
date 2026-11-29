<?php

require_once __DIR__ . '/../config.php';

use Tsugi\Controllers\Tool;
use Tsugi\Core\LTIX;
use Tsugi\Mcp\Identity;
use Tsugi\Mcp\Token;

LTIX::requireData();

$student = Identity::launchIsStudent();
$subject = $student ? Identity::launchSubject() : null;
$secretReady = Token::secret() !== null;
$mcpUrl = Token::audience();

if ( $student && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['issue']) ) {
    if ( Tool::csrfRedirect(addSession($CFG->wwwroot . '/tool/mcp/index.php')) ) {
        return;
    }
    $issued = Identity::issueFromLaunch();
    if ( $issued === null ) {
        $_SESSION['error'] = __('A token could not be issued for this launch.');
        unset($_SESSION['mcp_token']);
    } else {
        $_SESSION['mcp_token'] = $issued;
        $_SESSION['success'] = __('Token created. Copy it now. It expires in seven days.');
    }
    header('Location: ' . addSession($CFG->wwwroot . '/tool/mcp/index.php'));
    return;
}

$issued = null;
if ( $student && isset($_SESSION['mcp_token']) && is_array($_SESSION['mcp_token']) ) {
    $saved = $_SESSION['mcp_token'];
    $savedToken = $saved['token'] ?? null;
    $savedExp = $saved['expires_at'] ?? null;
    if ( is_string($savedToken) && $savedToken !== '' && is_numeric($savedExp) ) {
        $issued = array(
            'token' => $savedToken,
            'expires_at' => (int) $savedExp,
        );
    }
}

$OUTPUT->header();
$OUTPUT->bodyStart();
$OUTPUT->topNav();
$OUTPUT->flashMessages();

echo '<div class="container" style="max-width: 42rem; padding-top: 1rem;">' . "\n";
echo '<h1>' . htmlent_utf8(__('MCP')) . '</h1>' . "\n";

if ( ! $student ) {
    echo '<p>' . htmlent_utf8(__('Students in this course can open this tool and create a token for an AI assistant. The token lasts seven days and can only ask who the student is in this course.')) . '</p>' . "\n";
    echo '<p>' . htmlent_utf8(__('Instructors do not create tokens here.')) . '</p>' . "\n";
    mcp_url_block($mcpUrl);
    echo '</div>' . "\n";
    $OUTPUT->footer();
    return;
}

echo '<p>' . htmlent_utf8(__('MCP lets an AI assistant call a small Tsugi tool on your behalf. This page creates a token the assistant sends with those calls. The token names you and this course, and it can only read that identity.')) . '</p>' . "\n";

if ( $subject instanceof Identity ) {
    echo '<p><strong>' . htmlent_utf8(__('This token is for')) . '</strong><br>' . "\n";
    echo htmlent_utf8($subject->displayname) . '<br>' . "\n";
    echo htmlent_utf8($subject->title) . '</p>' . "\n";
} else {
    echo '<div class="alert alert-warning">' . htmlent_utf8(__('Open this tool from a course you belong to. A token needs that course and your launch identity.')) . '</div>' . "\n";
}

if ( ! $secretReady ) {
    echo '<div class="alert alert-warning">' . htmlent_utf8(__('This Tsugi installation has not configured MCP signing.')) . '</div>' . "\n";
} else if ( $subject instanceof Identity ) {
    echo '<form method="post" action="' . htmlspecialchars(addSession($CFG->wwwroot . '/tool/mcp/index.php'), ENT_QUOTES, 'UTF-8') . '">' . "\n";
    echo Tool::csrfField();
    echo '<button type="submit" class="btn btn-primary" name="issue" value="1">' . htmlent_utf8(__('Generate token')) . '</button>' . "\n";
    echo '</form>' . "\n";
}

if ( is_array($issued) ) {
    $expires = gmdate('Y-m-d H:i', $issued['expires_at']) . ' UTC';
    echo '<h2>' . htmlent_utf8(__('Your token')) . '</h2>' . "\n";
    echo '<p>' . htmlent_utf8(__('Expires')) . ' ' . htmlent_utf8($expires) . '</p>' . "\n";
    echo '<label for="mcp-token" class="control-label">' . htmlent_utf8(__('Token')) . '</label>' . "\n";
    echo '<textarea id="mcp-token" class="form-control" rows="5" readonly spellcheck="false" autocomplete="off">';
    echo htmlspecialchars($issued['token'], ENT_QUOTES, 'UTF-8');
    echo '</textarea>' . "\n";
    echo '<p style="margin-top: 0.5rem;"><button type="button" class="btn btn-default" id="mcp-copy">' . htmlent_utf8(__('Copy token')) . '</button> ';
    echo '<span id="mcp-copy-status" role="status"></span></p>' . "\n";
}

mcp_url_block($mcpUrl);
mcp_cursor_block($mcpUrl);

echo '<div class="alert alert-danger">' . "\n";
echo '<p><strong>' . htmlent_utf8(__('This token is a password for your Tsugi identity.')) . '</strong></p>' . "\n";
echo '<ul>' . "\n";
echo '<li>' . htmlent_utf8(__('Do not share it, commit it to source control, or paste it into an AI conversation.')) . '</li>' . "\n";
echo '<li>' . htmlent_utf8(__('Put it in an environment variable and let the MCP client read that variable.')) . '</li>' . "\n";
echo '<li>' . htmlent_utf8(__('It expires seven days after it is created. Come back to this course page to create another one.')) . '</li>' . "\n";
echo '</ul>' . "\n";
echo '</div>' . "\n";
echo '</div>' . "\n";

if ( is_array($issued) ) {
    echo <<<'HTML'
<script>
document.getElementById('mcp-copy').addEventListener('click', function () {
    var el = document.getElementById('mcp-token');
    var status = document.getElementById('mcp-copy-status');
    el.focus();
    el.select();
    var done = function () { status.textContent = 'Copied'; };
    if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(el.value).then(done).catch(function () {
            document.execCommand('copy');
            done();
        });
    } else {
        document.execCommand('copy');
        done();
    }
});
</script>
HTML;
}

$OUTPUT->footer();

/**
 * @param string $mcpUrl
 */
function mcp_url_block($mcpUrl) {
    echo '<h2>' . htmlent_utf8(__('MCP server')) . '</h2>' . "\n";
    if ( $mcpUrl === '' ) {
        echo '<p>' . htmlent_utf8(__('The server URL is not configured.')) . '</p>' . "\n";
        return;
    }
    echo '<p><code>' . htmlent_utf8($mcpUrl) . '</code></p>' . "\n";
}

/**
 * @param string $mcpUrl
 */
function mcp_cursor_block($mcpUrl) {
    $sample = $mcpUrl !== '' ? $mcpUrl : 'https://example.example/tsugi/mcp';
    $json = json_encode(array(
        'mcpServers' => array(
            'tsugi' => array(
                'url' => $sample,
                'headers' => array(
                    'Authorization' => 'Bearer ${env:TSUGI_MCP_TOKEN}',
                ),
            ),
        ),
    ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    if ( ! is_string($json) ) {
        return;
    }
    echo '<h2>' . htmlent_utf8(__('Cursor')) . '</h2>' . "\n";
    echo '<ol>' . "\n";
    echo '<li>' . htmlent_utf8(__('Copy the token into an environment variable named TSUGI_MCP_TOKEN. Do not put the token in the JSON file.')) . '</li>' . "\n";
    echo '<li>' . htmlent_utf8(__('Add this to .cursor/mcp.json in a project, or to ~/.cursor/mcp.json for every project.')) . '</li>' . "\n";
    echo '<li>' . htmlent_utf8(__('Reload MCP servers. Ask the agent, "Who am I in Tsugi?"')) . '</li>' . "\n";
    echo '</ol>' . "\n";
    echo '<pre class="pre-scrollable">' . htmlent_utf8($json) . '</pre>' . "\n";
}
