# Production deployment from curated images

Design for a future way to run Tsugi. It is not a description of the Docker files in this tree, and it is not a plan to change them.

The checkout people use today stays as it is: git, a hand-written `config.php`, MAMP or a Linux server, and the existing compose stack for local development and tests. That stack is a developer convenience and EC2/vhost production deployment. This document is a second, more curated and predictable, production path beside it.

If this file and the running dev Docker disagree, leave the dev Docker alone.

## The capability

An institution runs Tsugi by choosing three things and pointing them at infrastructure it already operates:

1. A curated application image, pinned by digest.
2. A versioned tool bundle that becomes `mod/`.
3. Local configuration and secrets, supplied at runtime.

`apphome` is the optional folder above `tsugi/`. A deployment that is only Tsugi, a `mod/` bundle, and configuration does not have one and does not need one. Sites that do have one use it for material that is theirs: static HTML, tools the site wrote (not in `mod/`, and not inside the Tsugi tree), and a file-based `lessons.json`. `$CFG->apphome` is the URL of that folder, and `wwwroot` is `apphome` plus `/tsugi`. When it exists, it is mounted the same way on every replica. It is not baked into the image and it is not part of the `mod/` bundle.

No replica runs git, Composer, or GitHub. No replica edits its own `mod/`. Adding a replica is "start another copy of the same image, with the same config and the same bundle," plus the same `apphome` if the deployment has one. Durable data lives in services outside the container.

Developers do not have to use this path. Production does not have to look like a developer checkout.

## What a curated image is

A release is a tested combination of Tsugi core, PHP, Apache, the PHP extensions that release needs, and the Composer dependencies already installed in the image. The image is immutable. A quarterly release such as `2027.1.0`, and a patch such as `2027.1.1`, are examples of how a distribution could be numbered. Those numbers are for the distribution. Deployments pin the image digest, not a floating tag such as `latest`.

The image contains Tsugi itself: `admin/`, `tool/`, libraries, and `vendor/`. It does not contain a customer's selection of optional tools. Those arrive as the bundle described below.

The image is read-only except for explicit temporary space. Uploads, sessions, and anything else that must survive a new task live outside it.

The same image is what a hosted service and an institutional install would run. Customers can pay for tested releases, security patches, and support. The source remains available on its own.

## Configuration stays `config.php`

`config.php` remains the application configuration. A production task gets it from the environment or from a file mounted at start, not from a file baked into the image and not from a developer editing a checkout.

The configuration names the things that differ per deployment:

- Public base URL (`wwwroot`)
- Database connection
- Session store
- Where blobs live, when they are not in the database
- Signing and encryption secrets (`cookiesecret`, `sessionsalt`, `mcp_secret`, mail secrets, badge keys)
- Which tool bundle to fetch, and the checksum the operator trusts
- `apphome`, when the deployment has one: the folder above `tsugi/`, where `lessons.json` lives, and which extra tool directories to scan
- Mail, if the site sends any

Every replica of one deployment uses the same values. Secrets are injected at runtime. They are not in the image and not in the tool bundle.

A traditional install keeps copying `config-dist.php` to `config.php` and editing it. That path is unchanged. The container path is an additional way to produce the same configuration.

Do not select a tenant or a config file from the HTTP `Host` header.

## One deployment, one database

The first production shape is the simple one Tsugi is already built around: one deployment, one `config.php`, one database.

Wider hosting can still use that shape at several levels of isolation. The application software is the same image. What changes is how much infrastructure is dedicated.

| Level | Application | Database | Configuration |
| --- | --- | --- | --- |
| Shared | One deployment, many tenants by LTI key and course | One database | One config |
| Dedicated database | Same application deployment | A database per tenant | Routing to that database |
| Dedicated virtual host | Shared compute, separate task or virtual host | A database per tenant | Its own config and optional domain |
| Dedicated infrastructure | Its own compute | Its own database service | Its own config |

A separate database on a shared server is not dedicated database hardware. A virtual host is not, by itself, a security boundary. Separate credentials, storage permissions, and containers belong in the picture when the promise is real isolation.

Database-per-tenant on a shared application is a later feature. It needs tenant-aware routing. It is not required to ship the image, and the first image should not grow a router. Several deployments on one MySQL, distinguished by a table prefix in each config, remain a hosting choice for people who only have one database. That is still one config per deployment, chosen at start.

Moving a tenant between these levels is a later export and import story. Do not assume it exists.

