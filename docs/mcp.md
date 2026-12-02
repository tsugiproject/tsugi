# MCP

`/mcp` is a public [Model Context Protocol](https://modelcontextprotocol.io) server. It speaks Streamable HTTP and does not start a PHP session.

Seven tools are advertised. `pages`, `files`, `outline`, and `due_dates` are read only.

| Tool | Auth | What it returns |
|------|------|-----------------|
| `ping` | none | the text `Welcome to Tsugi!` |
| `whoami` | bearer token | the user named by that token |
| `courses` | bearer token | the courses that user has shared |
| `pages` | bearer token | published pages in one shared course, including HTML |
| `files` | bearer token | files a student can open in one shared course, including text |
| `outline` | bearer token | the course outline (modules, lessons, content area, table of contents, manifest, or topics), as HTML |
| `due_dates` | bearer token | the calendar due-date list for one shared course, as HTML |

`ping` does not load `config.php`. A request with an `Authorization: Bearer` header loads Tsugi so the token can be checked and the user read from the database. The header is not written to logs, error text, or the tool result.

`mcp.php` is a real file, and `.htaccess` maps `/mcp` to it, so a directory named `mcp` cannot 301 a POST. When rewrite is off, `tsugi.php` hands `/mcp` to `mcp.php` before `config.php` and `session_start`.

## Student token

There are two doors onto the same page. An LTI launch, including the store Try It and a tool placed in Canvas, opens `tool/mcp`. A Google login or a Plus launch opens `/courses/{id}/mcp` for that course. `/mcp-token` forwards a logged-in course session to that course URL. Manifest courses and file-based `$CFG->lessons` courses use the same door. `/mcp` stays the protocol endpoint.

The page shows the user and the course they are standing in. The current token is one row in `lti_mcp_token` for that user. The PHP session does not hold it. Share is shown only when that row exists and the course is not shared. It writes a row in `lti_mcp_access`. A share with no stored token is refused. Unshare is shown when the course is shared, including after the stored token is deleted, and it deletes that row. Neither button signs a token or asks for the acknowledgement. The token value is not on the page until the student types `I will protect this token` exactly and then presses Show token. Generate stores a new token in `lti_mcp_token` and does not display it. Show token displays the token stored for the account. A new launch of the same account still has Show token. Generate does not change the share row. Delete token removes the row and does not ask for the acknowledgement. A missing or different acknowledgement does not show or sign a token. Reloading the page hides the token again. Delete removes that row, and Generate replaces it. Either one revokes the previous token on the next call. When the stored token is past `expires_at`, the next page view or the next call that presents that token clears the secret and keeps the date. The student page says the token expired on that date, that it has stopped working, and that they need to generate a new token and put it into the MCP client. That notice stays until they generate a new token. A token the student already has starts seeing a newly shared course on the next call.

The token is the user. It does not name a course. The student shares each course separately. An assistant can see a course only when that user has a row for it, still belongs to it, and the course still belongs to the same tenant as the token. Google login and an LTI login stay separate users, so they stay separate tokens. A Plus visit for the Google user signs the same kind of token as a Google login. A Plus visit for any other key signs an LTI token. A token that still carries a course id is rejected.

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

The user id and tenant come from the session that opened the page, then are checked against `lti_user` and `lti_key`. Posted user, course, or tenant ids are ignored. The student must belong to the course they are standing in before a token is signed or a share row is written. Instructors do not get a token or a share button on this page.

On every authenticated call the server checks the signature, the `HS256` algorithm, issuer, audience, scope, and expiration. The presented token must then equal the current `lti_mcp_token` row for that user. A deleted or replaced token is rejected. The server then loads that user again. `dep` must still match the key. A Google token must belong to the `google.com` key. An LTI token must not. A token with a `ctx` claim is rejected. Anything that fails leaves the request anonymous. It does not fall back to another user or to a PHP session.

The client sends the token only as `Authorization: Bearer`. Query parameters and tool arguments are not credentials.

`whoami` takes no arguments. It returns `session_type`, `user_id`, `displayname`, `key_id`, and `expires_at`. It does not return email or a course.

`courses` takes no arguments. It returns `context_id` and `title` for each shared course the user still belongs to, on the token's tenant. An empty title is returned as `Context {id}`. Arguments cannot add a course.

`pages`, `files`, `outline`, and `due_dates` take `context_id` from that list. A course the user has not shared, or no longer belongs to, is refused. Arguments cannot name a different user.

`pages` returns published pages only: `page_id`, `title`, `logical_key`, `href`, `url`, `is_main`, and `body`. `href` is the course path, `/pages/{logical_key}`. `url` is that path on the logged-in course, `$CFG->wwwroot/courses/{context_id}/pages/{logical_key}`. The body is the stored HTML with course-file links rewritten to `/files/...` and `/pages/...`. Unpublished pages are omitted.

`files` returns files a student can open. That is the Student folder, the Public folder, and any other file that is not under Private. Private is instructor-only and is omitted. Each file has `path`, `name`, `href`, `url`, `content_type`, and `byte_length`. `href` is `/files/{path}`. `url` is `$CFG->wwwroot/courses/{context_id}/files/{path}`. A browser has to be logged in as someone who can open that course. Text files also have `content`. A text file longer than 256KB is cut off at that prefix and marked `truncated`, including a file larger than 1MB. Binary files (images, PDF, Office, archives, audio, video) are marked `binary` and do not include bytes.

`outline` is the one tool for that collection. In Tsugi, modules, lessons, content area, table of contents, manifest, topics, and outline are the same instructional materials viewed with different names. `tools/list` does not advertise a separate tool for any of those names. Calling `outline` is how an assistant answers any of them. It returns `url` and `html` for the same course. `url` is `$CFG->wwwroot/courses/{context_id}/outline`. `html` is the outline tree that page renders for this user: every module a logged-in student can see, with the links already filled in, and no next or back pager. The site header, menu, and footer are not included. Hidden modules and unpublished links are omitted. Login-only modules are included. A past due date is marked Late only when this user has no score. A score keeps the date and is not Late. A score above 80% is Completed. Each module title is an absolute link to that module. The path is `$CFG->wwwroot/courses/{context_id}/{view}/{anchor}`, where `{view}` is the course navigation default: `lessons`, `content`, or `outline`. A course with no navigation uses `lessons`. A quiz or an LTI tool in the module uses that same link. Those rows do not launch the quiz or the tool.

`due_dates` returns `url` and `html` for the calendar list, which is View all on the home due-dates block. `url` is `$CFG->wwwroot/courses/{context_id}/calendar?view=list`. `html` is that list: every assignment due date this student can see, grouped by day, with Late, Up next, Upcoming, and Completed. A past due date is Late only when this user has no score. A score keeps the date and is not Late. A score above 80% is Completed. Each assignment links to its module on the course's default view, the same `{view}` as the outline links. The month grid is not included.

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

The URL is `$CFG->wwwroot` with `/mcp` on the end. Reload MCP servers, then ask who you are and which courses you have shared. The agent should call `whoami` and `courses`. A question about a course's modules, lessons, content area, table of contents, manifest, topics, or outline should call `outline` once. Pages, files, and due dates are different: `pages`, `files`, and `due_dates`, each with that course's `context_id`.

The token is a password for that user. It can see only the courses they have shared. Do not share it, commit it, or paste it into an AI conversation. A token created before this change, one that names a course, no longer works. Generate a new one and share the course.

## Later: renewal

Not built yet.

A signed `exp` cannot be moved later. Extending access means a new token, and only the student can do that, by opening the MCP tool again from the course. The MCP client does not get a refresh token.

Delete and Generate new token revoke immediately. `/mcp` accepts a bearer token only when it is the current `lti_mcp_token` row for that user. `jti` is still unused. Course permission stays `lti_mcp_access`. The student still needs a new token after seven days.

A later activity note (tool name and time, not the token and not the prompt) is not stored yet.
