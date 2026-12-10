# Historical: Agentic browser detection prompt

This is the original conversation prompt that started the agentic browser
detection work (2026-12-10). It is archived so we can look back at the
starting intent.

**This is not live product rules.** After the prompt ships, the code will
keep changing. Do not copy this into `.cursor/rules/`, `AGENTS.md`, or
`docs/README.md`. Do not treat this file as current agent or contributor
guidance. If the running code disagrees with this document, the code is
right.

---

# Agentic Browser Detection in Tsugi

Implement a lightweight, observational agentic browser detection capability in Tsugi.

## 1. Design philosophy

We are supportive of AI-assisted learning and interested in understanding the emerging use of agentic browsers in educational environments.

This implementation is strictly observational. We are not blocking access, changing grades, issuing warnings, or making judgments about academic misconduct.

Our guiding principle is "First, do no harm." We would rather have false negatives than false positives, particularly when it comes to users of assistive technologies.

Follow existing Tsugi architectural, database, naming, and UI conventions. Apply DRY (Don't Repeat Yourself) throughout the implementation.

The architectural distinction is that detection is request-scoped, while persistent accounting is authentication-scoped.

## 2. Request-level detection in net.php

Add a static utility method to `net.php`, tentatively named `detectAgenticBrowser()`, that examines the current HTTP request and returns structured metadata about an identified agentic browser, or `false` if no agentic browser is positively identified.

Initially, implement only the low-hanging fruit:

- Explicit agentic browser identification in HTTP headers, including `Signature-Agent`.
- Documented, agent-specific User-Agent identifiers.
- Other documented HTTP headers explicitly identifying an agentic browser.

Research and use actual documented identifiers rather than inventing identifiers or relying on speculative patterns.

Distinguish cryptographically verified identification from self-declared identification. The mere presence of signature headers does not mean a signature has been verified. Full cryptographic verification is not required for this initial observational implementation.

Do not use behavioral heuristics, IP address ranges, generic browser automation indicators, JavaScript fingerprinting, mouse movement, or keyboard activity.

Do not classify search crawlers or training crawlers as agentic browsers.

Do not classify ordinary Chrome, Firefox, Safari, Edge, or other browsers as agentic browsers simply because they have AI capabilities.

Keep the detection logic centralized and easy to extend as more agentic browsers voluntarily identify themselves.

The method should be inexpensive, have no database side effects, make no external network requests, and optionally memoize its result for the duration of the current PHP request.

## 3. Extend the LTI user record

Add three fields to the LTI user table, using existing Tsugi database schema and upgrade conventions:

- `agentic_count` — integer, default zero.
- `agentic_at` — nullable timestamp indicating the most recent detected agentic browser login or launch.
- `agentic_json` — nullable JSON metadata describing the most recently detected agentic browser.

Follow the existing database portability and JSON storage conventions in Tsugi.

An illustrative JSON structure might be:

```json
{
    "agent": "ChatGPT",
    "identifier": "https://chatgpt.com",
    "source": "signature-agent",
    "verified": false
}
```

The JSON structure should be extensible without requiring future database schema changes.

The JSON represents the most recent detection, not an accumulating history.

Do not store authentication cookies, raw cryptographic signatures, access tokens, or unnecessary fingerprinting data.

## 4. Update metadata during successful authentication

Identify all existing authentication and launch pathways where the user login count and related login metadata are maintained.

This includes, but is not limited to:

- Google OAuth login.
- Other supported OAuth login providers.
- LTI 1.1 launches.
- LTI 1.3 launches.
- Other existing Tsugi authentication mechanisms that update user login accounting.

Do not assume that LTI launch processing is the only entry point for authenticated users.

Whenever a successful authentication or launch would normally increment the user's login count, perform agentic browser detection.

If an agentic browser is detected:

- Increment `agentic_count`.
- Set `agentic_at` to the current date and time.
- Update `agentic_json` with the detected agent metadata.

Use the existing login accounting patterns and ensure the counter increment is atomic.

Prefer integrating this into shared login accounting code rather than duplicating the implementation across authentication providers and LTI versions.

For authentication flows involving multiple HTTP requests or redirects, consider whether agent identification is available on the initiating request, the final authentication request, or both. If necessary, preserve the detection metadata temporarily within the existing authentication flow and associate it with the user only after successful authentication.

Ensure that a multi-step authentication flow does not increment the agentic counter more than once for a single login accounting event.

If no agentic browser is detected, leave all three agentic fields unchanged.

Perform these database updates only during successful login or launch processing, not during the normal request/response cycle.

The count represents detected agentic authentication events, not page views, unique browser sessions, or individual AI actions.

## 5. Navigation indicator

When an agentic browser is detected on the current request, display a small yellow AI sparkle icon in the top navigation.

Reuse the existing Tsugi AI sparkle icon and styling wherever possible.

Support both:

- The standard navigation generated by `buildMenu`.
- The navigation used in manifest-based courses.

The icon should be a small, unobtrusive piece of visual jewelry, consistent with other Tsugi navigation elements.

The tooltip should say exactly:

**Agentic browser detected**

Provide an equivalent accessible label so the information is available to screen reader and keyboard users.

There should be no modal, warning, notification, additional explanation, or action associated with the icon.

The indicator must reflect current-request detection, not historical detection stored in the user record. A user who previously accessed Tsugi using an agentic browser should not see the icon when using an ordinary browser.

Do not perform database queries or updates to determine whether to display the icon.

Centralize the rendering logic to avoid duplicating HTML, CSS, or detection logic across the two navigation implementations.

## 6. Tsugi administration

Add an administrative view titled "Recent Agentic Browser Usage."

Follow existing Tsugi administrative UI conventions and administrator authorization checks.

Display users with detected agentic browser usage, ordered by `agentic_at` descending.

Include:

- User name.
- User identifier or email, consistent with existing administrative views.
- Most recently detected agentic browser.
- Date and time of most recent agentic login or launch.
- Agentic login count.
- Total login count, if readily available.

Allow the administrator to inspect the stored JSON metadata.

Use existing pagination conventions where appropriate. Consider an index on `agentic_at` for efficient retrieval of recent usage.

This is an observational administrative view, not an academic integrity report.

## 7. Testing

Include tests for:

- Ordinary browser requests.
- Explicitly identified agentic browsers.
- Missing or malformed identification headers.
- Ordinary browsers with automation or accessibility-related characteristics.
- Search and training crawlers.
- Google OAuth login accounting.
- Other supported OAuth login accounting.
- LTI 1.1 launch accounting.
- LTI 1.3 launch accounting.
- Multi-step authentication flows without double counting.
- Failed authentication attempts not updating user records.
- Atomic counter updates.
- Preservation of historical metadata during ordinary logins and launches.
- No database updates during ordinary page navigation.
- Navigation indicator visibility.
- Administrative authorization.

Before implementing, inspect the existing Tsugi code and identify the appropriate integration points. In particular, look for shared user login accounting infrastructure that can be extended once rather than modifying each authentication mechanism independently.

Prefer small changes to existing shared infrastructure rather than introducing a new subsystem.

Do not introduce access restrictions, student notifications, behavioral surveillance, or per-request database writes as part of this implementation.
