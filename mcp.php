<?php

// Public MCP endpoint. ping does not load Tsugi. A bearer token loads
// config.php and the database, and this file never starts a session.
// Apache maps /mcp and /mcp/ here. See docs/mcp.md.

require_once __DIR__ . '/vendor/autoload.php';

use GuzzleHttp\Psr7\HttpFactory;
use GuzzleHttp\Psr7\ServerRequest;
use Mcp\Schema\ServerCapabilities;
use Mcp\Schema\ToolAnnotations;
use Mcp\Server\Exception\ToolCallException;
use Mcp\Server\Server;
use Mcp\Server\Transport\Http\Middleware\DnsRebindingProtectionMiddleware;
use Mcp\Server\Transport\StreamableHttpTransport;
use Psr\Http\Message\ResponseInterface;
use Tsugi\Mcp\Identity;

$authorization = Identity::authorizationHeader();
if ( preg_match('/^Bearer\s+\S/i', $authorization) ) {
    require_once __DIR__ . '/config.php';
    ini_set('display_errors', '0');
    Identity::authenticate($authorization);
}

$factory = new HttpFactory();

$readOnly = new ToolAnnotations(readOnlyHint: true, destructiveHint: false, openWorldHint: false);

$readCourse = static function (int $context_id, string $kind): array {
    if ( $kind === 'files' ) {
        $listed = Identity::files($context_id);
    } else if ( $kind === 'outline' ) {
        $listed = Identity::outline($context_id);
    } else if ( $kind === 'due_dates' ) {
        $listed = Identity::dueDates($context_id);
    } else {
        $listed = Identity::pages($context_id);
    }
    if ( $listed === null ) {
        throw new ToolCallException('Authentication required.');
    }
    if ( $listed === false ) {
        throw new ToolCallException('That course is not shared with MCP.');
    }
    return $listed;
};

$server = Server::builder()
    ->setServerInfo('Tsugi', '0.1.0')
    ->setCapabilities(new ServerCapabilities(
        tools: true,
        resources: false,
        prompts: false,
        logging: false,
        completions: false,
    ))
    ->addTool(
        static fn (): string => 'Welcome to Tsugi!',
        name: 'ping',
        description: 'Ping the Tsugi MCP server.',
    )
    ->addTool(
        static function (): array {
            $described = Identity::describe();
            if ( $described === null ) {
                throw new ToolCallException('Authentication required.');
            }
            return $described;
        },
        name: 'whoami',
        description: 'Return the Tsugi user for the bearer token. Takes no arguments.',
    )
    ->addTool(
        static function (): array {
            $courses = Identity::courses();
            if ( $courses === null ) {
                throw new ToolCallException('Authentication required.');
            }
            return array('courses' => $courses);
        },
        name: 'courses',
        description: 'List the courses this user has shared with MCP. Takes no arguments.',
    )
    ->addTool(
        /**
         * @param int $context_id Course id from the courses tool
         */
        static function (int $context_id) use ($readCourse): array {
            return $readCourse($context_id, 'pages');
        },
        name: 'pages',
        description: 'Published pages in a course this user has shared, including each page HTML. Pass context_id from the courses tool. Each page has url, the logged-in browser link. Unpublished pages are omitted. Read only.',
        annotations: $readOnly,
    )
    ->addTool(
        /**
         * @param int $context_id Course id from the courses tool
         */
        static function (int $context_id) use ($readCourse): array {
            return $readCourse($context_id, 'files');
        },
        name: 'files',
        description: 'Files a student can open in a course this user has shared. Pass context_id from the courses tool. Each file has url, the logged-in browser link. Private files are omitted. Text files include their contents. Binary files include name, path, type, and size. Read only.',
        annotations: $readOnly,
    )
    ->addTool(
        /**
         * @param int $context_id Course id from the courses tool
         */
        static function (int $context_id) use ($readCourse): array {
            return $readCourse($context_id, 'outline');
        },
        name: 'outline',
        description: 'Retrieve the course outline (a.k.a. modules, lessons, content area, table of contents, manifest, or topics). In Tsugi, these terms refer to the same collection of instructional materials viewed with different names. This tool is the single authoritative source for this information. Pass context_id from the courses tool. Returns url, the logged-in browser link, and html, the outline the student sees at /courses/{id}/outline. Every visible module is included, with links already filled in, and there is no next or back pager. Hidden modules and unpublished links are omitted. Read only.',
        annotations: $readOnly,
    )
    ->addTool(
        /**
         * @param int $context_id Course id from the courses tool
         */
        static function (int $context_id) use ($readCourse): array {
            return $readCourse($context_id, 'due_dates');
        },
        name: 'due_dates',
        description: 'Every assignment due date a student sees on the calendar list for a course this user has shared. Pass context_id from the courses tool. Returns url, the logged-in link to /courses/{id}/calendar?view=list, and html, that View all list. Late, Up next, Upcoming, and Completed follow this user\'s scores. Each link opens the module in the course\'s default view. Read only.',
        annotations: $readOnly,
    )
    ->build();

$response = $server->run(new StreamableHttpTransport(
    ServerRequest::fromGlobals(),
    $factory,
    $factory,
    middleware: [
        // Tsugi is reached at whatever host Apache already accepted.
        new DnsRebindingProtectionMiddleware(allowedHosts: ['*']),
    ],
));

if ( ! $response instanceof ResponseInterface ) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    echo "MCP server did not return an HTTP response\n";
    return;
}

http_response_code($response->getStatusCode());
foreach ( $response->getHeaders() as $name => $values ) {
    foreach ( $values as $value ) {
        header($name . ': ' . $value, false);
    }
}

$body = $response->getBody();
if ( $body->isSeekable() ) {
    $body->rewind();
}
while ( ! $body->eof() ) {
    echo $body->read(8192);
}
