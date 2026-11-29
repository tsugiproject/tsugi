<?php

namespace Tsugi\Mcp;

use Tsugi\Controllers\Tool;

/**
 * The token page shared by tool/mcp and the course controller.
 *
 * The caller has already established the session. This class reads that
 * session and ignores posted user, course, and tenant ids.
 */
class Page {

    /**
     * Render the page, or return a URL to redirect to after a token is issued.
     *
     * @param string $returnUrl Absolute URL of this same door, session id included
     * @return string|null Redirect target, or null when the page was rendered
     */
    public static function handle(string $returnUrl) {
        $student = Identity::launchIsStudent();
        $subject = $student ? Identity::launchSubject() : null;
        $secretReady = Token::secret() !== null;

        if ( $student && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['issue']) ) {
            if ( ! Tool::checkCsrf() ) {
                return $returnUrl;
            }
            $issued = Identity::issueFromLaunch();
            if ( $issued === null || ! $subject instanceof Identity ) {
                $_SESSION['error'] = __('A token could not be issued for this launch.');
                unset($_SESSION['mcp_token']);
            } else {
                $_SESSION['mcp_token'] = array(
                    'token' => $issued['token'],
                    'expires_at' => $issued['expires_at'],
                    'user_id' => $subject->userId,
                    'context_id' => $subject->contextId,
                );
                $_SESSION['success'] = __('Token created. Copy it now. It expires in seven days.');
            }
            return $returnUrl;
        }

        self::render($returnUrl, $student, $subject, $secretReady);
        return null;
    }

    /**
     * @param Identity|null $subject
     */
    private static function render(string $returnUrl, bool $student, $subject, bool $secretReady) {
        global $OUTPUT;

        $mcpUrl = Token::audience();
        $issued = self::savedToken($subject);

        $OUTPUT->header();
        $OUTPUT->bodyStart();
        $OUTPUT->topNav();
        $OUTPUT->flashMessages();

        echo '<div class="container" style="max-width: 42rem; padding-top: 1rem;">' . "\n";
        echo '<h1>' . htmlent_utf8(__('MCP')) . '</h1>' . "\n";

        if ( ! self::hasUser() ) {
            echo '<p>' . htmlent_utf8(__('Log in, open a course you belong to, and come back to this page to create a token.')) . '</p>' . "\n";
            self::urlBlock($mcpUrl);
            echo '</div>' . "\n";
            $OUTPUT->footer();
            return;
        }

        if ( ! $student ) {
            echo '<p>' . htmlent_utf8(__('Students in this course can open this page and create a token for an AI assistant. The token lasts seven days and can only ask who the student is in this course.')) . '</p>' . "\n";
            echo '<p>' . htmlent_utf8(__('Instructors do not create tokens here.')) . '</p>' . "\n";
            self::urlBlock($mcpUrl);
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
            echo '<div class="alert alert-warning">' . htmlent_utf8(__('Open this page from a course you belong to. A token needs that course and your account in it.')) . '</div>' . "\n";
        }

        if ( ! $secretReady ) {
            echo '<div class="alert alert-warning">' . htmlent_utf8(__('This Tsugi installation has not configured MCP signing.')) . '</div>' . "\n";
        } else if ( $subject instanceof Identity ) {
            echo '<form method="post" action="' . htmlspecialchars($returnUrl, ENT_QUOTES, 'UTF-8') . '">' . "\n";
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

        self::urlBlock($mcpUrl);
        self::cursorBlock($mcpUrl);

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
    }

    /**
     * A saved token is shown only for the same user and course.
     *
     * @param Identity|null $subject
     * @return array{token: string, expires_at: int}|null
     */
    private static function savedToken($subject) {
        if ( ! $subject instanceof Identity ) {
            return null;
        }
        if ( ! isset($_SESSION['mcp_token']) || ! is_array($_SESSION['mcp_token']) ) {
            return null;
        }
        $saved = $_SESSION['mcp_token'];
        $token = $saved['token'] ?? null;
        $exp = $saved['expires_at'] ?? null;
        if ( ! is_string($token) || $token === '' || ! is_numeric($exp) ) {
            return null;
        }
        if ( (int) ($saved['user_id'] ?? 0) !== $subject->userId ) {
            return null;
        }
        if ( (int) ($saved['context_id'] ?? 0) !== $subject->contextId ) {
            return null;
        }
        return array(
            'token' => $token,
            'expires_at' => (int) $exp,
        );
    }

    private static function hasUser() {
        global $USER;
        if ( is_object($USER) && (int) ($USER->id ?? 0) > 0 ) {
            return true;
        }
        return false;
    }

    /**
     * @param string $mcpUrl
     */
    private static function urlBlock($mcpUrl) {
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
    private static function cursorBlock($mcpUrl) {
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
}
