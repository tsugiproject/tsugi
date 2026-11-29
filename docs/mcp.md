# MCP

`/mcp` is a public [Model Context Protocol](https://modelcontextprotocol.io) server. It speaks Streamable HTTP and does not start a PHP session.

Two tools are advertised:

| Tool | Auth | What it returns |
|------|------|-----------------|
| `ping` | none | the text `Welcome to Tsugi!` |
| `whoami` | bearer token | the launch user and course named by that token |

`ping` does not load `config.php`. A request with an `Authorization: Bearer` header loads Tsugi so the token can be checked and the user and course read from the database. The header is not written to logs, error text, or the tool result.

`mcp.php` is a real file, and `.htaccess` maps `/mcp` to it, so a directory named `mcp` cannot 301 a POST. When rewrite is off, `tsugi.php` hands `/mcp` to `mcp.php` before `config.php` and `session_start`.

## Student token

There are two doors onto the same page. An LTI launch, including the store Try It and a tool placed in Canvas, opens `tool/mcp`. A Google login or a Plus launch opens `/courses/{id}/mcp` for that course. `/mcp-token` forwards a logged-in course session to that course URL. Manifest courses and file-based `$CFG->lessons` courses use the same door: the token is the user and the course, not the outline. `/mcp` stays the protocol endpoint.

The page shows the identity and course, then a button that signs a token.

The token is an HS256 JWT from [firebase/php-jwt](https://github.com/firebase/php-jwt), the library Tsugi already uses for OIDC state. The signing key is `$CFG->mcp_secret`. It is not `cookiesecret`. A missing secret, a secret shorter than 32 characters, a secret that starts with `warning:`, or a secret equal to `cookiesecret` is refused.

The signed claims are:

| Claim | Meaning |
|-------|---------|
| `jti` | random id, unused for lookup today |
| `idt` | `google`, `plus`, or `lti`, from `ReqScope::sessionType()` |
| `uid` | `lti_user.user_id` of that launch |
| `ctx` | `lti_context.context_id` of that launch |
| `kid` | `lti_key.key_id`, the tenant |
| `dep` | `lti_key.deploy_key`, or an empty string |
| `iss` | `$CFG->wwwroot` |
| `aud` | `$CFG->wwwroot/mcp` |
| `iat`, `nbf`, `exp` | issued now, expires seven days later |
| `scope` | `mcp:read` |

Google login, a Plus launch, and an LTI launch stay separate. The token records whichever one opened the tool. An LTI student does not need a Google account. The ids come from the launch session and are checked against `lti_user`, `lti_context`, `lti_key`, and `lti_membership`. Posted user, course, or tenant ids are ignored.

On every authenticated call the server checks the signature, the `HS256` algorithm, issuer, audience, scope, and expiration, then loads that user and course again. The user must still belong to the course, the user and course must still share `kid`, and `dep` must still match the key. A Google token must belong to the `google.com` key. An LTI token must not. Anything that fails leaves the request anonymous. It does not fall back to another user or to a PHP session.

The client sends the token only as `Authorization: Bearer`. Query parameters and tool arguments are not credentials.

`whoami` takes no arguments. It returns `session_type`, `user_id`, `displayname`, `context_id`, `title`, `key_id`, and `expires_at`. It does not return email. An authenticated caller cannot reach any other tool. `ping` still works without a token, including when the bearer token is bad.

Set the secret in `config.php`:

```php
$CFG->mcp_secret = 'a long random string that is not cookiesecret';
```

## Try ping

```bash
curl -sS https://local.dj4e.com/tsugi/mcp \
  -H 'Content-Type: application/json' \
  -H 'Accept: application/json, text/event-stream' \
  -d '{"jsonrpc":"2.0","id":1,"method":"initialize","params":{"protocolVersion":"2025-03-26","capabilities":{},"clientInfo":{"name":"curl","version":"1.0.0"}}}'
```

Replace the host with `$CFG->wwwroot`. MCP Inspector:

```bash
npx @modelcontextprotocol/inspector --transport http --server-url https://local.dj4e.com/tsugi/mcp
```

`whoami` in the Inspector needs the bearer token. The Inspector can send a header; do not put the token in the tool arguments.

## Cursor

Put the token in the environment, not in the JSON file and not in the chat:

```bash
export TSUGI_MCP_TOKEN='paste-the-token-here'
```

`.cursor/mcp.json` in a project, or `~/.cursor/mcp.json` for every project:

```json
{
  "mcpServers": {
    "tsugi": {
      "url": "https://local.dj4e.com/tsugi/mcp",
      "headers": {
        "Authorization": "Bearer ${env:TSUGI_MCP_TOKEN}"
      }
    }
  }
}
```

The URL is `$CFG->wwwroot` with `/mcp` on the end. Reload MCP servers, then ask: "Who am I in Tsugi?" The agent should call `whoami`.

The token is a password for that student in that course. Do not share it, commit it, or paste it into an AI conversation.

## Later: grants, revoke, and renewal

Not built yet. The pieces above are the hooks.

A signed `exp` cannot be moved later. Extending access means a new token, and only the student can do that, by opening the MCP tool again from the course. The MCP client does not get a refresh token.

`jti` is the id a future `lti_mcp_grant` row would use. That row would store the same user, course, key, and session type, plus a revoked flag and a shorter window inside the token's absolute `exp`. Verification would still require the signature and `exp`, and would also require a live grant. Revoking the row would kill the token before `exp`. Replacing the row's window would not change `exp`; the student would still need a new token after seven days.

The same row can hold a short activity note (tool name and time, not the token and not the prompt). The student could see that list. An instructor switch on the course, or removing the tool, would make `whoami` fail for every grant in that course. None of that storage exists in this phase.
