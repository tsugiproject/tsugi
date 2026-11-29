<?php

// Public MCP endpoint. ping does not load Tsugi. A bearer token loads
// config.php and the database, and this file never starts a session.
// Apache maps /mcp and /mcp/ here. See docs/mcp.md.

require_once __DIR__ . '/vendor/autoload.php';

use GuzzleHttp\Psr7\HttpFactory;
use GuzzleHttp\Psr7\ServerRequest;
use Mcp\Schema\ServerCapabilities;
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
