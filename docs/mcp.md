# MCP hello-world

`/mcp` is a public, stateless [Model Context Protocol](https://modelcontextprotocol.io) server. It advertises one tool, `ping`, which returns the text `Welcome to Tsugi!`.

It does not authenticate, read the database, start a PHP session, or expose any other Tsugi feature. `mcp.php` is a real file so Apache serves it directly. A request that fell through to `tsugi.php` would boot the application and might start a session.

## Dependencies

[`mcp/sdk`](https://packagist.org/packages/mcp/sdk) `0.10.0` (PHP `^8.2`) is compatible with Tsugi's `php: >=8.4` constraint. Adding it locked 15 new packages and did not upgrade anything already in `composer.lock`.

`symfony/uid` is pinned to `8.0.9`. The SDK also allows `8.1`, and Tsugi stays on the Symfony 7.4 and 8.0 lines already in the tree.

`phpdocumentor/reflection-docblock` pulls in `phpstan/phpdoc-parser`. That library is a production dependency, so `.gitignore` ignores `vendor/phpstan/phpstan/` (the dev tool) and leaves `vendor/phpstan/phpdoc-parser/` tracked.

PSR-17 response factories come from `guzzlehttp/psr7`, which was already vendored. The tool is registered by hand, so this endpoint does not need `symfony/finder`. The response is written with `header()` and `echo`, so it does not need `laminas/laminas-httphandlerrunner`.

The transport is Streamable HTTP, with no MCP session store. `initialize`, `tools/list`, and `tools/call` each stand alone.

## Try it with MCP Inspector

Install Node if you want the Inspector, then point it at your Tsugi `wwwroot`:

```bash
npx @modelcontextprotocol/inspector --transport http --server-url https://local.dj4e.com/tsugi/mcp
```

Replace `https://local.dj4e.com/tsugi` with `$CFG->wwwroot` and keep `/mcp`. Open the URL the Inspector prints, choose the `ping` tool, and run it with no arguments. The result is `Welcome to Tsugi!`.

`curl` talks to the same endpoint:

```bash
curl -sS https://local.dj4e.com/tsugi/mcp \
  -H 'Content-Type: application/json' \
  -H 'Accept: application/json, text/event-stream' \
  -d '{"jsonrpc":"2.0","id":1,"method":"initialize","params":{"protocolVersion":"2025-03-26","capabilities":{},"clientInfo":{"name":"curl","version":"1.0.0"}}}'
```

## Try it from Cursor

Cursor speaks Streamable HTTP when an MCP server entry has a `url`. Add this to `.cursor/mcp.json` in a project, or to `~/.cursor/mcp.json` for every project. The URL is `$CFG->wwwroot` with `/mcp` on the end.

```json
{
  "mcpServers": {
    "tsugi": {
      "url": "https://local.dj4e.com/tsugi/mcp"
    }
  }
}
```

Reload MCP servers from Cursor's Customize page (or restart the agent window). Ask the agent to call the Tsugi `ping` tool. The tool result is `Welcome to Tsugi!`.

There is no `headers` entry. The endpoint does not check authorization.
