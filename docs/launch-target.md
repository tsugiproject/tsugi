# Launch target

A lesson item's `target` is the experience Tsugi wants for the student: a new
page, the same page, a modal, or an embed under the lesson navigation. Four
specifications talk about that choice with four different vocabularies. They
are not the same list under different names.

The four stored values stay `_blank`, `_self`, `modal`, and `embed`. `inline`
is the older stored word for `embed` and is still read as `embed`. The screen
label for `embed` is Embedded inline.

`modal` and `embed` both launch the tool with LTI `iframe`. The difference is
Tsugi's chrome. `embed` keeps the lesson navigation around the frame. `modal`
is a dialog and does not.

This note separates what each specification says, what Tsugi does today, and
what is only a proposed mapping. No code change is implied by a proposed row.

## What Tsugi stores

| Stored | Experience |
|---|---|
| `_blank` | New page |
| `_self` | Same page |
| `modal` | Modal dialog |
| `embed` | Embedded in the lesson page, under the lesson navigation |

These describe the experience, not a browser container. An incoming `iframe`
is stored as `modal` unless a more specific signal says otherwise. That is a
Tsugi decision. In the launch and deep-linking specifications, `iframe` means
an iframe in the page.

Two stores exist today.

A lesson item in the JSON document uses the four names above. Import of a web
link with no target stores `_blank`. The authoring radios save those four
names. A missing target on the web-link form shows Modal until it is saved.

An `lti_content` row uses a shorter list: `window`, `iframe`, and `embed`.
`window` is a new page, `iframe` is the modal, and `embed` is the in-page
embed. A posted `inline` is stored as `embed`. The column check also allows
`inline`, and an old `inline` row is left unchanged.

## Common Cartridge

Verified against the web-link schemas Tsugi declares:

- Common Cartridge 1.1, `ccv1p1_imswl_v1p1.xsd`, type `URL.Type`
- Common Cartridge 1.2, `ccv1p2_imswl_v1p2.xsd`, type `URL.Type`

In both, the element is `url` and the optional attribute is `target`, type
`xs:normalizedString`. A sibling optional attribute is `windowFeatures`.
There is no `windowTarget` attribute. The schema does not enumerate the
string. The cartridge profile treats `target` as an HTML browsing-context
name: `_self`, `_blank`, `_parent`, `_top`, or a frame name. Common Cartridge
1.3 was not retrieved, so it is not claimed here.

`modal` is not one of those HTML names. It is a Tsugi convention.

**Current.** Export writes `url/@windowTarget`, and import reads only that
attribute (`Fingerprint::webLinkWindowTarget`). A cartridge that follows the
schema and uses `url/@target` is imported as if it had no target, which
stores `_blank`. `windowTarget` is an error relative to the 1.1 and 1.2
schemas, not a second standard name. The LOM catalog
`tsugi.launch_presentation_document_target` is a Tsugi extension. It is how
a Tsugi-to-Tsugi round trip keeps `embed` and `modal`.

**Proposed, not implemented.** Import `target` and `windowTarget`. If both
are present, use `target`. Keep writing the LOM entry. Export the standard
attribute name `target`. Put an HTML name there. Keep `modal` and `embed` in
the LOM entry, because the HTML list has no word for either.

| Stored | Exported `url/@target` (proposed) | LOM entry (current and retained) |
|---|---|---|
| `_blank` | `_blank` | `_blank` |
| `_self` | `_self` | `_self` |
| `modal` | `_self` | `modal` |
| `embed` | `_self` | `embed` |

Writing `modal` on `target` would be schema-valid, because the type is a
string, and it would still be outside the HTML list. The table above does
not do that. The loss is that a non-Tsugi import of the attribute sees
`_self` for both a modal and an embed. The LOM entry is the lossless copy.

