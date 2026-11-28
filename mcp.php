<?php

// Public, stateless MCP hello-world. Do not load config.php and do not send
// this URL through tsugi.php: either one boots Tsugi and may start a session.
// Apache maps /mcp and /mcp/ here. See docs/mcp.md.

require_once __DIR__ . '/vendor/autoload.php';

use GuzzleHttp\Psr7\HttpFactory;
use GuzzleHttp\Psr7\ServerRequest;
use Mcp\Schema\ServerCapabilities;
use Mcp\Server\Server;
use Mcp\Server\Transport\Http\Middleware\DnsRebindingProtectionMiddleware;
use Mcp\Server\Transport\StreamableHttpTransport;
use Psr\Http\Message\ResponseInterface;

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
