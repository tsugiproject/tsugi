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

        if ( $post && (isset($_POST['share']) || isset($_POST['unshare'])) && ! isset($_POST['issue']) && ! isset($_POST['show']) && ! isset($_POST['delete']) ) {
            if ( ! Tool::checkCsrf() ) {
                return $returnUrl;
            }
            $share = isset($_POST['share']);
            if ( $share && ! is_array(self::savedToken($subject)) ) {
                $_SESSION['error'] = __('Generate a token before you can share this course.');
                return $returnUrl;
            }
            if ( ! Identity::shareFromLaunch($share) ) {
                $_SESSION['error'] = __('This course could not be updated.');
            } else if ( $share ) {
                $_SESSION['success'] = __('This course is shared with MCP.');
            } else {
                $_SESSION['success'] = __('This course is no longer shared with MCP.');
            }
            return $returnUrl;
        }

        if ( $post && isset($_POST['delete']) && ! isset($_POST['issue']) && ! isset($_POST['show']) ) {
            if ( ! Tool::checkCsrf() ) {
                return $returnUrl;
            }
            if ( ! is_array(self::savedToken($subject)) ) {
                $_SESSION['error'] = __('There is no token to delete.');
                return $returnUrl;
            }
            StoredToken::delete((int) $subject['user_id']);
            unset($_SESSION['mcp_token_reveal']);
            $_SESSION['success'] = __('The stored token was deleted. Copies of it stop working immediately.');
            return $returnUrl;
        }

        if ( $post && (isset($_POST['issue']) || isset($_POST['show'])) ) {
            if ( ! Tool::checkCsrf() ) {
                return $returnUrl;
            }
            $showing = ! isset($_POST['issue']);
            if ( ! self::acknowledged() ) {
                $_SESSION['error'] = $showing
                    ? __('Type the acknowledgement exactly. The token was not shown.')
                    : __('Type the acknowledgement exactly. A token was not created.');
                return $returnUrl;
            }
            if ( ! $showing ) {
                $replacing = is_array(self::savedToken($subject));
                $issued = Identity::issueFromLaunch();
                $subject = Identity::launchView();
                if ( $issued === null || ! is_array($subject)
                    || ! StoredToken::save((int) $subject['user_id'], $issued['token'], (int) $issued['expires_at']) ) {
                    $_SESSION['error'] = __('A token could not be issued for this launch.');
                } else {
                    unset($_SESSION['mcp_token_reveal']);
                    $_SESSION['success'] = $replacing
                        ? __('New token created. It expires in seven days. The previous token stops working immediately.')
                        : __('Token created. It expires in seven days.');
                }
                return $returnUrl;
            }
            if ( ! is_array(self::savedToken($subject)) ) {
                $_SESSION['error'] = __('There is no token to show yet.');
                return $returnUrl;
            }
            self::requestReveal();
            $_SESSION['success'] = __('This is your token. Copy it now.');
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
        $stored = null;
        $issued = null;

        $OUTPUT->header();
        $OUTPUT->bodyStart();
        $OUTPUT->topNav();
        $OUTPUT->flashMessages();

        echo '<div class="container" style="max-width: 42rem; padding-top: 1rem;">' . "\n";
        echo '<h1>' . htmlent_utf8(__('Model Context Protocol (MCP)')) . '</h1>' . "\n";
        echo '<p>' . htmlent_utf8(__('An MCP lets an AI assistant call a tool on your behalf.')) . ' ';
        echo '<a href="https://en.wikipedia.org/wiki/Model_Context_Protocol" target="_blank" rel="noopener noreferrer">' . htmlent_utf8(__('What is an MCP?')) . '</a></p>' . "\n";

        if ( ! self::hasUser() ) {
            echo '<p>' . htmlent_utf8(__('Log in, open a course you belong to, and come back to this page to create a token.')) . '</p>' . "\n";
            self::urlBlock($mcpUrl);
            echo '</div>' . "\n";
            $OUTPUT->footer();
            return;
        }

        if ( ! $student ) {
            echo '<p>' . htmlent_utf8(__('Students create one token for themselves, then choose separately whether to share each course through MCP. The token lasts seven days.')) . '</p>' . "\n";
            echo '<p>' . htmlent_utf8(__('Instructors do not create tokens here.')) . '</p>' . "\n";
            self::urlBlock($mcpUrl);
            echo '</div>' . "\n";
            $OUTPUT->footer();
            return;
        }

        echo '<p>' . htmlent_utf8(__('The token is you. It is not tied to one course. You choose separately whether to share each of your courses through MCP. Generate a token, open a course, and share that course to let the token see it.')) . '</p>' . "\n";

        $stored = self::savedToken($subject);
        $issued = self::takeReveal() ? $stored : null;
        $expiredOn = null;
        if ( is_array($subject) && ! is_array($stored) ) {
            $expiredOn = StoredToken::expiredOn((int) $subject['user_id']);
        }

        if ( is_array($subject) ) {
            echo '<p><strong>' . htmlent_utf8(__('This token is for')) . '</strong><br>' . "\n";
            echo htmlent_utf8($subject['displayname']) . '</p>' . "\n";
            echo '<p><strong>' . htmlent_utf8(__('This course')) . '</strong><br>' . "\n";
            echo htmlent_utf8($subject['title']) . '</p>' . "\n";
        } else {
            echo '<div class="alert alert-warning">' . htmlent_utf8(__('Open this page from a course you belong to. A token needs your account in that course.')) . '</div>' . "\n";
        }

        if ( is_int($expiredOn) ) {
            $when = StoredToken::expiredOnDate($expiredOn);
            if ( $when !== '' ) {
                $message = sprintf(
                    __('Your MCP token expired on %s. It has stopped working. Generate a new token and put it into your MCP client.'),
                    $when
                );
                echo '<div class="alert alert-warning" id="mcp-expired" role="status">' . htmlent_utf8($message) . '</div>' . "\n";
            }
        }

        $canIssue = $secretReady && is_array($subject);
        if ( ! $secretReady ) {
            echo '<div class="alert alert-warning">' . htmlent_utf8(__('This Tsugi installation has not configured MCP signing.')) . '</div>' . "\n";
        }

        if ( $canIssue && is_array($subject) ) {
            $action = htmlspecialchars($returnUrl, ENT_QUOTES, 'UTF-8');
            $ackError = htmlspecialchars(__('Type the acknowledgement exactly.'), ENT_QUOTES, 'UTF-8');
            if ( ! empty($subject['shared']) ) {
                echo '<form method="post" action="' . $action . '">' . "\n";
                echo Tool::csrfField();
                echo '<p>' . htmlent_utf8(__('This course is shared with MCP.')) . '</p>' . "\n";
                echo '<p><button type="submit" class="btn btn-default" id="mcp-unshare" name="unshare" value="1">' . htmlent_utf8(__('Unshare')) . '</button></p>' . "\n";
                echo '</form>' . "\n";
            } else if ( is_array($stored) ) {
                echo '<form method="post" action="' . $action . '">' . "\n";
                echo Tool::csrfField();
                echo '<p>' . htmlent_utf8(__('This course is not shared with MCP.')) . '</p>' . "\n";
                echo '<p><button type="submit" class="btn btn-default" id="mcp-share" name="share" value="1">' . htmlent_utf8(__('Share')) . '</button></p>' . "\n";
                echo '</form>' . "\n";
            } else {
                echo '<p>' . htmlent_utf8(__('This course is not shared with MCP. Generate a token before you can share this course.')) . '</p>' . "\n";
            }
            if ( is_array($issued) ) {
                self::tokenBlock($issued);
            }
            echo '<form method="post" action="' . $action . '" id="mcp-issue-form" data-acknowledge-error="' . $ackError . '">' . "\n";
            echo Tool::csrfField();
            echo '<p><strong>' . htmlent_utf8(__('This token is a password for your account across all of your courses.')) . '</strong></p>' . "\n";
            echo '<p>' . htmlent_utf8(__('To show you understand, type this exactly:')) . ' ';
            echo '<strong id="mcp-acknowledge-phrase">' . htmlent_utf8(self::acknowledgePhrase()) . '</strong></p>' . "\n";
            echo '<label for="mcp-acknowledge" class="control-label">' . htmlent_utf8(__('Acknowledgement')) . '</label>' . "\n";
            echo '<input type="text" class="form-control" id="mcp-acknowledge" name="acknowledge" autocomplete="off" autocapitalize="off" spellcheck="false" aria-describedby="mcp-protect">' . "\n";
            echo '<p id="mcp-acknowledge-status" class="help-block" role="status"></p>' . "\n";
            if ( is_array($stored) ) {
                echo '<p><button type="submit" class="btn btn-default" id="mcp-show" name="show" value="1" data-mcp-guard>' . htmlent_utf8(__('Show token')) . '</button> ' . "\n";
                echo '<button type="submit" class="btn btn-primary" id="mcp-issue" name="issue" value="1" data-mcp-guard>' . htmlent_utf8(__('Generate new token')) . '</button></p>' . "\n";
                echo '<p><button type="submit" class="btn btn-default" id="mcp-delete" name="delete" value="1">' . htmlent_utf8(__('Delete token')) . '</button></p>' . "\n";
                echo '<p>' . htmlent_utf8(__('A token is stored for this account. Show token displays it. Generate new token replaces it, and the previous token stops working immediately. Delete token removes it and stops it immediately.')) . '</p>' . "\n";
            } else {
                echo '<p><button type="submit" class="btn btn-primary" id="mcp-issue" name="issue" value="1" data-mcp-guard>' . htmlent_utf8(__('Generate token')) . '</button></p>' . "\n";
            }
            self::protectBlock(false);
            echo '</form>' . "\n";
        }

        self::urlBlock($mcpUrl);
        self::cursorBlock($mcpUrl);

        if ( ! $canIssue ) {
            self::protectBlock(false);
        }
        echo '</div>' . "\n";

        if ( $canIssue ) {
            echo <<<'HTML'
<script>
(function () {
    var form = document.getElementById('mcp-issue-form');
    var input = document.getElementById('mcp-acknowledge');
    var phraseEl = document.getElementById('mcp-acknowledge-phrase');
    var status = document.getElementById('mcp-acknowledge-status');
    if (!form || !input || !phraseEl) {
        return;
    }
    var buttons = form.querySelectorAll('[data-mcp-guard]');
    if (!buttons.length) {
        return;
    }
    var phrase = phraseEl.textContent;
    var matches = function () {
        return input.value.trim() === phrase;
    };
    var sync = function () {
        var ok = matches();
        for (var i = 0; i < buttons.length; i++) {
            buttons[i].disabled = !ok;
        }
        if (status && ok) {
            status.textContent = '';
        }
    };
    input.addEventListener('input', sync);
    form.addEventListener('submit', function (event) {
        var submitter = event.submitter;
        if (submitter && submitter.name === 'delete') {
            return;
        }
        if (!matches()) {
            event.preventDefault();
            if (status) {
                status.textContent = form.getAttribute('data-acknowledge-error') || '';
            }
            input.focus();
        }
    });
    sync();
})();
</script>
HTML;
        }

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
     * @param array{token: string, expires_at: int} $issued
     */
    private static function tokenBlock(array $issued) {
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

    /**
     * The next render may show the token from the database. The session holds
     * this flag only. A later load hides the token again.
     */
    private static function requestReveal() {
        $_SESSION['mcp_token_reveal'] = true;
    }

    /**
     * @return bool
     */
    private static function takeReveal() {
        $reveal = ! empty($_SESSION['mcp_token_reveal']);
        unset($_SESSION['mcp_token_reveal']);
        return $reveal;
    }

    /**
     * The sentence a student must type before a token is shown or signed.
     */
    private static function acknowledgePhrase() {
        return __('I will protect this token');
    }

    /**
     * True when the posted acknowledgement is the phrase shown on the form.
     */
    private static function acknowledged() {
        $typed = $_POST['acknowledge'] ?? null;
        if ( ! is_string($typed) ) {
            return false;
        }
        return trim($typed) === self::acknowledgePhrase();
    }

    /**
     * @param bool $withPhrase Include the sentence the student must type
     */
    private static function protectBlock($withPhrase) {
        echo '<div class="alert alert-danger" id="mcp-protect">' . "\n";
        echo '<p><strong>' . htmlent_utf8(__('This token is a password for your account across all of your courses.')) . '</strong> ';
        echo htmlent_utf8(__('Anyone who has it can read the courses you share, as you, until it expires. Protect it.')) . '</p>' . "\n";
        echo '<ul>' . "\n";
        echo '<li>' . htmlent_utf8(__('Do not share it, commit it to source control, or paste it into an AI conversation.')) . '</li>' . "\n";
        echo '<li>' . htmlent_utf8(__('Put it in an environment variable and let the MCP client read that variable.')) . '</li>' . "\n";
        echo '<li>' . htmlent_utf8(__('It can see only the courses you have shared.')) . '</li>' . "\n";
        echo '<li>' . htmlent_utf8(__('It expires seven days after it is created. Come back here to create another one.')) . '</li>' . "\n";
        echo '</ul>' . "\n";
        if ( $withPhrase ) {
            echo '<p>' . htmlent_utf8(__('To show you understand, type this exactly:')) . ' ';
            echo '<strong id="mcp-acknowledge-phrase">' . htmlent_utf8(self::acknowledgePhrase()) . '</strong></p>' . "\n";
        }
        echo '</div>' . "\n";
    }

    /**
     * The current token for this account, in any course they open.
     *
     * @param array{user_id: int}|null $subject
     * @return array{token: string, expires_at: int}|null
     */
    private static function savedToken($subject) {
        if ( ! is_array($subject) ) {
            return null;
        }
        return StoredToken::current((int) $subject['user_id']);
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