**Current export, until that change.** The attribute written today is
`windowTarget`, with values `_blank`, `_self`, and `modal`. `embed` is
written there as `_self`. Alias resolution runs first, so a stored `window`
exports as `_blank`, a stored `iframe` as `modal`, a stored `frame` as
`_self`, and a stored `inline` as `embed` in the LOM entry.

## LTI launch presentation

LTI 1.1 `launch_presentation_document_target` and LTI 1.3
`https://purl.imsglobal.org/spec/lti/claim/launch_presentation` `document_target`
use one closed list. The 1.3 claim says the value must be one of these.

| Value | Spec meaning |
|---|---|
| `window` | New window |
| `frame` | Same frame as the sender |
| `iframe` | An iframe |

The parameter is optional in 1.1. There is no `embed`, `modal`, `_blank`, or
`_self`.

**Current launch from a lesson item with a deployment and no content row** (`Tool::sendCourseToolResourceLink`).

| Stored | 1.1 parameter | 1.3 `document_target` in the id token |
|---|---|---|
| `_blank` | `window` | `window` |
| `_self` | `frame` | `window` |
| `modal` | `iframe` | `iframe` |
| `embed` | `iframe` | `iframe` |
| empty | omitted | `window` |

The 1.3 token only preserves `iframe`. Any other resolved value, including
`frame` and a missing hint, becomes `window`
(`Lti13TestLaunch` presentation claim). `_self` is therefore `frame` on a
1.1 launch and `window` on a 1.3 launch. That is a current loss, not a
spec rule.

An empty tool target is embedded in the lesson UI (`embedsInline` is true
for `''`) while the 1.3 token says `window` and the 1.1 parameter is absent.
See the recommended changes.

A file-backed lesson item has neither a content row nor a deployment.
`Tool::sendLti11LaunchFromLessonsItem` signs that launch as LTI 1.1 and does
not send `launch_presentation_document_target`.

**Current launch from an `lti_content` row** (`Tool::sendLti11LaunchFromContent`):
`embed` and `inline` omit the document target and keep the lesson frame;
`iframe` sends `iframe` and does not; anything else sends `window`.

## Deep Linking 1.0

