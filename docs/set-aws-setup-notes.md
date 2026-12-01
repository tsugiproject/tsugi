# Amazon SES Setup Runbook — CC4E / Tsugi

_Last reviewed: August 10, 2026_

This README records the actual setup path we used for Amazon Simple Email Service (SES), including the questions that came up and the answers/decisions we made. It is intended both as a repeatable setup checklist and as a reminder of why each piece exists.

The concrete setup described here uses:

- Sending domain: `cc4e.com`
- AWS Region: `us-east-2` (Ohio)
- Custom MAIL FROM domain: `bounce.cc4e.com`
- Configuration set: `cc4e-mail` (or the existing configuration set if already created under another name)
- SES event destination: `cc4e-ses-events`
- SNS topic: `cc4e-ses-events`
- HTTPS webhook: `https://www.cc4e.com/ses/sns`
- DNS provider: Cloudflare
- Application: PHP / Tsugi
- Suppression source of truth: application database (`mail_suppress`)
- No Lambda required
- No dedicated IP pool
- No tenant management
- Shared SES IPs
- Production access granted in `us-east-2`

> **Important:** SES resources are regional. The domain identity, production access, configuration sets, sending quotas, and related SES resources described here are in `us-east-2`. The web/application server itself may be in another AWS Region; that is fine. The application must explicitly use the SES `us-east-2` endpoint/region.

Tsugi `config.php`, the mail tables, and the admin test are in [ses-design.md](ses-design.md). [ses.md](ses.md) is the short index.

The domain, region, and resource names below are from one installation. Substitute your own domain and names. Create the identity, configuration set, and SNS topic in the region where you request production access, and set `$CFG->ses_region` to that region.

Each Tsugi installation gets its own configuration set and SNS topic. Subscribe the topic to that installation's `{apphome}/ses/sns`. Bounce and complaint events then update that installation's `mail_suppress` table. Installations that share an AWS account still keep separate configuration sets and topics.

The From address has to be on the domain identity you verify. Verify the DNS domain (`example.com`), not the `www` hostname. A common MAIL FROM name is `bounce.example.com`.

## Where the work happens

The steps below move between three places. They are often three different companies. Do them in this order.

1. **Your mail provider, first.** Whoever receives mail for the domain: IONOS, Google Workspace, Fastmail, the ISP, or someone else. Create the address you will send from, such as `no-reply@example.com`. You use that same address in the SES identity and in `$CFG->mail_from`. SES does not create this mailbox.

   If people should reply somewhere else, create that mailbox too and put it in `$CFG->mail_reply_to`.

   Leave the domain's MX records pointed at this mail provider. Do not create a mailbox for the bounce subdomain (`bounce.example.com`). That name is only DNS, added later.

2. **Amazon Management Console → Amazon SES.** Verify the domain of the address you just created, copy the DNS values SES shows you, create the configuration set, and request production access. Stay in the region you chose. The region control is in the console header.

   Two other AWS screens are easy to miss because they are not inside SES:

   - **Amazon SNS** — the topic that receives delivery, bounce, and complaint events, and the HTTPS subscription to this Tsugi installation's `{apphome}/ses/sns`. Same AWS account, same region as SES.
   - **IAM** — the instance role, or the send-only user and access key, that the PHP app uses to call SES. IAM is its own service in the console.

3. **Your DNS provider.** Whoever hosts the DNS zone: DreamHost, Cloudflare, the registrar, or someone else. SES displays the records. You publish them here. This writeup's panel notes use Cloudflare because that is where the example zone lived. DreamHost and other panels take the same type, name, and value.

   Publish here:

   - Three Easy DKIM CNAMEs
   - The MAIL FROM MX and SPF TXT on the bounce subdomain
   - The DMARC TXT

   The SES feedback MX belongs only on the bounce subdomain. The domain's own MX stays pointed at the mail provider.

---

## 1. Mental model

The outbound architecture is:

```text
PHP / Tsugi
    |
    | SendEmail / SendBulkEmail
    v
Amazon SES (us-east-2)
    |
    | configuration-set events
    v
Amazon SNS topic: cc4e-ses-events
    |
    | HTTPS POST
    v
https://www.cc4e.com/ses/sns
    |
    v
mail_suppress / delivery bookkeeping
```

The responsibilities are:

- **SES** — sends the email.
- **Configuration Set** — tells SES what extra behavior/event publishing applies to a send.
- **SNS** — distributes SES events to subscribers.
- **PHP webhook** — receives and processes SES events.
- **`mail_suppress`** — durable application-level suppression state.
- **Send-time gate** — checks suppression before every bulk/marketing send.

No Lambda is required for this architecture.

---

# Part I — SES account and domain setup

## Create the address first

**Where:** Your mail provider (IONOS, Google Workspace, Fastmail, the ISP). Do this before you open Amazon SES.

Create the address you will send from, such as `no-reply@example.com`. That address is what you put in `$CFG->mail_from`, and its domain is the identity you verify in SES. If replies should land somewhere else, create that mailbox as well and put it in `$CFG->mail_reply_to`.

