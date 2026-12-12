# Chakra Planner API

The API the Chakra Planner desktop app (Windows / Mac) talks to. It lives in the
Chakra Portal (Laravel), routes in `routes/planner-api.php`.

- **Base URL:** `https://chakragroups.in/api/planner`
- **Format:** JSON in, JSON out, errors included. Send `Content-Type: application/json`.
- **Auth:** `Authorization: Bearer <token>` from `POST /login`. No cookies, no CSRF.
- **CORS:** open for `/api/*`, so `fetch` straight from the Tauri webview works
  (`tauri://localhost`, `http://tauri.localhost`, `http://localhost:1420` in dev).
- **Optional header:** `X-Planner-Version: 0.1.0`. The portal shows it on the
  signed-in-computers list.
- **Time:** the studio runs on `Asia/Kolkata`. Dates are `YYYY-MM-DD`;
  timestamps are ISO 8601 with offset (`2026-10-11T19:42:10+05:30`).
- **Rate limit:** 300 requests a minute per token (per IP before sign-in).
  Sign-in has its own limit: 5 tries a minute per email + IP.

## Errors

```json
{ "message": "Shown to the person as-is.", "code": "machine_readable" }
```

Validation errors (422) are Laravel's shape:
`{ "message": "...", "errors": { "published_date": ["..."] } }`.

| Status | `code` | Meaning / what the app does |
|---|---|---|
| 401 | `unauthenticated` | Token missing, wrong or signed out. Show the sign-in screen. |
| 403 | `no_access` | On `/items`, `/meta`, `/refresh`: the person has no Chakra Planner `view` (widget-only account) — hide the planners, keep the widget. On every route: a client account. |
| 403 | `no_edit` | Viewer tried to change something. Should not happen if the UI respects `abilities.edit`. |
| 403 | `no_manage` | Release upload without Manage. |
| 404 | — | Item does not exist (or is not a planner item). |
| 404 | `realtime_off` | No Ably key saved. Use polling. |
| 409 | `conflict` | Someone else changed it first. The body has the current `item`. Show it and the message. |
| 422 | `invalid_credentials` / validation | Wrong password, bad input. |
| 429 | `throttled` | Too many sign-in attempts (`message` says how long), or the general rate limit. |
| 502 | `notion_failed` | Notion refused or is down. **Nothing was changed.** Show the message and keep the old value. |

## Permissions

**Every teammate can sign in** (not clients) — the top-bar editing widget is
everyone's. The planners are behind Chakra Planner permissions, set per person
in the portal (Users → Permissions → Chakra Planner). Admins have all three.

| Ability (`abilities` in the profile) | Gives |
|---|---|
| `editing` (always `true`) | The editing widget: `/editing` (below) |
| `review` (admins) | Approving videos from review; the app does not need it yet |
| `view` | See every planner, Refresh, live updates |
| `edit` | Move publish dates (written to Notion) |
| `manage` | Upload releases. In the portal: Ably key, Notion webhook, everyone's computers |

The token is checked on **every** request, so taking `view` away hides the
planners on every device at once (`403 no_access` on the planner routes); the
widget keeps working.

---

## Sign in / out

### `POST /login`

```json
{ "email": "sanjai@…", "password": "…", "device_name": "Sanjai's MacBook Air",
  "platform": "darwin-aarch64", "app_version": "0.1.0" }
```

`201`, the profile (same as `GET /me`) plus the token:

```json
{
  "token": "chakraplanner_…",
  "user": { "id": 7, "name": "Sanjai", "email": "sanjai@…", "role": "employee", "avatar_url": "https://chakragroups.in/uploads/variants/….webp" },
  "abilities": { "view": true, "edit": true, "manage": false, "editing": true, "review": false, "editor_updates": false },
  "session": { "id": 12, "device_name": "Sanjai's MacBook Air" },
  "realtime": {
    "enabled": true, "provider": "ably", "channel": "planner",
    "client_id": "user:7",
    "token_url": "https://chakragroups.in/api/planner/realtime/token"
  },
  "notion": { "connected": true, "last_synced_at": "2026-10-11T13:14:54+05:30" },
  "server_time": "2026-10-11T19:42:10+05:30"
}
```

The token never expires on its own. Store it in the OS keychain. It ends when the
person signs out, an admin signs that computer out in the portal, or the
permission is removed.

### `GET /me`
The profile above, without `token`. Call it on start to refresh `abilities`
and `realtime`.

### `POST /logout`
`204`. The token stops working.

---

## Editing widget

The person's My Editing board, the same one the portal's My Editing page shows,
for the top-bar widget. Everyone signed in can use it. **Who may do what:**

- **Their own videos**: add, start, hold, done (→ under review), next day, remove.
- **Anyone's video that is Video ready** (approved, with a publishing time): post or deliver.
  Posting is anyone's job.
- **Under review → ready / correction** is the admin's decision (portal Editor Updates).
  The widget only shows the state.

