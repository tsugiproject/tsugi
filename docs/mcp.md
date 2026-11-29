# MCP

`/mcp` is a public [Model Context Protocol](https://modelcontextprotocol.io) server. It speaks Streamable HTTP and does not start a PHP session.

Three tools are advertised:

| Tool | Auth | What it returns |
|------|------|-----------------|
| `ping` | none | the text `Welcome to Tsugi!` |
| `whoami` | bearer token | the user named by that token |
| `courses` | bearer token | the courses that user has shared |

`ping` does not load `config.php`. A request with an `Authorization: Bearer` header loads Tsugi so the token can be checked and the user read from the database. The header is not written to logs, error text, or the tool result.

`mcp.php` is a real file, and `.htaccess` maps `/mcp` to it, so a directory named `mcp` cannot 301 a POST. When rewrite is off, `tsugi.php` hands `/mcp` to `mcp.php` before `config.php` and `session_start`.

## Student token

There are two doors onto the same page. An LTI launch, including the store Try It and a tool placed in Canvas, opens `tool/mcp`. A Google login or a Plus launch opens `/courses/{id}/mcp` for that course. `/mcp-token` forwards a logged-in course session to that course URL. Manifest courses and file-based `$CFG->lessons` courses use the same door. `/mcp` stays the protocol endpoint.

The page shows the user and the course they are standing in. A button signs a token for that user. A checkbox, Share this course with MCP, writes or deletes a row in `lti_mcp_access`. Checking the box does not sign a new token. A token the student already has starts seeing that course on the next call. Unchecking deletes the row.

The token is the user. It does not name a course. An assistant can see a course only when that user has a row for it, still belongs to it, and the course still belongs to the same tenant as the token. Google login and an LTI login stay separate users, so they stay separate tokens. A Plus visit for the Google user signs the same kind of token as a Google login. A Plus visit for any other key signs an LTI token. A token that still carries a course id is rejected.

The token is an HS256 JWT from [firebase/php-jwt](https://github.com/firebase/php-jwt), the library Tsugi already uses for OIDC state. The signing key is `$CFG->mcp_secret`. It is not `cookiesecret`. A missing secret, a secret shorter than 32 characters, a secret that starts with `warning:`, or a secret equal to `cookiesecret` is refused.

The signed claims are:

| Claim | Meaning |
|-------|---------|
| `jti` | random id, unused for lookup today |
| `idt` | `google` or `lti` |
| `uid` | `lti_user.user_id` |
| `kid` | `lti_key.key_id`, the tenant |
| `dep` | `lti_key.deploy_key`, or an empty string |
| `iss` | `$CFG->wwwroot` |
| `aud` | `$CFG->wwwroot/mcp` |
| `iat`, `nbf`, `exp` | issued now, expires seven days later |
| `scope` | `mcp:read` |

The user id and tenant come from the session that opened the page, then are checked against `lti_user` and `lti_key`. Posted user, course, or tenant ids are ignored. The student must belong to the course they are standing in before a token is signed or a share row is written. Instructors do not get a token or a checkbox on this page.

On every authenticated call the server checks the signature, the `HS256` algorithm, issuer, audience, scope, and expiration, then loads that user again. `dep` must still match the key. A Google token must belong to the `google.com` key. An LTI token must not. A token with a `ctx` claim is rejected. Anything that fails leaves the request anonymous. It does not fall back to another user or to a PHP session.

The client sends the token only as `Authorization: Bearer`. Query parameters and tool arguments are not credentials.

`whoami` takes no arguments. It returns `session_type`, `user_id`, `displayname`, `key_id`, and `expires_at`. It does not return email or a course.

`courses` takes no arguments. It returns `context_id` and `title` for each shared course the user still belongs to, on the token's tenant. An empty title is returned as `Context {id}`. Arguments cannot add a course.

`ping` still works without a token, including when the bearer token is bad.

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

The URL is `$CFG->wwwroot` with `/mcp` on the end. Reload MCP servers, then ask who you are and which courses you have shared. The agent should call `whoami` and `courses`.

The token is a password for that user. It can see only the courses they have shared. Do not share it, commit it, or paste it into an AI conversation. A token created before this change, one that names a course, no longer works. Generate a new one and check the course.

## Later: grants, revoke, and renewal

Not built yet. The pieces above are the hooks.

A signed `exp` cannot be moved later. Extending access means a new token, and only the student can do that, by opening the MCP tool again from the course. The MCP client does not get a refresh token.

`jti` is the id a future revoke row would use. That row would store the user and a revoked flag inside the token's absolute `exp`. Course permission is already `lti_mcp_access`, not a claim and not that future row. Revoking a token would kill it before `exp`. The student would still need a new token after seven days.

A later activity note (tool name and time, not the token and not the prompt) is not stored yet.
