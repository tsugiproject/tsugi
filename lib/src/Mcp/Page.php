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
        $subject = $student ? Identity::launchView() : null;
        $secretReady = Token::secret() !== null;
        $post = $student && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';

        if ( $post && isset($_POST['issue']) ) {
            if ( ! Tool::checkCsrf() ) {
                return $returnUrl;
            }
            $issued = Identity::issueFromLaunch();
            $subject = Identity::launchView();
            if ( $issued === null || ! is_array($subject) ) {
                $_SESSION['error'] = __('A token could not be issued for this launch.');
                unset($_SESSION['mcp_token']);
            } else {
                $_SESSION['mcp_token'] = array(
                    'token' => $issued['token'],
                    'expires_at' => $issued['expires_at'],
                    'user_id' => $subject['user_id'],
                );
                $_SESSION['success'] = __('Token created. Copy it now. It expires in seven days.');
            }
            return $returnUrl;
        }

        if ( $post && isset($_POST['save_share']) ) {
            if ( ! Tool::checkCsrf() ) {
                return $returnUrl;
            }
            $share = isset($_POST['share']) && (string) $_POST['share'] === '1';
            if ( ! Identity::shareFromLaunch($share) ) {
                $_SESSION['error'] = __('This course could not be updated.');
            } else if ( $share ) {
                $_SESSION['success'] = __('This course is shared with MCP.');
            } else {
                $_SESSION['success'] = __('This course is no longer shared with MCP.');
            }
            return $returnUrl;
        }

        self::render($returnUrl, $student, $subject, $secretReady);
        return null;
    }

    /**
     * @param array{
     *   session_type: string,
     *   user_id: int,
     *   displayname: string,
     *   key_id: int,
     *   context_id: int,
     *   title: string,
     *   shared: bool
     * }|null $subject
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
            echo '<p>' . htmlent_utf8(__('Students create one token for themselves, then choose which courses that token can see. The token lasts seven days.')) . '</p>' . "\n";
            echo '<p>' . htmlent_utf8(__('Instructors do not create tokens here.')) . '</p>' . "\n";
            self::urlBlock($mcpUrl);
            echo '</div>' . "\n";
            $OUTPUT->footer();
            return;
        }

        echo '<p>' . htmlent_utf8(__('MCP lets an AI assistant call a small Tsugi tool on your behalf. The token is you. It is not tied to one course. In each course you want the assistant to see, check Share this course with MCP.')) . '</p>' . "\n";

        if ( is_array($subject) ) {
            echo '<p><strong>' . htmlent_utf8(__('This token is for')) . '</strong><br>' . "\n";
            echo htmlent_utf8($subject['displayname']) . '</p>' . "\n";
            echo '<p><strong>' . htmlent_utf8(__('This course')) . '</strong><br>' . "\n";
            echo htmlent_utf8($subject['title']) . '</p>' . "\n";
        } else {
            echo '<div class="alert alert-warning">' . htmlent_utf8(__('Open this page from a course you belong to. A token needs your account in that course.')) . '</div>' . "\n";
        }

        if ( ! $secretReady ) {
            echo '<div class="alert alert-warning">' . htmlent_utf8(__('This Tsugi installation has not configured MCP signing.')) . '</div>' . "\n";
        } else if ( is_array($subject) ) {
            $action = htmlspecialchars($returnUrl, ENT_QUOTES, 'UTF-8');
            echo '<form method="post" action="' . $action . '">' . "\n";
            echo Tool::csrfField();
            echo '<button type="submit" class="btn btn-primary" name="issue" value="1">' . htmlent_utf8(__('Generate token')) . '</button>' . "\n";
            echo '</form>' . "\n";
            $checked = ! empty($subject['shared']) ? ' checked' : '';
            echo '<form method="post" action="' . $action . '" style="margin-top: 1rem;">' . "\n";
            echo Tool::csrfField();
            echo '<input type="hidden" name="share" value="0">' . "\n";
            echo '<label><input type="checkbox" name="share" value="1"' . $checked . '> ';
            echo htmlent_utf8(__('Share this course with MCP')) . '</label>' . "\n";
            echo '<p style="margin-top: 0.5rem;"><button type="submit" class="btn btn-default" name="save_share" value="1">' . htmlent_utf8(__('Save')) . '</button></p>' . "\n";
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
        echo '<p><strong>' . htmlent_utf8(__('This token is a password for your Tsugi user.')) . '</strong></p>' . "\n";
        echo '<ul>' . "\n";
        echo '<li>' . htmlent_utf8(__('Do not share it, commit it to source control, or paste it into an AI conversation.')) . '</li>' . "\n";
        echo '<li>' . htmlent_utf8(__('Put it in an environment variable and let the MCP client read that variable.')) . '</li>' . "\n";
        echo '<li>' . htmlent_utf8(__('It can see only the courses you have shared. Checking a course does not create a new token.')) . '</li>' . "\n";
        echo '<li>' . htmlent_utf8(__('It expires seven days after it is created. Come back here to create another one.')) . '</li>' . "\n";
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
     * A saved token is shown for this user in any course they open.
     *
     * @param array{user_id: int}|null $subject
     * @return array{token: string, expires_at: int}|null
     */
    private static function savedToken($subject) {
        if ( ! is_array($subject) ) {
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
        if ( (int) ($saved['user_id'] ?? 0) !== (int) $subject['user_id'] ) {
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
        echo '<li>' . htmlent_utf8(__('Reload MCP servers. Ask the assistant who you are, and which courses you have shared.')) . '</li>' . "\n";
        echo '</ol>' . "\n";
        echo '<pre class="pre-scrollable">' . htmlent_utf8($json) . '</pre>' . "\n";
    }
}
