# 9sty.com — Meta Social Publishing Module (Facebook Pages & Instagram Business)

Production module for publishing and scheduling posts (single image, carousel up to 10 items, video/Reels, and optional First Comment) to **Facebook Pages** and linked **Instagram Professional (Business/Creator) accounts** from both the **9sty Admin Dashboard** and the **9sty MCP Server**.

---

## 1. Architecture Overview

| Component | Path | Purpose |
|---|---|---|
| Reversible DB Migrations | `migrations/2027_01_01_000001_create_meta_social_tables.php`, `migrations/2027_01_01_000002_widen_social_picture_columns.php`, `migrations/migrate.php` | Creates/reverts `social_accounts`, `social_posts`, `social_post_media`, `social_post_targets`, `social_logs` |
| Encryption & Redaction | `meta-social/Crypto.php` | AES-256-GCM encryption at rest for App Secret & Page/User tokens; redacts secrets from logs |
| Meta Graph Client | `meta-social/MetaGraphClient.php` | Configurable Graph API version (`v27.0`), token exchange, `/me/accounts` discovery with pagination, sanitized logging |
| Media Manager | `meta-social/MediaManager.php` | Real MIME validation (`finfo`), size checks, SSRF-safe URL fetch, automatic PNG/WebP → JPEG conversion via GD |
| Unified Publishing Engine | `meta-social/MetaPublisherService.php` | Single publishing service shared by Dashboard, Cron, and MCP (Facebook + Instagram + separate First Comment + row locks + retry/resume) |
| Every-Minute Cron Worker | `cron/social-publish.php` | Publishes due `scheduled` posts (UTC ↔ `Africa/Casablanca`), resumes long IG videos, retries transient failures (max 3). Never publishes `draft` or `pending`. |
| MCP Server Tools | `mcp-server/common.php`, `mcp-server/server.php` | Adds `social:write` OAuth scope and 8 Meta Social MCP tools (defaulting new posts to `pending`) |

---

## 2. How to Obtain a Meta Access Token & Required Permissions

### Step A — Create a Meta App
1. Go to [Meta for Developers](https://developers.facebook.com/) → **My Apps** → **Create App**.
2. Choose **Business** app type (or **Other → Business**).
3. Link it to your Meta Business Portfolio (if your Facebook Page is inside Business Manager).
4. From **App Settings → Basic**, copy:
   - **App ID**
   - **App Secret**

### Step B — Required Permissions
Request/grant the following permissions when generating your User Access Token (via **Graph API Explorer** or a **Business Manager System User**):

| Permission | Why it is needed |
|---|---|
| `pages_show_list` | Discover all Facebook Pages you manage (`/me/accounts`) |
| `pages_read_engagement` | Read Page metadata, permalinks, and linked Instagram Business accounts |
| `read_insights` | Fetch Facebook post views (`post_media_view` / `total_video_views`) in the dashboard |
| `pages_manage_posts` | Publish photos, carousels, videos, and text posts to your Facebook Pages |
| `pages_manage_engagement` | Publish the optional **First Comment** on Facebook (`POST /{post-id}/comments`) |
| `instagram_basic` | Read linked Instagram Professional account ID, username, and profile picture |
| `instagram_content_publish` | Check `content_publishing_limit`, create media containers, and publish to Instagram/Reels |
| `instagram_manage_comments` | Publish the optional **First Comment** on Instagram (`POST /{ig-media-id}/comments`) |
| `business_management` | Required **only if** your Facebook Page is owned by a Meta Business Manager / Portfolio |

### Step C — Generate the Token & Connect in 9sty Dashboard
1. Open [Graph API Explorer](https://developers.facebook.com/tools/explorer/) → select your Meta App → choose **User Token** → add all permissions above → click **Generate Access Token** and approve your Pages & Instagram accounts.
   - *(Tip for long-term production stability: create a **System User** inside Meta Business Settings, assign your Page + Instagram account + App to it, and generate a **Never-Expiring System User Token** with the same permissions.)*
2. In 9sty Dashboard, open **الإعدادات → حسابات Meta**:
   - Enter **App ID**, **App Secret**, and **User Access Token**.
   - Click **حفظ الإعدادات** (App Secret is encrypted at rest and masked on screen).
   - Click **اكتشاف الحسابات (Discover Accounts)** — 9sty automatically exchanges the short-lived User Token for a long-lived token, fetches all managed Pages + linked Instagram Business accounts (with pagination), and stores encrypted Page tokens.
   - Select the Pages you want to connect and click **ربط الحسابات المختارة**.

### Do we need Meta App Review?
- **NO, App Review is NOT required for 9sty.com's use case.**
  - Because 9sty.com publishes **only to your own Facebook Pages and Instagram Business accounts** using an App Admin / Developer / Tester account (or a Business Manager System User that owns those assets), Meta allows full publishing with Standard Access without submitting for App Review.
- **When WOULD App Review be required?**
  - Only if you turn 9sty into a multi-tenant SaaS where **external third-party users** (who are not Admins/Developers/Testers on your Meta App) log in with Facebook to publish to *their* own Pages.

---

## 3. Server Setup & Environment Variables

### Recommended Environment Variables
- `SOCIAL_ENCRYPTION_KEY`: Strong 32+ character random secret used to encrypt Meta App Secret and Page access tokens via AES-256-GCM.
  ```bash
  openssl rand -hex 32
  ```
- `SOCIAL_CRON_SECRET` *(optional)*: Only needed if you trigger `cron/social-publish.php` over HTTP instead of CLI.

### Database Migrations
Tables are auto-ensured on first dashboard/cron/MCP request, or you can run migrations explicitly via CLI:
```bash
# Apply all pending migrations
php /var/www/html/migrations/migrate.php up

# Rollback the latest migration (reversible)
php /var/www/html/migrations/migrate.php down
```

### Cron Job (Every Minute)
Add this line to the server's crontab:
```cron
* * * * * php /var/www/html/cron/social-publish.php >> /var/www/html/cache/social-cron.log 2>&1
```
If your hosting platform (e.g. Coolify / EasyPanel / external cron) triggers cron via HTTP webhook instead of CLI:
- Set `SOCIAL_CRON_SECRET=<your-long-random-secret>` in the environment.
- Schedule a 1-minute request to `https://9sty.com/cron/social-publish.php` with header `X-Cron-Secret: <your-long-random-secret>` (or `Authorization: Bearer <secret>`). Requests without a valid secret receive `403 Forbidden`.

---

## 4. MCP Tools (`social:write` scope)

Reconnect or re-authorize your AI client at `https://9sty.com/mcp/authorize` and enable the **`social:write`** permission to access:

1. `list_social_accounts` — List connected Pages & linked Instagram accounts (no tokens exposed).
2. `upload_social_media` — Upload image/video from HTTPS URL (SSRF-safe) or base64; returns `media_id`.
3. `create_social_post` — Creates a post (**defaults to `status: "pending"`** so it waits for manual approval in the dashboard; only publishes or schedules when explicitly requested; supports `idempotency_key`).
4. `get_social_post` — Inspect post status, media, permalinks, and comment status.
5. `list_social_posts` — Filter posts by status, account, or source (`dashboard` / `mcp`).
6. `update_social_post` — Edit draft/pending/scheduled/failed posts.
7. `publish_social_post` — Publish immediately or retry failed targets only.
8. `delete_social_post` — Soft-deletes from the 9sty dashboard only (never deletes posts on Meta).