### `GET /editing`

```json
{
  "cards": [{
    "id": 81, "title": "SVA - Cotton Frock", "client": "SVA Silks",
    "status": "started",            // waiting | started | blocked (on hold) | completed (done)
    "kind": "reel",                 // reel | post | story | delivered | null
    "ready": false,                 // approved as Video ready
    "publish_label": "Today 6:30 PM", "publish_ms": 1792240200000,
    "posted_at": null,              // "6:42 PM" once out
    "working_minutes": 42, "working_since": 1792231000000,
    "held": null,                   // the hold note while on hold
    "sent_back": null,              // the admin's note when a correction came back
    "next_on": null,                // "Tomorrow" when moved to another day
    "corrections": [{ "id": 90, "title": "Logo cut at the end", "status": "waiting" }],
    "notes": [{ "text": "Montages are in the Common Folder", "from": "shoot", "by": "Nitis", "at": "…", "shoot": "TPC shoot" }],
    "notes_unseen": true,           // notes the editor has not confirmed reading (added 2026-12-12)
    "notes_seen": null              // { "at", "label": "4:10 PM", "by": "Sanjai" } once confirmed
  }],
  "team_ready": [{
    "id": 77, "title": "Janet - 5 Scans", "client": "Janet", "editor": "Gokul",
    "kind": "reel", "publish_label": "Today 7:00 PM", "publish_ms": 1792242000000, "late": false
  }],
  "suggestions": [ … ],            // the planner's videos for this editor to add (same as the portal)
  "server_time": "2026-10-17T15:10:00+05:30"
}
```

A card's stage: `waiting` = to start · `started` = editing · `blocked` = on hold ·
`completed` with `ready: false` and no `posted_at` = **under review** ·
`completed` + `ready: true` = **ready to post** · `posted_at` set = out.
Poll every 30 s while the widget is open (or on the `planner` Ably channel's
next event).

### `POST /editing`
`{ "title": "SVA - Skirt and Top" }` or `{ "content_item_id": 1234 }` (a planner item, from `suggestions` or `/items`).
`200 { "card": {…} }`. Already on the board → `{ "card": {…}, "existing": true }`.

### `POST /editing/{id}/act`
`{ "action": "…" }`, returns `{ "card": {…} }` (or `{ "removed": id }`).

