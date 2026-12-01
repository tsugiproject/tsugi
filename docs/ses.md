# Amazon SES

Outbound mail can go through Amazon SES. When SES is not configured, Tsugi uses PHP `mail()`. Local capture that never leaves the machine is in [mailpit.md](mailpit.md).

## One installation

Start at your mail provider (IONOS, or whoever receives mail) and create the address you will send from. Then Amazon SES, where you verify that address's domain and copy the DNS values. Then your DNS provider (DreamHost, Cloudflare, or whoever hosts the zone), where you publish those records. The walkthrough marks which place each step uses.

A Tsugi installation that sends through SES uses:

- A verified domain identity in one AWS region. Verify the DNS domain (`example.com`), not the `www` hostname.
- A custom MAIL FROM subdomain, such as `bounce.example.com`.
- A configuration set that publishes bounce, complaint, and delivery events to an SNS topic.
- An HTTPS subscription from that topic to this installation's `{apphome}/ses/sns`.
- `$CFG->ses_region` set to that same region, and `$CFG->ses_configuration_set` set to that configuration set name.

Several Tsugi installations may share one AWS account and region. Each installation still has its own configuration set, SNS topic, and webhook. Each installation stores suppression in its own database.

The AWS walkthrough is [set-aws-setup-notes.md](set-aws-setup-notes.md). The domain, region, and resource names in that walkthrough are from one installation. Use your own.

How Tsugi sends, which `$CFG` keys to set, and how bounces and unsubscribes are stored is in [ses-design.md](ses-design.md).