## Services the container consumes

The container is replaceable. Institutional IT provides the services.

| Dependency | What Tsugi needs | AWS example |
| --- | --- | --- |
| Compute | A container runtime | ECS on Fargate |
| Registry | An OCI registry | ECR |
| Database | MySQL-compatible | RDS or Aurora MySQL |
| Sessions | A store shared by every replica | ElastiCache, or the sessions table |
| Blob files | A POSIX filesystem, when blobs are not in the database | EFS |
| Tool code | The unpacked `mod/` bundle on fast local disk | The task's own disk |
| `apphome` (optional) | Static HTML, local tools, and `lessons.json` in the folder above `tsugi/` | A read-only mount, the same on every task. Omit when the deployment has no `apphome`. |
| Artifact storage | An immutable archive, fetched over HTTPS | S3 |
| Secrets | Environment or a mounted file | Secrets Manager, or the task definition |
| HTTPS | A load balancer in front of the tasks | An application load balancer |
| Logs | stdout and stderr, plus a readiness check | CloudWatch |

AWS is one target. The image has to run on other clouds and on a university's own machines. An object store is not a filesystem. Blobs that need file semantics use a mounted filesystem until Tsugi grows an object-storage backend. Leaving blobs in the database is a valid production choice and needs no shared disk.

Sessions must be shared. File sessions on the task disk strand a user on the replica that created the login. Memcached, Redis, or the database session table are the intended choices. If the cache is shared by more than one deployment, prefix the keys. If Memcached restarts or evicts, users are logged out. That is acceptable only when it is a known choice. Cached application data must be rebuildable. The session store is not a cache of record.

Mail can use Amazon SES with the task role, so the image does not carry access keys.

## Autoscaling

The image is the application. An orchestrator decides how many copies run. ECS on Fargate is a reasonable first orchestrator. Kubernetes is not required.

```text
                         HTTPS
                           |
                    Load balancer
                           |
             +-------------+-------------+
             |             |             |
          Tsugi A       Tsugi B       Tsugi C
             |             |             |
             +-------------+-------------+
                           |
          +----------------+----------------+
          |                |                |
       Database       Session store     Blob storage
                                        (if not the DB)
```

A load balancer spreads requests across healthy tasks. Scale on CPU, memory, or request rate, between a minimum and a maximum. Each new task is the same image, the same config, and the same tool bundle.

A task can be killed and replaced without losing a login, an upload, or an LTI launch. That requires:

- Shared sessions, shared secrets, and a shared database.
- The same absolute install path in every replica, so constructed LTI session ids match.
- Blobs in the database or on a shared filesystem.
- The public site URL as `wwwroot`, and TLS terminated so the application sees HTTPS.
- Schema upgrades run once, as a release step, not as a side effect of starting a task.
- Periodic jobs (expiry, blob cleanup, mail batches) run as their own scheduled task, not as cron inside every web task.

Drain in-flight requests on shutdown. More web tasks do not make the database or the session store larger. Size those for the maximum task count.

Readiness fails closed. If the bundle did not verify, or the database is unreachable, the task does not join the load balancer.

## Tool bundles

Optional tools live in `mod/`. Today a person or a cron job checks them out with git, and a multi-server install tries to spread those checkouts across machines. That is the developer and single-server model. It stays.

Production autoscaling does not do that. A new task must not clone repositories, and it must not depend on GitHub being reachable at boot.

A tool manifest lists repositories, commits, and destination directories. At release time, on a machine that does have git and a network:

1. Check out each tool at a pinned commit.
2. Install any tool-level Composer dependencies with the same PHP the image uses.
3. Remove `.git`, credentials, and runtime data.
4. Pack the finished `mod/` tree. Record the commits, the application release it belongs with, and a SHA-256.
5. Publish the archive. Never overwrite a published bundle. Keep the previous one for rollback.

The first bundles are a complete `mod/`. The task replaces that directory. It does not merge an archive over a leftover tree.

```text
s3://tsugi-deployments/
    umich/
        mod-000041.tar.gz
        mod-000042.tar.gz
    koseu/
        mod-000089.tar.gz
        mod-000090.tar.gz
```

S3 is the natural store on AWS. Anywhere else, an authenticated HTTPS URL is enough. The checksum the task trusts comes from the deployment config, not from a file downloaded beside the archive. On AWS the task role can read that prefix, with no static keys, and a VPC endpoint can keep the fetch off the public internet.