The domain's MX records already point at this mail provider. That is what delivers mail to the mailbox.

If you verify a single email address in SES instead of the whole domain, SES sends a confirmation link to this mailbox. The mailbox has to exist or that link never arrives. Verifying the domain with Easy DKIM uses DNS and does not send that link. Create the address first either way.

Once the mailbox exists, point Tsugi at it in `config.php`:

```php
$CFG->mail_from = 'cc4e@dr-chuck.com';
$CFG->mail_reply_to = 'cc4e@dr-chuck.com';
$CFG->owneremail = 'cc4e@dr-chuck.com';
```

One mailbox can fill all three. Set `$CFG->mail_reply_to` to another address only when replies should go somewhere other than `$CFG->mail_from`.

On a [tsugi-build](https://github.com/tsugiproject/tsugi-build) multi-host server, each vhost has its own mailbox. Set `ServerAdmin` once. `common/multi-config.sh` writes that value onto the Apache virtual host, and the site script can write the same address into `config.php`:

```bash
export ServerAdmin=nightly@dr-chuck.com

cat ...

\$CFG->owneremail = '$ServerAdmin';
\$CFG->mail_from = '$ServerAdmin';
\$CFG->mail_reply_to = '$ServerAdmin';

EOF
```

Do not create a mailbox, website, or hosting account for the bounce subdomain. That name is only the MX and SPF records you add later at the DNS provider. Nothing about it goes in `config.php`. SES applies it to mail from the verified domain on its own.

## 2. Choose the AWS Region first

**Where:** Amazon Management Console → Amazon SES. Select the region before you create anything.

Before creating anything, select the SES AWS Region.

For this setup:

```text
us-east-2 (Ohio)
```

This matters because SES identities and production access are regional. If `cc4e.com` is verified in `us-east-2`, the application should construct its SES client with:

```php
'region' => 'us-east-2'
```

### FAQ: Does the web server need to be in the same AWS Region?

**No.** An EC2/PHP server in another Region can call SES in `us-east-2` normally.

The important thing is that the application sends to the SES Region where the identity is verified and where production access was granted.

---

## 3. Choose a pricing plan

For an ordinary educational/bulk sending application, start with the basic/Essentials SES plan unless there is a clear reason to buy a higher tier.

We deliberately skipped:

- Pro solely for the sake of sending
- Enterprise
- Dedicated IPs
- Tenant management

AWS pricing changes, so check the SES console/pricing page rather than treating old dollar figures in documentation as permanent.

---

## 4. Create the sending domain identity

**Where:** Amazon Management Console → Amazon SES.

In SES:

```text
SES
→ Configuration
→ Identities
→ Create identity
→ Domain
```

Use:

```text
cc4e.com
```

Do **not** use:

```text
www.cc4e.com
```

The domain identity should be the DNS domain, not the web hostname.

Verifying `cc4e.com` allows SES DKIM identity inheritance for addresses below the domain, such as:

```text
newsletter@cc4e.com
cc4e@cc4e.com
noreply@cc4e.com
```

On that same screen, SES offers three options:

| Option | What to do |
|---|---|
| Assign a default configuration set | Leave it off for now. The configuration set does not exist yet. Tsugi sends the set name on each message when `$CFG->ses_configuration_set` is set. After you create this installation's set (section 14), you can come back and assign that set as the default so a send that omits the name still publishes events. Do not assign another installation's set. |
| Assign to a tenant | Leave it off. This setup does not use SES tenants. |
| Use a custom MAIL FROM domain | Turn it on. The fields for it are section 5, on this same screen, before you save. |

---

## 5. Fill in the create-identity form

**Where:** Amazon SES, on the create-identity screen, before you save. The bounce name is not a mailbox, a website, or a hosting account.

1. **MAIL FROM domain.** The box shows the verified domain as a suffix, such as `.tsugi.org`. Type only `bounce`. SES saves `bounce.tsugi.org`. It has to be a subdomain of the identity you are verifying.

2. **Behavior on MX failure.** Choose **Use default MAIL FROM domain**. If the bounce MX record is missing or wrong, SES still sends and uses an `amazonses.com` MAIL FROM address. **Reject message** drops the mail.

3. **Publish DNS records to Route 53.** Leave this off unless the domain's name servers are Route 53. `tsugi.org` is on Cloudflare (`abby.ns.cloudflare.com` and `isaac.ns.cloudflare.com`). Cloudflare and DreamHost need the switch off. Check another domain with `dig NS example.com` before turning it on.

4. **Advanced DKIM settings.** **Identity type** is **Easy DKIM**. Leave **Deterministic Easy DKIM** and **BYODKIM** unselected. Deterministic Easy DKIM reuses another region's DNS. BYODKIM asks you for your own private key. **DKIM signatures** stays **Enabled**. Turning it off sends unsigned mail.

Create the identity. The next page has two **Publish DNS records** blocks, sections 6 and 7. Each has **Download .csv record set**. SES can take up to 72 hours to see the records.

---

## 6. Publish the Easy DKIM records

**Where:** Your DNS provider. This is the first **Publish DNS records** block on the identity page.

SES shows three CNAME records. There are three because SES manages the DKIM keys and rotates them. Copy the Name and Value from the page. A different identity gets different tokens. For `tsugi.org` the page showed:

```text
Type   Name                                                     Value
CNAME  cvdnwqerektf4mvy7vmlnceb4n5r3xhv._domainkey.tsugi.org   cvdnwqerektf4mvy7vmlnceb4n5r3xhv.dkim.amazonses.com
CNAME  37yvcbg2nqpex4w3ljtarlkmhlsp56kn._domainkey.tsugi.org   37yvcbg2nqpex4w3ljtarlkmhlsp56kn.dkim.amazonses.com
CNAME  3jmjxnzagu3uxd3rwgeqqg52h5ykhorb._domainkey.tsugi.org   3jmjxnzagu3uxd3rwgeqqg52h5ykhorb.dkim.amazonses.com
```

In Cloudflare or DreamHost, the name is the token plus `._domainkey`. The panel appends `.tsugi.org`. The target is the full `dkim.amazonses.com` hostname. On Cloudflare, leave the proxy off (DNS only).

---

## 7. Publish the MAIL FROM records

**Where:** Your DNS provider. This is the next block on the identity page, **Custom MAIL FROM domain**.

Messages sent through SES are marked as coming from your domain instead of a subdomain of `amazonses.com`. **MAIL FROM configuration** stays **Pending** until SES sees these records.

For `tsugi.org` the page showed:

```text
MAIL FROM domain          bounce.tsugi.org
Behavior on MX failure    Use default MAIL FROM domain

Type  Name                Value
MX    bounce.tsugi.org    10 feedback-smtp.us-east-2.amazonses.com
TXT   bounce.tsugi.org    "v=spf1 include:amazonses.com ~all"
```

In Cloudflare or DreamHost the name is `bounce`. For the MX, the mail server is `feedback-smtp.us-east-2.amazonses.com` and the priority is `10`. Do not put `10` in the server field. The TXT value is the SPF string. On Cloudflare, leave the proxy off. There is still no mailbox for `bounce`. SES requires exactly one MX on that name. The `feedback-smtp` hostname uses the SES region you selected. A domain verified in another region shows that region's host.

---

## 8. Add DMARC

**Where:** Your DNS provider. SES may suggest the value. You publish the TXT record in the domain's zone.

SES may suggest a DMARC record such as:

```text
Type: TXT
Name: _dmarc
Value: "v=DMARC1; p=none;"
```

`p=none` is a monitoring/non-enforcement policy. It is a reasonable starting point while establishing the sender.

Do not casually change to a stricter DMARC policy until the domain's legitimate senders are understood.

---

## 9. Wait for verification

**Where:** Watch the identity in Amazon Management Console → Amazon SES. The records it is checking are the ones you published at the DNS provider.

After the DNS records are published, SES checks them. The identity page says detection can take up to 72 hours. **Custom MAIL FROM domain** stays **Pending** until the MX and TXT are visible.

A reload button sits at the top of the identity page, next to the domain name. After you publish the records at the DNS provider, press it. When the records have propagated, the page shows:

- Identity status: **Verified**
- DKIM configuration: **Successful**
- MAIL FROM configuration: **Successful**

The time it takes for things to be checked and verified depend on how your DNS provider caches its DNS entries.  SO if at first you don't get all clear, be patient.

---

# Part II — Deliverability options and optional SES features

## 10. Virtual Deliverability Manager

**Where:** Amazon SES console, left navigation, **Virtual Deliverability Manager**. This is not on the create-identity page. It is an account setting for the region you have selected, not a setting on each domain. Another region starts with it off. After it is on, a configuration set can override engagement tracking and optimized shared delivery for the mail that uses that set.

If it is already on in this region, skip the wizard. A new domain or host does not turn it on again. Open **Settings** under **Virtual Deliverability Manager**. **Subscription overview** shows that it is on. **Additional settings** shows engagement tracking and optimized shared delivery. For this setup those should be engagement tracking off and optimized shared delivery on. Choose **Edit** in **Additional settings** if they are not, then **Submit settings**.

If it is off, choose **Get started with Virtual Deliverability Manager**. The wizard asks two questions. On **Select engagement tracking**, choose **Turn off engagement tracking**. On **Select optimized shared delivery**, leave it on. Then **Enable Virtual Deliverability Manager**. The same left-nav item then opens **Settings**, and the **Dashboard** item appears only after it is enabled.

VDM can expose deliverability information and optimized shared delivery.

For this setup, the general preference was:

```text
Virtual Deliverability Manager:   useful / enable if included in chosen plan
Engagement tracking:              OFF initially
Optimized shared delivery:        ON
```

### Why leave engagement tracking off initially?

Open/click tracking is not necessary to determine whether the sending list is healthy, and it introduces tracking pixels and/or link rewriting.

Delivery, bounce, complaint, and subscription events can be handled without tracking opens and clicks.

---

## 11. Auto Validation

If Auto Validation is available under the selected plan and the pricing is acceptable, it can be enabled at the account level and left at the SES-managed threshold.

Do not override it in every configuration set unless a specific configuration set needs different behavior.

Remember that validation/pricing changes over time. Check the current SES console and pricing page before making a cost assumption.

---

## 12. Dedicated IP pool

### FAQ: Do we need a dedicated IP pool?

**No, not for this setup.**

Use the SES shared pool, optionally with optimized shared delivery.

Dedicated IPs are more appropriate when there is enough steady sending volume to establish and maintain a dedicated IP reputation. Low or irregular volume can be a poor fit.

Leave:

```text
Dedicated IP pool: none
```

---

## 13. Tenant management

### FAQ: Do we need a tenant?

**No.**

Tenant management is useful when one SES account is isolating multiple customers/business units/applications and their reputations.

For one application/domain, it is unnecessary complexity.

### FAQ: Is a tenant “below” the SES account rather than above a domain?

Yes. A useful mental model is:

```text
AWS account
  └── SES Region
       ├── identities
       ├── configuration sets
       ├── SNS/event plumbing
       └── optional tenants
```

A tenant is a logical isolation mechanism inside SES, not something that must be created in order to verify a domain.

---

# Part III — Configuration Set

## 14. Create a configuration set

**Where:** Amazon Management Console → Amazon SES.

A configuration set is a named bundle of SES rules/options applied to outgoing messages.

Use a meaningful name such as:

```text
cc4e-mail
```

### FAQ: What is a configuration set?

Think:

```text
Domain identity      = who is allowed to send
Configuration set   = what SES should do/track when mail is sent
SNS                  = where SES reports what happened
```

A configuration set can publish delivery/bounce/complaint events and can carry other per-send settings.

The application may specify it during `SendEmail` / `SendBulkEmail`, or SES can apply a default configuration set associated with an identity.

---

## 15. Configuration set options

Recommended choices for this use case:

```text
Sending IP pool:              default/shared
Custom redirect domain:       OFF
TLS required:                 usually OFF
Maximum delivery duration:    default / unset
Reputation metrics:           ON
Auto Validation override:     OFF
Suppression override:         OFF
VDM override:                 OFF
Archive outbound email:       OFF
Tenant:                       none
Tags:                         optional
```

When finish, press "Create Set".

### FAQ: What is Maximum delivery duration?

It is the amount of time SES should continue retrying when a receiving server temporarily refuses mail.

For newsletter/course mail, leave the normal/default retry behavior.

A shortened duration makes more sense for time-sensitive messages such as one-time login codes.

### Why not require TLS?

If “TLS Required” is enabled, SES will refuse delivery if it cannot establish the required secure transport with the receiving mail server.

For ordinary course/newsletter mail, maximizing successful delivery is generally preferable unless the application has a policy requiring TLS-only delivery.

### Why enable reputation metrics?

It provides bounce/complaint metrics that can be viewed through CloudWatch and is useful while establishing the sender.

### Why not override the account suppression list?

The account-level suppression behavior should remain in force unless there is a deliberate reason for one configuration set to behave differently.

### Why turn archive off?

We do not need SES to archive a copy of every outgoing message for this system.

---

# Part IV — SES events → SNS → PHP webhook

## 16. Add an Event Destination to the configuration set

**Where:** Amazon Management Console → Amazon SES, inside the configuration set.

```text
Event destinations
→ Add destination
```

The wizard asks for the events first, then the destination.

1. Select the events and turn on event publishing. Select at least:

```text
Rejects
Deliveries
Hard bounces
Complaints
Delivery delays
Subscriptions
```

Open and Click events are not needed unless engagement tracking is intentionally enabled.

2. Choose the destination type **Amazon SNS**, and give the destination a name. The example name is `cc4e-ses-events`. Then choose the SNS topic, or create one. The destination name and the topic name can be the same string. They are different objects: the destination name lives on the configuration set, and the topic name lives in SNS. This writeup uses `cc4e-ses-events` for both.

This screen does not ask for a subscriber. SES only publishes to the topic. The HTTPS subscriber is added on the topic itself, in Amazon SNS. That is section 19.

---

## 17. Create the SNS topic

**Where:** The SNS destination step in section 16 can create the topic. You can also open **Amazon SNS** from the console service list. SNS is not a page inside the SES configuration set.

SNS topics live in **Amazon Simple Notification Service**, not inside SES. The topic name can match the event-destination name from section 16.

Create:

```text
SNS topic: cc4e-ses-events
```
Note: SNS is a different service than SES.  Make topics there.

Keep the SNS topic in the same Region as this SES setup when possible:

```text
us-east-2
```

Then select that topic as the configuration set's SNS destination.

### FAQ: What is SNS?

SNS is **Amazon Simple Notification Service**.

It is a publish/subscribe notification system:

```text
SES publishes an event
       ↓
SNS topic
       ↓
one or more subscribers
```

Subscribers can include:

- HTTPS endpoints
- Lambda
- SQS
- email
- other supported AWS consumers

For this project, SNS pushes events to the PHP webhook.

### FAQ: Is SNS our Lambda?

Not literally, but **SNS eliminates the need for Lambda in this architecture**.

We do not need AWS to run application code in Lambda. SNS can POST the event directly to our PHP endpoint.

```text
SES → SNS → PHP
```

is enough.

### FAQ: SNS versus SQS?

A useful simplified model:

```text
SNS = publish/push/fan-out now
SQS = durable queue; hold work until a consumer receives and deletes it
```

SNS retries failed HTTP delivery, but it is fundamentally a notification/fan-out system.

SQS is appropriate when a durable queue and explicit consumer acknowledgement/deletion are desired.

If this system later needs stronger buffering:

```text
SES → SNS → SQS → worker
```

is an option.

It is not necessary for the initial CC4E setup.

---

## 18. Build the HTTPS webhook before subscribing it

This does not need to have outbound fully configured - the URL must exist and accept a ping-like post
to be confirmed.

Webhook:

```text
POST https://www.cc4e.com/ses/sns
```

The endpoint should:

1. Accept SNS HTTP POSTs without requiring a login/session/cookie.
2. Read the raw JSON SNS envelope.
3. Verify the SNS signature before trusting the message.
4. Reject unexpected `TopicArn` values.
5. Handle `SubscriptionConfirmation`.
6. Handle `Notification`.
7. Be idempotent because SNS may retry.
8. Respond quickly.

### SNS signature verification

Do not trust an arbitrary POST just because it resembles an SNS message.

Verification should include:

- HTTPS certificate retrieval
- validation that the signing certificate is an SNS/AWS signing certificate
- normal certificate trust validation
- validation of the SNS signature
- validation that `TopicArn` equals the expected topic ARN

Store/configure the expected SNS topic ARN rather than accepting messages from arbitrary SNS topics.

---

## Set `$CFG->ses_region` before you subscribe

**Where:** The Tsugi `config.php` next to `tsugi.php`. Do this before **Create subscription** in section 19.

`/ses/sns` is registered only when `$CFG->ses_region` is set. Until then a POST returns Tsugi's HTML Not Found page, and SNS cannot confirm. Access keys are not required for this. They are for sending, in section 33.

```php
$CFG->ses_region = 'us-east-2';
$CFG->ses_configuration_set = 'cc4e-mail';
```

Use the region where you verified the domain, and the configuration set from section 14.

The endpoint is `$CFG->wwwroot` plus `/ses/sns`. `wwwroot` is the URL of the folder that contains `tsugi.php`. On an embedded install that includes `/tsugi`:

```text
https://nightly.tsugi.org/tsugi/ses/sns
```

When `tsugi.php` is the document root, there is no `/tsugi` prefix: `https://example.com/ses/sns`. Do not use `$CFG->apphome`. The outer site rewrites to `koseu.php`, which does not register this route.

POST an empty body to that URL before you create the subscription. Substitute your own `$CFG->wwwroot`:

```bash
curl -sS -D - -X POST "https://nightly.tsugi.org/tsugi/ses/sns" \
  -H "Content-Type: application/json" \
  --data ''
```

A live route answers with plain text, not an HTML page:

```text
HTTP/2 400
content-type: text/plain; charset=UTF-8

Empty body
```

`Invalid SNS JSON` is the same success for this check: the route ran and rejected a body that is not an SNS envelope. An HTML **Not Found** page means `$CFG->ses_region` is not set, or the URL is not `$CFG->wwwroot`.

## 19. SNS subscription handshake

**Where:** Amazon Management Console → **Amazon SNS**, same region as SES. Not inside the SES configuration set.

Open **Topics**, click the topic, and choose **Create subscription**. The endpoint is `$CFG->wwwroot/ses/sns` from the section above. That URL has to answer before you create the subscription.

```text
Amazon SNS
→ Topics
→ the topic from section 16
→ Create subscription
```

Use:

```text
Protocol: HTTPS
Endpoint: https://nightly.tsugi.org/tsugi/ses/sns
Enable raw message delivery: off
```

Leave **Enable raw message delivery** off. Tsugi reads the SNS envelope (`Type`, `Message`, and the signature). Raw delivery posts only the inner SES event, and the webhook rejects it.

SNS immediately sends a `SubscriptionConfirmation` POST.

The endpoint must verify the SNS message and then confirm the supplied subscription (for example by following the verified `SubscribeURL`).  Good thing you pre-checked the URL in the previous step.

SNS will not send ordinary notifications to the HTTP endpoint until the subscription is confirmed.

### FAQ: SNS subscription stays Pending / webhook mysteriously fails behind Cloudflare?

If the site is behind a **Cloudflare proxy** and SNS confirmation or event POSTs fail (subscription stuck **Pending**, 403s, or challenge HTML instead of the app’s plain-text response), check **Bot Fight Mode** (Cloudflare → Security → Settings).

Bot Fight Mode can block Amazon SNS’s machine POSTs. Turn it off for the zone, or add a WAF/firewall exception so `/ses/sns` accepts SNS without a bot challenge.

If SNS subscription/webhook mysteriously fails and the site is behind Cloudflare, check Bot Fight Mode. That check would have saved a substantial amount of swearing.

### FAQ: Did we need the webhook in production before finishing the SES event destination?

**No.**

It was safe to finish:

```text
SES configuration set → SNS topic
```

first.

The webhook needed to be ready only before creating the **SNS HTTPS subscription**, because that is when SNS sends the confirmation request.

---

# Part V — Application event handling and suppression

## 20. Durable application suppression table

The application owns its suppression state.

Representative schema:

```text
mail_suppress

suppress_id
email                 normalized lowercase, UNIQUE
reason                bounce | complaint | unsubscribe
scope                 all | bulk        (recommended)
detail
message_id
created_at
updated_at
```

Recommended semantics:

```text
Permanent bounce  → suppress all mail
Complaint         → suppress all mail
Unsubscribe       → suppress bulk/marketing
Transient bounce  → log only
```

Do not let a normal newsletter unsubscribe accidentally disable transactional/account-critical email unless that is explicitly the desired policy.

A reason precedence such as:

```text
complaint > bounce > unsubscribe
```

can keep an upsert from weakening an existing suppression state.

---

## 21. Gate every send

All mail should pass through one central send-time gate.

Conceptually:

```php
if (Mail::isSuppressed($email, $purpose)) {
    // Skip before calling SES
}
```

The suppression table is not merely informational. It must be checked immediately before transport.

---

## 22. Delivery events as “known good” evidence

A SES **Delivery** event means SES successfully handed the message to the recipient's mail server.

It is not proof that:

- the recipient opened it,
- it landed in the inbox rather than spam,
- a human read it.

But it is excellent list-hygiene evidence.

Maintain a field such as:

```text
last_delivered_at
```

rather than calling it “verified”.

Useful interpretation:

```text
Delivery     → recent evidence the destination accepted mail
Hard bounce  → bad; suppress
Complaint    → suppress
Unsubscribe  → address works, but recipient does not want this mail class
No event     → unknown/pending
```

---

## 23. One logical recipient per email

Prefer one recipient per logical SES message rather than a single MIME message with many BCC recipients.

This makes delivery/bounce/complaint correlation much cleaner:

```text
recipient
  ↓
SES message ID
  ↓
delivery/bounce/complaint
  ↓
one recipient record
```

For efficiency, SES `SendBulkEmail` can submit multiple independent destinations in a single API request.

---

# Part VI — Unsubscribe

## 24. SES does not automatically add an unsubscribe link

A configuration set and “bulk” classification do **not** automatically add an unsubscribe link.

There are two broad strategies:

1. SES Contact Lists / SES subscription management
2. Application-owned unsubscribe handling

We chose **application-owned unsubscribe handling** because Tsugi already has its own user/suppression state.

---

## 25. Add visible and one-click unsubscribe

For bulk/marketing email, add:

```text
List-Unsubscribe: <https://www.cc4e.com/util/unsubscribe.php?...signed params...>
List-Unsubscribe-Post: List-Unsubscribe=One-Click
```

Also include a visible `Unsubscribe` link in the HTML/text footer.

Transactional email should not automatically receive these bulk unsubscribe headers.

### One-click endpoint behavior

The unsubscribe endpoint should support:

```text
GET
  → validate signed token
  → show confirmation UI
  → user confirms
  → mark unsubscribe

POST List-Unsubscribe=One-Click
  → validate signed token
  → no session/login requirement
  → immediately mark unsubscribe
  → return HTTP 200 quickly
```

The POST must be idempotent.

The URL should be a signed capability URL because Gmail/other mailbox providers may POST to it without the user's application session.

---

# Part VII — Production access

## 26. Sandbox meaning

While an SES account is in the sandbox, normal sending is restricted. Test recipient identities may need to be verified.

A “verified recipient” in this context means an email address whose owner completed AWS's SES verification process.

This is **not** the same thing as paid/automated email-address validation.

### Practical sandbox testing

Verify one or two email addresses you control and use those to test initial sending.

---

## 27. Request production access

**Where:** Amazon SES console, same region as the identity. Left navigation → **Account dashboard**. This is not the identity page and not the configuration set.

At the top of that page, the sandbox warning says your account is in the sandbox. Choose **View Get set up page**, then **Request production access**. If you already have a verified domain, **Get set up** offers the same request.

Production access is per account and per region, not per domain. A new host in a region that is already out of the sandbox does not need another request. Verify the new domain in that same region. `tsugi.org` was verified in `us-east-2`, which already has production access, so no new request is required. A new region starts in the sandbox even when another region is already in production.

Once:

- domain verification works,
- DKIM is working,
- MAIL FROM is configured,
- event handling is planned/working,

request production access.

When the form asks for one mail type and both could apply, choose whichever is the majority use case. For this setup we chose:

```text
Marketing
```

Use a website that clearly represents the sender, preferably:

```text
https://www.cc4e.com
```

Production access for this setup was granted in:

```text
us-east-2
```

Once out of the sandbox, ordinary unverified recipient addresses can be used subject to the account's sending quota/rate.

---

## 28. Check quota and rate before a large campaign

In the SES console, inspect:

- daily sending quota
- maximum send rate
- current reputation/bounce/complaint metrics

Do not assume a quota from another account or Region applies here.

Use the SES mailbox simulator for controlled testing of success/bounce/complaint behavior rather than intentionally creating harmful reputation events with random addresses.

---

# Part VIII — Cost notes

Costs change, so this section intentionally avoids treating specific 2026 numbers as permanent.

The deliberately inexpensive architecture is:

```text
SES shared sending
+ SNS HTTPS events
+ modest CloudWatch reputation metrics
+ existing PHP server
```

We intentionally avoided:

- dedicated IP charges
- tenant management complexity
- Lambda (not needed)
- unnecessary message archiving
- unnecessary open/click tracking

At modest tens-of-thousands-of-email scale, SES/SNS event plumbing is generally inexpensive, but always check the current AWS pricing pages and Cost Explorer.

CloudWatch can become expensive with large quantities of logs or high-cardinality custom metrics; this design does not require that.

---

# Part IX — FAQ recap

## Is incoming email possible with SES?

Yes, but it is a separate receiving architecture from the outbound setup in this README. SES can route received mail through receipt rules to services such as S3, Lambda, and SNS depending on the receiving feature/Region in use.

For a simple “run PHP when mail arrives” design, a small AWS bridge can POST to an application, but this is unrelated to the outbound SES→SNS event webhook described above.

## Does outgoing SES require Lambda for events?

No.

```text
SES → SNS → HTTPS/PHP webhook
```

works without Lambda.

## Do delivery events arrive one address at a time?

Do not design code around a fragile assumption about batching. Parse the recipients represented by the event and make the handler idempotent.

Using one logical recipient per SES message makes correlation much easier.

## Is an unsubscribe evidence that the address is valid?

Yes in the practical sense that a human/mail system received enough of the message to act on it—but it means “do not send this class of mail,” so it must still be suppressed appropriately.

## Should soft/transient bounces suppress immediately?

No. Log them. Suppress permanent/hard bounces.

## Should permanent bounces and complaints be treated seriously?

Yes. They should immediately suppress future sending. Good bounce/complaint handling protects sender reputation.

---

# Part X — IAM credentials for the application

**Where:** Amazon Management Console → IAM. Then put the region and, if you use a key, the key and secret in the Tsugi server's `config.php`. Never commit them.

This is intentionally the **last step**. Do not create application credentials until the SES configuration itself is ready.

## 29. First choice: use an IAM role if possible

If the PHP application runs on EC2 and the AWS environment permits attaching an IAM role to the instance/task, prefer temporary role credentials over long-lived access keys.

AWS recommends temporary credentials where practical.

If this is a university-managed AWS environment, ask whether an instance role can be granted the SES send permissions before creating a long-lived IAM user key.

If a role is not practical, create a dedicated IAM user for SES sending as described below.

---

## 30. Create a dedicated IAM policy

In AWS:

```text
IAM
→ Policies
→ Create policy
→ JSON
```

A simple send-only policy for the SES v2 APIs used by the application is:

```json
{
  "Version": "2012-10-17",
  "Statement": [
    {
      "Sid": "AllowSesSending",
      "Effect": "Allow",
      "Action": [
        "ses:SendEmail",
        "ses:SendBulkEmail"
      ],
      "Resource": "*"
    }
  ]
}
```

This allows sending but does not grant broad SES administration.

If the application also uses a legacy SES operation that requires another send action, add only that specific action after verifying it in the AWS Service Authorization Reference.

For a more locked-down production policy, restrict resources/conditions to the `cc4e.com` identity and expected configuration set/from-address rather than leaving `Resource` as `"*"`. Start simple, verify sending, then tighten deliberately.

Suggested policy name:

```text
cc4e-ses-send
```

---

## 31. Create a dedicated IAM user

One IAM user can be used for all the hosts in a region. If you already have a send-only IAM user set up, reuse it. Put that same access key and secret in each host's `config.php`. Do not create a new user for each host.

The secret is shown only when the key is created, so copy it from a host that already sends. If the secret is lost, create a second access key on that same user. An IAM user can hold two keys.

Skip the rest of this section when that user already exists. If you do not have one yet, create it:

```text
IAM
→ Users
→ Create user
```

Suggested name:

```text
cc4e-ses-sender
```

This user does **not** need AWS Console access.

Attach only the custom send policy:

```text
cc4e-ses-send
```

Do not give it `AdministratorAccess`.

Do not use AWS root-account credentials.

---

## 32. Create the access key and secret

Open:

```text
IAM
→ Users
→ cc4e-ses-sender
→ Security credentials
→ Access keys
→ Create access key
```

Choose the use case corresponding to an application running outside a managed temporary-credential mechanism, acknowledging AWS's recommendation to prefer temporary credentials where possible.

AWS will produce:

```text
AWS Access Key ID
AWS Secret Access Key
```

### Critical behavior

The **secret access key is displayed only when the access key is created**.

Save it immediately in the application's secret-management/configuration mechanism.

If the secret is lost, it cannot simply be displayed again. Create a replacement key and retire/delete the old one.

Never:

- commit the key or secret to Git
- place it in a public config example
- paste it into issue trackers
- use the AWS root account access key
- expose it in HTML/PHP error output
- send it by email/chat as ordinary text

An IAM user can have at most two access keys at a time, which supports key rotation.

---

## 33. Application configuration

**Where:** The Tsugi `config.php` next to `tsugi.php`. Do not commit the key or the secret.

`$CFG->ses_region` is already set. It had to be set before the SNS subscription in section 19, or `/ses/sns` was not a route. This section adds the sending credentials and the configuration set name. Mail stays off until `$CFG->maildomain` is also set.

```php
$CFG->maildomain = 'tsugi.org';
$CFG->ses_region = 'us-east-2';
$CFG->ses_key = 'AKIA...';              // AWS access key ID
$CFG->ses_secret = '...';               // AWS secret access key
$CFG->ses_configuration_set = 'cc4e-mail';
```

| What you have | `config.php` |
|---|---|
| AWS region `us-east-2` | `$CFG->ses_region` |
| AWS access key ID | `$CFG->ses_key` |
| AWS secret access key | `$CFG->ses_secret` |
| SES configuration set `cc4e-mail` | `$CFG->ses_configuration_set` |

Leave `$CFG->ses_key` and `$CFG->ses_secret` unset (`false`) when the server uses an IAM role or the default AWS credential chain. Tsugi sends those two values only when both are non-empty. The configuration set name is the one from section 14. A second set for bulk mail is `$CFG->ses_configuration_set_bulk`. The From and Reply-To addresses were set earlier, in **Create the address first**.

One IAM user covers every host in the region. If a send-only user is already set up, reuse its access key and secret here. Each host still has its own configuration set.

---

## 34. Final end-to-end test

Before sending a large campaign:

1. Confirm SES identity `cc4e.com` is verified in `us-east-2`.
2. Confirm Easy DKIM is healthy.
3. Confirm custom MAIL FROM `bounce.cc4e.com` is healthy.
4. Confirm production access is active in `us-east-2`.
5. Confirm `cc4e-mail` configuration set is being applied to sends.
6. Confirm SNS event destination publishes to `cc4e-ses-events`.
7. Confirm the HTTPS SNS subscription is `Confirmed`.
8. Send to a normal address you control.
9. Confirm a `Delivery` event reaches `/ses/sns`.
10. Use the SES mailbox simulator to exercise bounce/complaint paths safely.
11. Confirm permanent bounce/complaint writes to suppression.
12. Confirm a bulk unsubscribe writes `unsubscribe` suppression.
13. Confirm a suppressed bulk recipient is blocked before SES is called.
14. Confirm `last_delivered_at` or equivalent is updated on a delivery event.
15. Check the current SES sending quota and rate before launching the full mailing.
16. Start with a modest real batch and inspect reputation/events before scaling up.

---

# AWS documentation references

These are the AWS documentation areas most directly relevant to this runbook:

- SES identities / Easy DKIM  
  https://docs.aws.amazon.com/ses/latest/dg/creating-identities.html

- Custom MAIL FROM domain  
  https://docs.aws.amazon.com/ses/latest/dg/mail-from.html

- SES configuration sets  
  https://docs.aws.amazon.com/ses/latest/dg/using-configuration-sets.html

- SNS HTTP/HTTPS endpoint preparation and confirmation  
  https://docs.aws.amazon.com/sns/latest/dg/SendMessageToHttp.prepare.html  
  https://docs.aws.amazon.com/sns/latest/dg/SendMessageToHttp.confirm.html

- SNS message signature verification  
  https://docs.aws.amazon.com/sns/latest/dg/sns-verify-signature-of-message.html

- IAM access keys  
  https://docs.aws.amazon.com/IAM/latest/UserGuide/id_credentials_access-keys.html

- SES IAM access control  
  https://docs.aws.amazon.com/ses/latest/dg/control-user-access.html

- SES v2 IAM actions  
  https://docs.aws.amazon.com/service-authorization/latest/reference/list_sesv2.html

---

## Short version

If everything else in this README is forgotten, remember this:

```text
1. At the mail provider, create the address you will send from.
2. In Amazon SES, pick the region and verify that address's domain. On that form, set the bounce subdomain and choose Use default MAIL FROM domain before Easy DKIM.
3. At the DNS provider, add the bounce MX and SPF. Do not make a mailbox for it.
4. At the DNS provider, add all three DKIM CNAMEs.
5. At the DNS provider, add DMARC.
6. Use shared IPs; skip dedicated IP and tenant.
7. In Amazon SES, create the configuration set.
8. In Amazon SES, publish Delivery/Bounce/Complaint events to SNS.
9. In Amazon SNS, create the topic.
10. On the Tsugi server, deploy the /ses/sns webhook.
11. In Amazon SNS, subscribe that webhook and confirm it.
12. Suppress permanent bounce, complaint, unsubscribe; log soft bounce.
13. Gate every bulk send.
14. Add standards-compliant one-click unsubscribe.
15. Request production access.
16. In IAM, prefer a role; otherwise create a send-only user.
17. Create access key/secret once, save securely, never commit them.
18. Send a small test batch before the big one.
```
