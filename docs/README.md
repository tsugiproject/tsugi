# Tsugi documentation

Cross-cutting setup and operations guides. Feature-specific READMEs remain next to
their code (for example `tool/`, `admin/`).

| Guide | Topic |
|-------|--------|
| [feature-list.md](feature-list.md) | Demo checklist: Plus, lessons, catalog, store, admin, and the rest |
| [../manual/README.md](../manual/README.md) | Instructor manual for courses you author: Markdown source, HTML, PDF, EPUB, and Amazon print interior |
| [composer.md](composer.md) | Composer updates, committed `vendor/`, pre-commit checks |
| [mcp.md](mcp.md) | MCP server at `/mcp`: public `ping`, user bearer token, `whoami`, shared `courses`, student `pages`, `files`, `outline`, and `due_dates` |
| [mailpit.md](mailpit.md) | Catch local dev mail with Mailpit on macOS and Linux |
| [ses.md](ses.md) | Amazon SES for a Tsugi install: AWS walkthrough and mail config |
| [vapid.md](vapid.md) | Web push notification VAPID keys |
| [stripe.md](stripe.md) | Stripe Checkout supporter payments |
| [badges-assertions.md](badges-assertions.md) | Open Badges 2.0 / 3.0 assertion endpoints and config |
| [badges-linkedin.md](badges-linkedin.md) | LinkedIn credential sharing (PY4E example) |
| [issuer_migration.md](issuer_migration.md) | Deprecation of `lti_issuer`; phase 1 migration and planned removal |
| [client-id-check.md](client-id-check.md) | Admin → Client ID Check: duplicate issuer, client id, and deployment id; URL disagreements; one deployment id per key |
| [identity-varchar.md](identity-varchar.md) | Replacing `TEXT` plus SHA-256 with `varchar(255)` on LTI identity columns, and the length check that gates it |
| [upgrade-beacon.md](upgrade-beacon.md) | Unauthenticated JSON post at the end of `admin/upgrade.php`, and the receiver contract |
| [lti_key_self_service.md](lti_key_self_service.md) | Planned self-service LTI 1.1/1.3 keys, dynamic registration, re-registration |
| [tenancy.md](tenancy.md) | `lti_key` is today's tenant unit; `lti_org` is inside a key; a later tenant may group keys and orgs |
| [lti-privacy-launch.md](lti-privacy-launch.md) | LTI 1.3 privacy launch on the course-tools test page |
| [lessons-json-v2.md](lessons-json-v2.md) | Lessons foundational types, subtypes, and JSON v2 export |
| [launch-target.md](launch-target.md) | Lesson launch target: cartridge names, LTI names, import, author, export, and launch |
| [json-catalog.html](json-catalog.html) | JSON Catalog, the JSON Feed 1.1 profile a course searches from a lesson |
| [quiz1.md](quiz1.md) | Native Quiz1 editor, semantic model, and CC QTI 1.2.1 export |
| [tsugi-plus-design.md](tsugi-plus-design.md) | Tsugi Plus as built: one LMS course, one manifest, launch and course navigation |
| [google-classroom-assessment.md](google-classroom-assessment.md) | Existing Google Classroom integration, and the teacher control panel to build next |
| [session-kinds.md](session-kinds.md) | Google login, Plus launch, and a cookieless tool launch: how each session is stored and how behavior follows |
| [panther-qa.md](panther-qa.md) | What each Panther browser test walks through |

Related docs elsewhere in the tree:

- [AGENTS.md](../AGENTS.md) — repository guidelines for contributors and agents
- [CONTRIBUTING.md](../CONTRIBUTING.md) — contribution workflow