Deep Linking 1.0 is the Content-Item Message
([specification](https://www.imsglobal.org/specs/lticiv1p0/specification)).
It is not Deep Linking 2.0 and it does not use 2.0's content-item properties.

The tool consumer sends `accept_presentation_document_targets`, a required
comma-separated list. Each returned item may set
`placementAdvice.presentationDocumentTarget` to one value from that list.
If the request omitted the list, the response omits
`presentationDocumentTarget`.

The seven values, in the specification's words:

| Value | Specification |
|---|---|
| `embed` | Insert the item at the current insertion point, for example with an `img` or `object` tag. |
| `frame` | Open the item in the same frame as the link. |
| `iframe` | Open the item in an iframe in the same page or frame as the link. |
| `window` | Open the item in a new window or tab. |
| `popup` | Open the item in a popup window, using the dimensions provided, if any. |
| `overlay` | Open the item over the page where the link exists, for example a lightbox. |
| `none` | The item is not for display. It is for storing or processing, such as an assignment submission stored with no course link. |

`placementAdvice` may also carry:

- `windowTarget`, optional. The HTML target of a hyperlink that opens the
  item. It is not `presentationDocumentTarget`. It is most useful when the
  presentation is `window`. A named target such as `anLTIApp` means "reuse
  that window," which is not one of Tsugi's four experiences.
- `displayWidth` and `displayHeight`, optional. Pixel size of the HTML
  element the consumer creates, also used to size a popup.

Tsugi does not write a Deep Linking 1.0 return onto a lesson `target`. The
deep-linking request a lesson sends today is a 2.0 request, and it accepts
only `iframe` and `window`. A tool that honors that list will not return
`embed`, `frame`, `popup`, `overlay`, or `none`. Peer grade still sends a
Deep Linking 1.0 `ContentItemSelectionRequest` through `LTIX::getContentItem`.
That request also accepts only `iframe` and `window`, and it does not set a
lesson target.

**Proposed mapping into the four stored values. Not implemented.** Dimensions
and `windowFeatures` are dropped in every row.

| 1.0 value | Stored | What is lost |
|---|---|---|
| `embed` | `embed` | The spec inserts an image or object at a cursor. Tsugi's `embed` is a tool frame under the lesson navigation. |
| `frame` | `_self` | Close. A named frame is not preserved. |
| `iframe` | `modal` | The spec is an iframe in the page. Tsugi opens a dialog and hides the lesson navigation. |
| `window` | `_blank` | A `windowTarget` of `_self` would instead store `_self`. Any other `windowTarget` name is dropped. |
| `popup` | `_blank` | Popup versus tab, and the requested size. |
| `overlay` | `modal` | Lightbox versus Tsugi's dialog. |
| `none` | no lesson link | Must not become an empty `target`. An empty tool target is currently the in-page embed. `none` means there is nothing to open. |

## Deep Linking 2.0

[LTI Deep Linking 2.0](https://www.imsglobal.org/spec/lti-dl/v2p0) replaces the
single `presentationDocumentTarget` field. A returned item is one of several
types. Presentation is a set of optional properties on that item, and an item
may include more than one.

The request claim `accept_presentation_document_targets` is an array whose
members are `embed`, `window`, and `iframe`. There is no `frame`, `popup`,
`overlay`, or `none`. Tsugi's request currently sends `["iframe", "window"]`
and `accept_types` of `ltiResourceLink` only.

A `link` is an ordinary URL. An `ltiResourceLink` is a tool launch. They are
different types. Both may carry `window` and `iframe`. The HTML-fragment
case is separate again.

| Property | On a `link` | On an `ltiResourceLink` |
|---|---|---|
| `embed` | `{ "html": "<fragment>" }`. Direct HTML. The platform must sanitize it. This is not a request to launch a tool inline. | Not a property of `ltiResourceLink`. An HTML fragment is type `html`, or a `link` that also has `embed`. |
| `window` | New window or tab: optional `targetName`, `width`, `height`, `windowFeatures`. | Same object. The launch URL is the item's `url`. |
| `iframe` | Embed with an iframe: required `src`, optional `width` and `height`. `src` may differ from the link URL. | Preferred iframe size only: optional `width` and `height`. There is no `src`. The launch URL is the item's `url`. |

Section 4.6.2 is the migration guidance from 1.0. It reduces presentation to
embedded code, iframe, or new window:

| Deep Linking 1.0 | Deep Linking 2.0 |
|---|---|
| `embed` | `embed` |
| `frame` | `window` with target self |
| `iframe` | `iframe` |
| `window` | `window` |
| `popup` | `window` or `iframe`, by how the platform renders a popup |
| `overlay` | `window`, `embed`, or `iframe`, by how the platform renders an overlay |
| `none` | an empty set of presentation properties |

**Proposed selection when one item offers several properties. Not
implemented.** Do not treat a 2.0 `embed` HTML fragment as `embed` in Tsugi.
That fragment is markup, not a launch. For an `ltiResourceLink`, if `iframe`
is present store `modal`; otherwise if `window` is present store `_blank`.
A `window.targetName` of `_self` is the migration image of 1.0 `frame` and
would store `_self`. For a `link`, `iframe` still stores `modal` under the
same incoming-`iframe` rule, and that still loses the spec's "iframe in the
page." A bare `html` item does not become a lesson launch target.

Tsugi does not advertise `embed` in `accept_presentation_document_targets`
just because `embed` is one of Tsugi's stored names. The request list stays
the presentations this platform is willing to place.

## Consolidated map

Status is **now** (implemented), **proposed** (documented only), or
**decision** (a Tsugi rendering choice, not a spec equivalence).

| Source | Value | Tsugi | Status | Loss or note |
|---|---|---|---|---|
| Cartridge `url/@target` | `_blank` | `_blank` | proposed | Standard attribute. Not read today. |
| Cartridge `url/@target` | `_self` | `_self` | proposed | |
| Cartridge `url/@target` | `_parent`, `_top`, frame name | `_blank` | proposed | No stored experience for those contexts. |
| Cartridge `url/@windowTarget` | `_blank`, `blank` | `_blank` | now | Attribute name is not in the 1.1 or 1.2 schema. |
| Cartridge `url/@windowTarget` | `_self`, `self` | `_self` | now | |
| Cartridge `url/@windowTarget` | `modal` | `modal` | now | Tsugi convention. |
| Cartridge `url/@windowTarget` | `window` | `_blank` | now | LTI word accepted on import. |
| Cartridge `url/@windowTarget` | `iframe` | `modal` | now | Decision. |
| Cartridge `url/@windowTarget` | `frame` | `_self` | now | |
| Cartridge, no target | | `_blank` | now | |
| LOM `tsugi.launch_presentation_document_target` | `_blank`, `_self`, `modal`, `embed` | same | now | Tsugi extension. Wins over `windowTarget` when present. |
| LOM entry | `inline` | `embed` | now | Old alias. |
| LOM entry | `window`, `iframe`, `frame` | `_blank`, `modal`, `_self` | now | Old LTI words in that entry. |
| LTI launch | `window` | `_blank` | decision | Launch is outbound. This is the inverse used on import of that word. |
| LTI launch | `frame` | `_self` | decision | |
| LTI launch | `iframe` | `modal` | decision | Spec iframe is in-page. Tsugi modal hides the lesson navigation. |
| Stored → LTI 1.1 | `_blank`, `_self`, `modal`, `embed` | sends `window`, `frame`, `iframe`, `iframe` | now | `modal` and `embed` are the same parameter. Chrome differs. |
| Stored → LTI 1.3 | `_self` | sends `window` | now | `frame` is collapsed. See recommendations. |
| Stored → LTI 1.3 | empty | sends `window` | now | UI still embeds. See recommendations. |
| DL 1.0 | `embed` | `embed` | proposed | Insertion-point media versus a lesson frame. |
| DL 1.0 | `frame` | `_self` | proposed | |
| DL 1.0 | `iframe` | `modal` | proposed | In-page iframe versus a dialog. |
| DL 1.0 | `window` | `_blank` | proposed | `windowTarget` `_self` stores `_self`. Other names dropped. |
| DL 1.0 | `popup` | `_blank` | proposed | Size dropped. |
| DL 1.0 | `overlay` | `modal` | proposed | Lightbox versus dialog. |
| DL 1.0 | `none` | no link | proposed | Not an empty target. |
| DL 2.0 `ltiResourceLink.iframe` | | `modal` | proposed | Size dropped. Not an HTML fragment. |
| DL 2.0 `ltiResourceLink.window` | | `_blank` | proposed | `targetName` `_self` stores `_self`. |
| DL 2.0 `embed.html` | | not a launch target | proposed | Markup to sanitize, not `embed`. |
| DL 2.0 migration of `none` | empty presentation set | no link | proposed | |

## Recommended implementation changes

Not done. Listed so they can be reviewed before any code change.

1. Import `url/@target` as well as `url/@windowTarget`. Prefer `target` when
   both are present.
2. Export `url/@target` with an HTML name. Stop writing `windowTarget`. Keep
   the LOM entry so `modal` and `embed` still round-trip.
3. On an LTI 1.3 resource-link token, send `frame` for `_self` instead of
   collapsing it to `window`.
4. For an empty tool target, send `iframe` on both 1.1 and 1.3. The lesson
   UI already embeds that launch. Omitting the 1.1 parameter and sending
   `window` on 1.3 contradict that chrome.
5. When a Deep Linking return is stored, use the proposed tables above.
   Do not map 1.0 `none` or a 2.0 item with no presentation properties to an
   empty target. Do not treat a 2.0 `embed.html` fragment as a lesson
   `embed`.