| `action` | Extra fields | Who |
|---|---|---|
| `notes_seen` | | the editor: "I've seen the notes". A note added or changed later makes `notes_unseen` true again |
| `start` | | the editor (also resumes from hold, or reopens a correction's video). **422** with `notes_unseen: true` while the video has unread notes — sent only to apps whose `X-Planner-Version` is 1.0.11 or later (and the web board); older apps and the mobile app are not stopped |
| `hold` | `note` (why, ≤255) | the editor |
| `done` | | the editor → under review. 422 while a correction is open |
| `next` / `today` | | the editor: move to tomorrow / back to today |
| `remove` | `note` | the editor; not once it is out |
| `post` | `kind`: `reel` \| `post` \| `story`, optional `post_url` | **anyone**, only when `ready` |
| `deliver` | optional `post_url` | **anyone** when `ready`; from review only the editor or an admin |
| `unpost` | | anyone: undo a post marked by mistake |

Errors: `404` = not your video for that action; `422` with `message` = not
allowed in its current state (show the message as-is).

### Send a cut for review (added 2026-11-15)

The same chunked upload as the portal's review page (VideoReviewController).
The editor (or their manager / an admin) uploads to their card; when it lands
the card goes to review (unless other corrections are still open), and the
reviewers are told.

1. `POST /editing/{id}/review` `{ "name": "cut.mp4", "size": 123456789, "type": "video/mp4" }`
   → `200 { "upload": "<uuid>", "chunk": 8388608 }`. MP4, MOV, WebM or M4V, ≤ 1.5 GB.
2. `POST /editing/review/{upload}/chunk?offset=N` with the raw bytes
   (`Content-Type: application/octet-stream`, at most `chunk` bytes)
   → `200 { "received": N }`. Sending a piece again is harmless; a piece past
   what arrived is `409 { "received": N }`: carry on from `N`.
3. `POST /editing/review/{upload}/finish` `{ "duration"?, "width"?, "height"?, "poster"?: "data:image/jpeg;base64,…", "note"? }`
   → `201 { "video": {…review summary}, "url": "<portal review page>" }`.
   `409` = not all bytes arrived yet.

Each card in `GET /editing` carries `review` (the latest cut's summary, or
`null`): `version`, `status` (`pending` | `changes` | `approved`),
`status_label`, `open_comments`, `approvals`, `approvals_needed`, `url`.

**Hearing the verdict.** Approve, send back, comments and replies are recorded
in the notification inbox (type `video_review_update`). The Planner token
works on the mobile inbox, `GET /api/mobile/notifications?after=<latest id>`
(see docs/chakra-mobile/API.md), which the app polls to show a desktop
notification to the editor.

## Faces and logos (added 2026-10-22, all optional)

Image URLs are plain **public** `https://chakragroups.in/uploads/...` files (a
256px `.webp` copy where the server could make one, else the original), so they
load with no cookie. `null` when there is no logo / photo: fall back to initials.

A Notion venture ("Surya's Restaurant") resolves to its client by the
content-account connections, then the client's `notion_venture`, then its name.

- `GET /editing`, each `cards[]` and `team_ready[]` entry: `content_item_id`
  (int|null), `script_id` (int|null, the portal script for that item),
  `client_id` (int|null), `client_logo_url` (string|null), `user`
  (`{id, name, avatar_url}`). `suggestions.items[]`: `{content_item_id, title,
  client, client_logo_url}` (up to 60, this editor's first); `clients`,
  `titles`, `per_day` unchanged.
- `GET /items` and `GET /items/{id}`: `client_id`, `client_logo_url`; every
  person object (`assigned_user`, `editing[].user`) gains `avatar_url`.
- `GET /meta`: `clients[]` gain `id`, `logo_url`; `people[]` gain `avatar_url`.
## Editor Updates (admins and managers)

### `GET /editor-updates`

The editing floor right now: the portal's Editor Updates and the
`editor_updates` MCP tool, with ids, photos and logos. Read-only.
**Admins see every editor; a manager sees their reports and themselves**
(`abilities.editor_updates` in the profile says whether the person may open
it). Anyone else: `403 no_access`. It does not need Chakra Planner `view`.

Top level: `as_of`, `server_time` (ISO 8601), `scope` (`"every editor"` |
`"your team"`), `flow_today` {editing, added, done, out, fixes, review, ready},
`needs_you[]`, `editors[]`, `waiting_for_review[]`, `ready_to_publish[]`,
`latest_moves[]`.

- `needs_you[]`: `kind` (late | review | hold | long | idle), `person`, `text`,
  `detail`, `count`, `card_id`, `content_item_id` (null when not one card).
- `editors[]`: `user` {id, name, avatar_url}, `name`, `state` (editing | on
  hold | idle), `editing` (title|null), `editing_item` {card_id,
  content_item_id, client, client_logo_url, working_since (ms)}|null,
  `for_minutes`, `idle_minutes`, `on_hold[]` {title, for, note, card_id,
  content_item_id}, `today` {done, out, fixes, added}, `up_next` (titles, as
  before) and `up_next_items[]` {title, card_id, content_item_id,
  client_logo_url}, `last_move` {label, title, time, at}|null.
- `waiting_for_review[]`: title, editor, client, client_logo_url,
  content_item_id, card_id, waiting_minutes. `ready_to_publish[]`: the same
  plus publish_at, publish_label, late (waiting_minutes null).
- `latest_moves[]`: newest first, up to 30: time, at, person, person_id, type
  (added | started | fix | fixed | hold | moved | done | ready | posted | other),
  label, detail, title, card_id, content_item_id.

**Live:** every editing move publishes `editing.updated` on the `planner`
Ably channel, data `{user_id, card_id, type}`: refetch on it (when live
updates are on), otherwise poll every 15 s.
## Card offload (added 2026-11-21)

The Mac app reads a camera card, matches each clip to the take the crew logged,
copies the clips to `<drive_root>/<pending_path>/<folder_prefix> - <take name>/`
and reports back. All three routes are open to **every staff token**, widget-only
accounts included: whoever holds the card is often crew. Client tokens get 403.

### `GET /shoots?from=YYYY-MM-DD&to=YYYY-MM-DD&status=completed`

- `from`, `to`: dates (studio time), inclusive. Default: the last two days to
  today. At most 62 days (`422 range_too_long`). A shoot is in range when its
  booked `starts_at` or its real `started_at` falls in it.
- `status`: optional, comma-separated (`planned`, `confirmed`, `completed`,
  `cancelled`). Without it every shoot except cancelled ones is returned.

```json
{
  "data": [{
    "id": 12,
    "title": "Squad reels",
    "status": "completed",
    "date": "2026-11-20",
    "starts_at": "2026-11-20T18:30:00+05:30",
    "started_at": "2026-11-20T18:59:00+05:30",
    "wrapped_at": "2026-11-20T22:27:00+05:30",
    "footage_filed_at": null,
    "partner_shoot_ids": [11],
    "client": {
      "id": 3,
      "name": "Squad Architects",
      "client_label": "Squad Architects",
      "drive_root": "/Volumes/Chakra/Clients/Squad",
      "folder_prefix": "Squad",
      "pending_path_template": "{month_short} - {year}/pending",
      "pending_path": "Nov - 2026/pending"
    },
    "takes": [
      { "id": "sv:881", "name": "Office tour", "logged_at": "2026-11-20T19:14:02+05:30",
        "started_at": "2026-11-20T19:09:40+05:30", "source": "shoot_video",
        "shoot_video_id": 881, "script_id": null, "footage_copied_at": null },
      { "id": "ev:5120", "name": "Lobby", "logged_at": "2026-11-20T19:31:10+05:30",
        "started_at": null, "source": "shoot_event",
        "shoot_video_id": null, "script_id": null, "footage_copied_at": null },
      { "id": "script:402", "name": "Hook 3", "logged_at": "2026-11-20T19:48:55+05:30",
        "started_at": null, "source": "script",
        "shoot_video_id": null, "script_id": 402, "footage_copied_at": null }
    ]
  }],
  "cameras": [{ "serial": "5012345", "name": "FX3 A", "clock_offset_seconds": 0 }],
  "server_time": "2026-11-21T10:02:11+05:30"
}
```

- Shoots are ordered by when they ran. `started_at` / `wrapped_at` are null
  until the crew press Start / Finish; split a card's clips by these windows.
  `partner_shoot_ids`: shoots run together with this one (same place and time,
  another brand), whose windows overlap.
- `client` is null for a shoot with no client. `drive_root` is null until
  someone sets it on the client (Clients → Edit → Footage folders): ask where
  to copy. `folder_prefix` falls back to the client's name and
  `pending_path_template` to `{month_short} - {year}/pending`, so both are
  always strings. `pending_path` is the template already filled from the
  shoot's date. Placeholders: `{month_short}` Nov, `{MONTH_SHORT}` NOV,
  `{month}` November, `{year}` 2026, `{mm}` 11.
- `takes`, ordered by `logged_at`, merged and de-duplicated from:
  - `shoot_video`: a video filed on the runner. The only kind with a
    `shoot_video_id`, so the only kind `footage-copied` accepts.
  - `shoot_event`: a "Video shot" line on the shoot's timeline whose video row
    no longer exists.
  - `script`: a script of this client (or linked to this shoot) marked shot
    between the start and 30 minutes after the wrap, with no video filed for
    it anywhere. Scripts marked with a date only (no time) are left out.
- `logged_at` is when the take went on record: usually 2–3 minutes after the
  camera stopped. `started_at` is when the crew pressed **Start take** on the
  runner, when they did; with it, a clip belongs to the take whose
  `started_at`..`logged_at` it falls in.
- `cameras`: every known body. `clock_offset_seconds` is added to the camera's
  own clock (from the clip XML) to get real time.

### `POST /shoot-videos/{shoot_video_id}/footage-copied`

```json
{
  "clip_count": 14,
  "bytes": 53687091200,
  "folder": "/Volumes/Chakra/Clients/Squad/Nov - 2026/pending/Squad - Office tour",
  "checksum": { "algo": "xxh3-64", "digest": "9f2c…", "files": 14 },
  "camera_serials": ["5012345"],
  "copied_at": "2026-11-21T10:05:00+05:30"
}
```

`clip_count`, `bytes`, `folder` required; the rest optional (`checksum.algo` and
`checksum.digest` required when `checksum` is sent). Sets the video's
`footage_copied_at` (the first time only; a future `copied_at` is clamped to
now) and adds a "Clips copied from card" line (`footage_copied`) to the shoot's
timeline with everything sent as its meta. Calling it again is safe: the
timestamp stays, another line is logged with `again: true`.

```json
{ "shoot_video_id": 881, "shoot_id": 12, "footage_copied_at": "2026-11-21T10:05:00+05:30",
  "already_copied": false, "shoot_all_copied": false }
```

`shoot_all_copied`: every video filed on that shoot now has its footage copied.
404 for an unknown id. This does not file the shoot's footage (the crew's
"Footage on drive" step on the runner, which also names the drive).

### `POST /cameras/{serial}`

`{ "name": "FX3 B", "clock_offset_seconds": -19200 }`, both optional. Creates
the camera (201) or updates it (200); a field left out is kept. Serial:
letters, digits, `.`, `_`, `-`, up to 64. Offset within ±1 year. Answers
`{ "data": { "serial": "...", "name": "...", "clock_offset_seconds": -19200 } }`.

## Items

A planner item is one row from one of the four Notion content planners:
`reel`, `post`, `story`, `youtube`. About 2,400 exist; most are old and
Published.

### Item (list / event shape)

```json
{
  "id": 1834,
  "source": "reel",
  "title": "SVA - Sharara Kurti Set",
  "client": "SVA Silks",
  "status": "To Be Edited",
  "status_color": "orange",
  "published_date": "2026-10-14",
  "shoot_date": "2026-10-09",
  "editor": "Sanjai",
  "assigned_user": { "id": 7, "name": "Sanjai" },
  "tier": "Tier 1",
  "post_type": null,
  "shoot": { "title": "SVA Diwali shoot", "date": "2026-10-09" },
  "editing": [ { "user": { "id": 7, "name": "Sanjai" }, "status": "started" } ],
  "has_script": true,
  "script_shot": true,
  "posted_as": "reel",
  "short": { "title": "SVA - Gold Cleaning", "date": "2026-10-16", "notion_url": "https://www.notion.so/…" },
  "notion_url": "https://www.notion.so/…",
  "missing_from_notion": false,
  "last_change": { "field": "published_date", "from": "2026-10-12", "to": "2026-10-14",
                   "origin": "planner", "by": { "id": 7, "name": "Sanjai" },
                   "at": "2026-10-11T19:40:02+05:30" },
  "updated_at": "2026-10-11T19:40:02+05:30"
}
```

| Field | Notes |
|---|---|
| `client` | Notion's Venture text. Use it as the client name and filter value. |
| `status` | Exactly as in Notion. Can be `null`. Each planner has its own options, see `GET /meta` → `statuses`. |
| `status_color` | Notion's colour for that option: `default gray brown orange yellow green blue purple pink red`. |
| `published_date` | The date the planner is about. `null` = not scheduled. **The only editable field for now.** |
| `editor` | Notion's free-text editor name. `assigned_user` is the portal person (may be null). |
| `editing` | My Editing cards made from this item: who is editing and how far (`waiting` / `started` / `blocked` = on hold / `completed` / `posted`). |
| `missing_from_notion` | The page was deleted in Notion. Only appears in `updated_since` deltas, so the app can remove it. |
| `last_change.origin` | `planner` (moved in this app) or `notion` (changed in Notion, via webhook). |

`has_script`: a script exists, in Notion or in the portal. `portal_script`: `{id, title, status, url}` of the portal script linked to this row, else `null`. `script_shot`: the portal script for this item has been marked shot (set from the Reel Planner status). `null` when not known. `posted_as`: `reel`, `post`, `story` or `delivered` once posted, else `null`. `short`: the Shorts-planner row paired to this reel by title, else `null`. All three are additive and read-only.


### `GET /items`

| Query | Meaning |
|---|---|
| `source` | Comma list: `reel,post` |
| `status` | Comma list, exact Notion names |
| `client` | Exact client name |
| `assigned_user_id` | Portal user id |
| `from`, `to` | `published_date` range, inclusive, `YYYY-MM-DD` |
| `undated` | `1` = only items without a publish date |
| `q` | Title contains (case-insensitive) |
| `updated_since` | ISO timestamp. Delta: everything changed at or after it, **including** items now `missing_from_notion` |
| `page`, `per_page` | Default 500, max 1000 |

Sorted by `published_date` (undated last), then `id`.

```json
{ "data": [ …items… ],
  "meta": { "page": 1, "per_page": 500, "total": 2364, "last_page": 5,
            "server_time": "2026-10-11T19:42:10+05:30" } }
```

**Keeping a local copy (recommended):** on first start, page through
`GET /items?per_page=1000` and store everything. After that, call
`GET /items?updated_since=<meta.server_time of the previous call>` on start, on
reconnect, and after an `items.refreshed` event. Keep the new `server_time` each
time. `server_time` is taken before the query runs, so nothing falls in the gap.
Rows may repeat; upsert by `id`. A full Notion sync touches every row, so the
delta after a sync is everything. That's fine at this size.

### `GET /items/{id}`

The item plus the heavy fields, for the side panel:

```json
{ "item": { …item…,
  "script": "Plain text from Notion's Script property",
  "show_notes": null, "ssd": null, "effort_hours": null,
  "insta_csv_link": null, "yt_csv_link": null,
  "notion_created_at": "2026-09-01T10:00:00+05:30",
  "portal_script_url": "https://chakragroups.in/writing/42",
  "portal_script_text": [{ "heading": "Hook", "text": "…" }],
  "history": [ { "field": "published_date", "from": "…", "to": "…",
                 "origin": "planner", "by": { "id": 7, "name": "Sanjai" }, "at": "…" } ]
} }
```

`history` is the newest 50 changes. `field` is `published_date` or `status`.
`by` is `null` for changes made in Notion.

### `GET /items/{id}/script`: the portal script (needs `view`)

The script written in the portal (Writing) for this item, read-only.

```json
{ "script": { "id": 258, "title": "Knee Cracking Sound — Is It Arthritis?", "status": "completed",
  "updated_at": "2026-10-16T12:30:00+05:30", "url": "https://chakragroups.in/writing/258",
  "sections": [ { "heading": "Hook", "body": "<p>…</p>" } ] } }
```

`sections`: every section in order, `body` the stored HTML as is. Several scripts
on one item: the newest `updated_at`. **404 with `code: "no_script"`**: the item
exists but has no portal script (fall back to Notion's `script`). 404 without a
code: no such item.
### `PATCH /items/{id}`: move the publish date (needs `edit`)

```json
{ "published_date": "2026-10-16", "from": "2026-10-14" }
```

- `published_date`: required key; `YYYY-MM-DD` or `null` to unschedule.
- `from`: the date the app was showing. **Always send it.** With it, the move
  is refused (409) if anyone changed the date first, in the app or in Notion.
  Without it, the move overwrites whatever is there.

What happens: the portal reads the page from Notion, checks `from`, writes the
new date **to Notion**, then rebuilds the portal row from what Notion returns,
records the change, and broadcasts it. A time of day, an end date or a time zone
already on the Notion date is kept; only the day moves. Takes about 1–2 seconds.

| Result | Body |
|---|---|
| `200` | `{ "item": {…detail…} }` |
| `409 conflict` | `{ "message": "Someone already moved this to Tue 15 Oct.", "code": "conflict", "item": {…current…} }`. Put the returned item in the cache and tell the person. |
| `502 notion_failed` | `{ "message": "Notion is busy (rate limited). Try again in a few seconds.", "code": "notion_failed" }`. Nothing changed. Undo the optimistic move. |

Do the move optimistically in the UI (drag on the calendar, change the cell),
then reconcile with the response. Turn the optimistic change back on 409 or 502.

---

### `PATCH /items/{id}`: edit any property (needs `edit`, added 2026-11-10)

The same endpoint. Sending only `published_date` (+ `from`) behaves exactly as above. Sending any
other field switches to the general writer, which also writes Notion first.

| Field | Value | Notes |
|---|---|---|
| `title` | string | cannot be empty |
| `status` | string | one of `meta.statuses[source]` |
| `published_date` | `Y-m-d` or `null` | `from` still gives its conflict check |
| `client` | string or `null` | the Venture option name |
| `editor` | list of names, or one string | a list where `meta.fields[source].editor.type` is `multi_select` (Reel); one name where it is `select` |
| `tier`, `ssd`, `post_type` | string or `null` | select options from `meta.fields` |
| `effort_hours`, `script`, `show_notes` | string or `null` | free text; a long script is fine |
| `expected` | `{ field: value }` | optional: what the app was showing; a mismatch with Notion is a `409` carrying the item |

Several fields can go in one request; they are written to Notion in one call. A field the item's
planner does not have (see `meta.fields[source]`) answers `502 notion_failed` with a sentence to show.
Setting a value it already has writes nothing. Every change is recorded in `history`.

```json
{ "status": "Edit in Progress", "editor": ["Sanjai", "Gokul"], "expected": { "status": "To Be Edited" } }
```

### `POST /items`: create an item (needs `edit`, added 2026-11-10)

`source*` (`reel`·`post`·`story`·`youtube`), `title*`, and any of the fields above. Created in Notion
first; answers `201` with `{ "item": <detail> }`, or `502 notion_failed`.

### Added to the detail shape (2026-11-10)

`timeline` (the video's whole story, oldest first: `{ at, stage, label, note, by, url }` with `stage`
one of `plan`·`script`·`shoot`·`edit`·`post`), `timeline_url` (the portal page for it) and
`thumbnail_url` (a small local picture once it is published on Instagram, else `null`).

### Added to `GET /meta` (2026-11-10)

`fields`: per source, each editable field with its Notion `type` and select `options` (`name`, `color`).
`can_edit`: whether this person may change the planner.

### `POST /refresh` with `background: true` (2026-11-10)

Answers `202` at once and syncs after the response; pick the changes up with `?updated_since=`.
Without it the call behaves as before.

### `POST /items/{id}/captions`: write captions with Gemini (needs `edit`, added 2026-11-12)

`note` (optional, what to say or stress), `language` (`english`·`tanglish`·`tamil`), `fresh` (true to ask again
even when the same ask was answered before). Answers `{ options: [{ angle, text }] x3, reused, cost_usd, budget: { spent, cap, left, blocked } }`.
Every option is in the studio format (hook, `@handle - tagline`, body, call to action, `[keywords]`, at most 5 hashtags).
`429 budget` when the monthly Gemini limit is used up; `502 failed` when Gemini could not answer.

### `PUT /items/{id}/caption`: keep a caption (needs `edit`)

`caption` (string, or null to clear; at most 2200 characters and 5 hashtags, else `422`).
The detail shape carries `caption`, `caption_at`, `caption_options` (the last options written), `caption_budget`
and `caption_handle`; list rows carry `has_caption`.

## Vocabulary

### `GET /meta`

```json
{
  "sources": [ { "key": "reel", "label": "Reel", "count": 1217 }, … ],
  "statuses": {
    "reel": [ { "name": "Idea", "color": "brown" }, { "name": "To Be Shooted", "color": "yellow" }, … ],
    "post": [ … ], "story": [ … ], "youtube": [ … ]
  },
  "status_groups": {
    "published": ["Published"], "scheduled": ["Scheduled"],
    "in_progress": ["Video Ready", "Under Review", "Edit in Progress", "To Be Edited", "To Be Shooted"],
    "idea": ["Idea"], "canceled": ["Canceled"]
  },
  "colors": ["default", "gray", "brown", "orange", "yellow", "green", "blue", "purple", "pink", "red"],
  "clients": [ { "name": "SVA Silks", "count": 312 }, … ],
  "people": [ { "id": 7, "name": "Sanjai" }, … ],
  "notion": { "last_synced_at": "2026-10-11T13:14:54+05:30" }
}
```

`statuses` comes from the Notion databases themselves, in Notion's order with
Notion's colours. It is cached for 6 hours and refreshed by every sync. The
planners don't share one vocabulary: Reel has `Hold` and `Delivered`, and the
two Post databases differ. Use `statuses[item.source]` for that item's options.

---

## Refresh

### `POST /refresh`

Pulls all planners from Notion now. Takes **10–20 seconds** when it runs, so show
a spinner. If a sync finished in the last minute, or one is already running, it
returns at once with `refreshed: false`. Several people pressing it together
run it once.

```json
{ "refreshed": true, "last_synced_at": "…", "message": "Refreshed from Notion." }
```

Afterwards every open app gets an `items.refreshed` event (see below). Fetch the
delta then, not from this response.

Notion is also synced every night at 1:00 AM. With Notion webhooks set up,
single edits made in Notion arrive within about a minute without anyone
pressing Refresh.

---

## Live updates (Ably)

The host can't run a websocket server, so live updates go through **Ably**.
When `realtime.enabled` is false (no key saved yet), poll
`GET /items?updated_since=` every 10 seconds while the window is focused, and
every 60 seconds when it isn't.

### `POST /realtime/token`

Returns a **signed Ably TokenRequest** for this person (`subscribe` and
`presence` on channel `planner` only, as `clientId` `user:{id}`, for 1 hour).
Don't call it yourself. Hand it to the Ably SDK as `authUrl`:

```ts
import * as Ably from 'ably';

const ably = new Ably.Realtime({
  authUrl: `${BASE}/api/planner/realtime/token`,
  authMethod: 'POST',
  authHeaders: { Authorization: `Bearer ${token}`, Accept: 'application/json' },
});
const channel = ably.channels.get('planner');

channel.subscribe('item.updated', (msg) => upsertItem(msg.data.item, msg.data.by));
channel.subscribe('items.refreshed', () => fetchDelta());
channel.subscribe('settings.updated', () => {/* ignore, or re-read /me */});

// Who is here, and what they have open (Notion's avatars):
await channel.presence.enter({ name: me.name, viewing: null, view: 'calendar' });
channel.presence.update({ name: me.name, viewing: itemId, view: 'table' });
channel.presence.subscribe(() => channel.presence.get().then(setPeople));
```

The SDK renews the token through `authUrl` before it expires.

### Events on `planner`

| Name | `data` | When |
|---|---|---|
| `item.updated` | `{ "item": {…item…}, "by": { "id": 7, "name": "Sanjai" } \| null }` | A date moved, a Notion webhook changed it, it went missing in Notion, someone assigned it, or its My Editing card moved. `by` is null when the change came from Notion. Sent once per item per change, right after the change. |
| `items.refreshed` | `{ "at": "…", "message": "…" }` | A full Notion sync finished (Refresh button or nightly). Fetch the delta. |
| `settings.updated` | `{ "at": "…" }` | An admin saved the Ably key (test message). |

Events are hints, not the record. If one is missed (offline, asleep), the next
`updated_since` delta catches up. Always do a delta on reconnect
(`ably.connection.on('connected', fetchDelta)`).

---

## App updates (public, no token)

**Where builds come from.** Two sources, merged per platform (higher version wins):

1. **GitHub releases** of `MadCaptainDev/chakra-planner-releases` (public; set
   `PLANNER_GITHUB_REPO` to change). The newest non-draft, non-prerelease
   release is read and cached 10 minutes. Installers are matched by file name
   (`…-setup.exe` / `.msi` → Windows; `…aarch64.dmg` → Apple chip;
   `…x64.dmg` → Intel; `…universal.dmg` → both). Self-update needs the
   release's **`latest.json`** asset (tauri-action uploads it by default); its
   `platforms` entries give the signed updater URL and signature. A platform
   missing from `latest.json` can be downloaded but won't self-update.
2. **`POST /app/releases`** uploads (below), kept as a fallback.

### `GET /app/update/{target}/{arch}/{current_version}`

Tauri v2's dynamic updater format. Configure
`https://chakragroups.in/api/planner/app/update/{{target}}/{{arch}}/{{current_version}}`.

- `204` when there is nothing newer.
- `200` when there is:

```json
{ "version": "0.2.0", "notes": "Calendar drag", "pub_date": "2026-10-20T08:00:00Z",
  "url": "https://chakragroups.in/uploads/planner/0.2.0/….app.tar.gz",
  "signature": "<contents of the .sig file>" }
```

`{target}-{arch}` is one of `windows-x86_64`, `darwin-aarch64`, `darwin-x86_64`.

### `GET /app/latest`
`{ "platforms": { "darwin-aarch64": { "version", "label", "download_url", "notes", "pub_date" }, … } }`

### `GET /app/download/{platform}`
Redirects to the newest installer for that platform (`.exe`, or `.dmg` on Mac).
The portal's Chakra Planner page links here.

### `POST /app/releases` (token with `manage`; used by CI)

`multipart/form-data`:

| Field | |
|---|---|
| `version` | `0.2.0` (semver) |
| `platform` | `windows-x86_64` / `darwin-aarch64` / `darwin-x86_64` |
| `file` | The **updater** artifact: Windows NSIS `…-setup.exe`; Mac `….app.tar.gz` |
| `signature` | Contents of that artifact's `.sig` file |
| `installer` | Optional. What people download: the Mac `.dmg`. Leave it out on Windows (the setup .exe is both). |
| `notes` | Release notes shown in the update prompt |

`201 { "release": { "id", "version", "platform", "url", "installer_url" } }`.
Uploading the same version and platform again replaces it.

---

## Portal side (for reference, not called by the app)

- **Chakra Planner page:** `https://chakragroups.in/planner`. Downloads,
  install steps, your signed-in computers. With Manage, also the Ably key,
  the Notion webhook token and everyone's computers.
- **Notion webhook receiver:** `POST https://chakragroups.in/webhooks/notion`.
- **Tables:** `planner_sessions`, `planner_settings`, `planner_releases`,
  `content_item_changes`; items are `content_items`.
- **Tests:** `tests/Feature/PlannerApiTest.php`.

## Storage devices (added 2026-12-05)

The app reports the drives plugged into the computer it runs on, so the
portal's **/storage** page shows each drive's health, free space, where it was
last seen and which footage is on it. The portal decides what is healthy and
alerts admins; the app only sends facts. Any signed-in teammate may report
(same as card offload) — no Chakra Planner permission needed.

### When to report

- On app start, then every **15 minutes** while running.
- Immediately when a removable drive / card is **mounted**.
- Skip the system drive (the OS disk) and network shares other than a NAS the
  user has marked in the app's settings.

### GET `api/planner/storage`

What the portal already knows (to show the names the studio gave each drive).

```json
{ "data": [ { "id": 3, "serial": "WX12345", "name": "Blue WD 4TB — Archive 1", "kind": "hdd",
             "health": "good", "status": "active", "last_seen_at": "2026-12-05T10:15:00+05:30" } ] }
```

### POST `api/planner/storage/report`

Throttled to 30 calls a minute. Up to 40 devices and 2,000 folders per device per call.

```json
{
  "computer": "EDIT-PC-2",
  "devices": [{
    "serial": "WX12345",                      // required: the drive's hardware serial
    "model": "WDC WD40NMZW",
    "kind": "hdd",                             // hdd | ssd | sd_card | nas | other
    "name": null,                              // optional; only used the first time the portal sees this serial
    "capacity_bytes": 4000787030016,
    "free_bytes": 1532000000000,
    "smart": {                                 // omit entirely when SMART can't be read (most cards)
      "passed": true,                          // overall SMART self-assessment
      "health_percent": 92,                    // SSD life left / NVMe "percentage used" inverted
      "temperature_c": 41,
      "power_on_hours": 5120,
      "reallocated_sectors": 0,                // attribute 5
      "pending_sectors": 0                     // attribute 197
    },
    "folders": [                               // the footage folders: see below
      { "path": "Mahavir/Nov - 2026", "size_bytes": 250000000000, "files_count": 640 }
    ]
  }]
}
```

Response — one entry per device, with the portal's verdict:

```json
{ "data": [ { "id": 3, "serial": "WX12345", "name": "Blue WD 4TB — Archive 1",
             "health": "good", "problem": null, "folders_matched": 12 } ] }
```

`problem` is `failing`, `warning`, `full` (under 10% free) or `null`. Show it
in the app's tray / top bar when not null.

**Reading SMART.** Windows: `Get-PhysicalDisk` + `Get-StorageReliabilityCounter`
(Temperature, Wear, ReadErrorsUncorrected, PowerOnHours) or bundled
`smartctl -j -a`. macOS: `smartctl -j -a` (bundle smartmontools; `diskutil info`
only gives SMART Verified/Failing → `passed`). USB enclosures often hide SMART:
then send no `smart` key — the portal shows "Not checked", never "Good".

**Folders.** Send the folders two levels deep from the drive's root (e.g.
`Mahavir/Nov - 2026`), with their total size and file count. Skip system
folders (`$RECYCLE.BIN`, `System Volume Information`, `.Spotlight-V100`,
`.Trashes`, `.fseventsd`). A report **replaces** the folder list the app sent
last time for that drive; folders added by hand on the portal are kept. The
portal matches each path to a client (by the client's footage folder prefix or
name) and a month (`Nov - 2026`, `November 2026`, `2026-11`), so keep the
studio's footage folder naming. Scanning sizes can be slow on big drives: run
it in the background and send the report when done; send a quick report
without `folders` first if needed (omitting `folders` leaves the list as it was).