Boot order for a new task:

```text
                       New task
                          |
               Pull the curated image
                          |
               Download the pinned bundle
                          |
               Verify checksum and release
                          |
               Extract onto task-local disk
                          |
               Start Apache
                          |
               Pass readiness
                          |
               Join the load balancer
```

Download to a temp path. Reject paths that escape the destination, and reject links. Publish the directory only after it checks out. On failure, do not start the web server. Retry a download a bounded number of times, then stop and log something an operator can act on.

`mod/` is local disk because it is reconstructed from the archive. It does not need to be on the shared filesystem, and PHP should not be reading tool source over NFS. The web user can read it and should not write it.

An init container is the better place for the download, so the web image does not need cloud CLIs. A plain HTTPS fetch covers non-AWS installs.

## `apphome`

`apphome` is the folder above `tsugi/`. It is not required. Skip it when the site has no static pages, no locally written tools, and no file-based `lessons.json`. With no `apphome`, `$CFG->apphome` stays unset and `wwwroot` is the Tsugi URL itself.

When a site does keep material outside the Tsugi tree, it lives in `apphome`, one level up:

```text
apphome/
    index.html            static pages the site wrote
    lessons.json          file-based lessons, not a manifest course
    tools/                tools developed for this site
    tsugi/                the curated application
    tsugi/mod/            the unpacked tool bundle
```

`tsugi/` comes from the image. `tsugi/mod/` comes from the bundle. Everything else in that picture is `apphome`. Mount it read-only, at the same path on every replica. Do not put it in the image, and do not pack it into the `mod/` archive. A site that has none of this simply does not mount it.

Static HTML is served from `apphome`. It is not a Tsugi tool and it is not stored as blobs.

Local tools are PHP applications the institution maintains. They sit outside `mod/` and outside `tsugi/`. Configuration points Tsugi at those directories the same way it points at `mod/` and `tool/`, so they show up for install, deep linking, and launch. They are not cloned at boot. Shipping a new version of a local tool is a new revision of `apphome`, then a deploy, same as any other pin.

`lessons.json` in `apphome` is the file-based lesson catalog (`$CFG->lessons`). Manifest courses live in the database and do not need this file. A site can have either, or both. `topics.json` and a small site settings file, when present, live here too.

`apphome` changes on its own schedule. It is a fourth pin beside the image, the `mod/` bundle, and the config: a path and a revision, identical on every replica. Omit the pin when there is no `apphome`.

Installing or upgrading a tool in production builds a new bundle and deploys it. It does not `git pull` on a live replica. The admin git installer remains the way a developer checkout adds a module. A deployment that wants a private image instead of an archive can add the same staged `mod/` as a layer on the base image. Same manifest. The archive is the default, because it avoids an image per customer.

How long pull, extract, and readiness take is the scale-out time. Measure it with a real tool set, and keep a minimum number of tasks so a spike is not waiting on that.

## Releases, upgrades, rollback

A running deployment is three pins, plus `apphome` when the site has one:

- Image digest.
- Bundle location and SHA-256.
- Config revision, with secrets stored beside it.
- `apphome` revision: static HTML, local tools, and `lessons.json` in the folder above `tsugi/`. Omit this when the deployment has no `apphome`.

Changing any pin is a deployment. Schema changes are their own step: backup, run `upgrade.php` once with the new code, then roll the tasks. When old and new code cannot share the schema, take a maintenance window (`$CFG->upgrading` is the switch for that). Rolling the image or the bundle back does not undo DDL.

Tool bundles can bring their own `database.php`. Treat a bundle that adds tables as a schema change, coordinated with the application release, not as a file drop under old code.

## Building toward it

Leave the current dev and test Docker untouched. The new work is a production entrypoint and a production image, used by people who deploy from a registry.

A reasonable order:

1. An image that boots Tsugi from the image contents plus injected configuration, against an external database and a shared session store.
2. Two replicas. A login, an LTI launch, an upload, and a tool request succeed no matter which replica answers.
3. A script that builds and publishes a `mod/` archive, and a boot step that downloads it, checks it, and refuses to serve if the check fails.
4. Periodic maintenance as a separate scheduled task. Schema upgrade as a separate release command.
5. One real orchestrator, with a readiness check, scale-out, and a test where the artifact store is down and the new task stays out of the load balancer.

The image, the bundle format, and the runtime config are the contract. Supply those, and the container runs. The same contract is what a hosted service would use for itself.
