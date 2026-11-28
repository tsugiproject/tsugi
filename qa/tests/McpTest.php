<?php

require_once __DIR__ . '/Support/ApiTestCase.php';

/**
 * Public MCP hello-world. No login and no Chrome.
 */
final class McpTest extends ApiTestCase
{
    public function testPingReturnsWelcome(): void
    {
        $headers = [
            'Content-Type' => 'application/json',
            'Accept' => 'application/json, text/event-stream',
        ];

        $init = $this->http()->request('POST', 'mcp', [
            'headers' => $headers,
            'body' => '{"jsonrpc":"2.0","id":1,"method":"initialize","params":{"protocolVersion":"2025-03-26","capabilities":{},"clientInfo":{"name":"panther","version":"1.0.0"}}}',
        ]);
        $this->assertHttpStatus($init, 200, 'mcp initialize');
        $this->assertPageHasNoPhpError($init->body, 'mcp initialize');
        $initJson = $this->assertJsonObject($init, 'mcp initialize');
        $this->assertSame('Tsugi', $initJson['result']['serverInfo']['name'] ?? null, $init->excerpt());
        $this->assertArrayHasKey('tools', $initJson['result']['capabilities'] ?? [], $init->excerpt());

        $list = $this->http()->request('POST', 'mcp', [
            'headers' => $headers,
            'body' => '{"jsonrpc":"2.0","id":2,"method":"tools/list","params":{}}',
        ]);
        $this->assertHttpStatus($list, 200, 'mcp tools/list');
        $this->assertPageHasNoPhpError($list->body, 'mcp tools/list');
        $listJson = $this->assertJsonObject($list, 'mcp tools/list');
        $tools = $listJson['result']['tools'] ?? null;
        $this->assertIsArray($tools, $list->excerpt());
        $this->assertCount(1, $tools, $list->excerpt());
        $this->assertSame('ping', $tools[0]['name'] ?? null, $list->excerpt());
        $this->assertSame([], $tools[0]['inputSchema']['required'] ?? [], $list->excerpt());

        $call = $this->http()->request('POST', 'mcp', [
            'headers' => $headers,
            'body' => '{"jsonrpc":"2.0","id":3,"method":"tools/call","params":{"name":"ping","arguments":{}}}',
        ]);
        $this->assertHttpStatus($call, 200, 'mcp tools/call');
        $this->assertPageHasNoPhpError($call->body, 'mcp tools/call');
        $callJson = $this->assertJsonObject($call, 'mcp tools/call');
        $this->assertSame(
            'Welcome to Tsugi!',
            $callJson['result']['content'][0]['text'] ?? null,
            $call->excerpt()
        );
        $this->assertFalse($callJson['result']['isError'] ?? true, $call->excerpt());
    }
}
