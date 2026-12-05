# Chakra Planner: brief for the storage-devices update

You are adding **storage-device reporting** to **Chakra Planner**, the studio's
Tauri desktop app (Windows and Mac, its own repository). The app should tell
the **Chakra Portal** about every drive plugged into the computer it runs on:
its health, free space, and the footage folders on it.

The portal side is **already built and live**. Read this file, then the
**"Storage devices"** section of [`API.md`](API.md): the endpoints, request
fields and responses are there. **Do not change the portal**; it belongs to
another session. If the API is missing something, write down what you need
and ask the user.

---

## 1. Why

Chakra Productions keeps client footage on many devices: external hard
drives, SSDs, SD / memory cards and a NAS. Today nobody can see which drive is
dying, which is full, or where a client's November footage lives. The portal
now has a **Storage** page (`https://chakragroups.in/storage`, admins only)
that shows all of this, **if the app reports it**. Until then, people have to
type everything in by hand.

## 2. Decisions already made by the user

| Topic | Decision |
|---|---|
| Devices | **All kinds:** hard drives, SSDs, SD / memory cards, NAS, anything else. |
| How data gets in | **Chakra Planner reports automatically**; manual entry on the portal stays for devices the app can't read. |
| Footage | **Track footage per drive**, matched to client and month. |
| Alerts | Go to **the admin only**, sent by the portal (push). **The app does not send alerts**. It only shows the portal's verdict. |
| Who reports | **Every teammate's app**, whatever their portal permissions. The endpoints are open to any signed-in token, the same as card offload. |

## 3. Scope (build this)

1. **Detect drives.** List mounted volumes and the physical disk behind each.
   Report: hardware serial, model, kind (`hdd`, `ssd`, `sd_card`, `nas`,
   `other`), capacity and free bytes.
   - **Skip the system disk** (the one the OS boots from).
   - **Skip network shares**, except a NAS the user has added in the app's
     settings (section 3.6).
   - A drive with several partitions is **one device**: sum the capacity and
     free space of its volumes, and scan folders on each.
   - **No hardware serial** (common with card readers and cheap USB
     enclosures): build a stable ID from the volume serial / UUID plus the
     capacity, and prefix it with `vol-` so it is clearly not a hardware
     serial.

2. **Read health (SMART)** where possible. Send it under `smart` and leave
   out any field you can't read. **When SMART can't be read at all, omit
   `smart` entirely.** The portal then shows "Not checked", never "Good".
   - **Windows:** `Get-PhysicalDisk` plus `Get-StorageReliabilityCounter`
     (Temperature, Wear, PowerOnHours, read errors) through PowerShell. If
     that fails, use a bundled `smartctl` (smartmontools, GPL, ship it as a
     sidecar binary) with `smartctl -j -a <device>`.
   - **macOS:** bundled `smartctl -j -a`. If that fails, use `diskutil info`;
     "SMART Status: Verified / Failing" maps to `passed` only.
   - Field mapping from `smartctl` JSON:
     - `passed` ← `smart_status.passed`
     - `temperature_c` ← `temperature.current`
     - `power_on_hours` ← `power_on_time.hours`
     - `reallocated_sectors` ← ATA attribute 5 raw value
     - `pending_sectors` ← ATA attribute 197 raw value
     - `health_percent` ← `100 − nvme_smart_health_information_log.percentage_used`
       for NVMe, or ATA attribute 231 / 233 normalised value for SSDs
   - `smartctl` may need admin rights on some setups. If it is denied, report
     without `smart`; do not prompt for elevation every 15 minutes. Offer a
     one-time "Allow health checks" button in settings instead.

3. **List footage folders.** List the folders **two levels deep** from each
   volume root (e.g. `Mahavir/Nov - 2026`), each with its total
   `size_bytes` and `files_count`.
   - **Skip system folders:** `$RECYCLE.BIN`, `System Volume Information`,
     `.Spotlight-V100`, `.Trashes`, `.fseventsd`, `.TemporaryItems`,
     `DCIM/.thumbnails`.
   - **Cards:** list `DCIM/*`, `PRIVATE/M4ROOT/CLIP` and similar camera
     folders as they are.
   - **Big drives scan slowly.** Run the scan in the background at low
     priority, and cache sizes by folder modified-time so a rescan only walks
     changed folders.
   - **First report:** send a quick report **without** `folders` (health and
     space right away), then a second one with `folders` when the scan
     finishes. Leaving out `folders` keeps the portal's existing folder list
     unchanged. Sending `folders` replaces the list the app sent last time
     for that drive.
   - Don't rename anything. The portal matches clients and months from the
     studio's own folder names.

4. **When to report**
   - On app start.
   - Every **15 minutes** while the app runs.
   - **Within 10 seconds of a drive being mounted** (watch mount events).
   - One `POST api/planner/storage/report` call can carry every device on
     this computer (up to 40). The endpoint is limited to 30 calls a minute;
     on a 429, wait and retry.
   - Send `computer` as the machine's friendly name (Windows computer name /
     macOS "Computer Name").

5. **Show the verdict in the app.** The response gives each device's
   `health` and `problem` (`failing`, `warning`, `full` or `null`).
   - Add a small **Drives** panel (top bar or tray menu). List each
     connected drive with its portal name, a health dot, and a free-space
     bar.
   - When any `problem` is not null, show a badge on the panel. For
     `failing`, also show a native notification **on this computer only**,
     once per session: "<name> is failing. Copy its footage to another
     drive."
   - Use `GET api/planner/storage` to show the names the studio gave each
     drive (matched by `serial`).
   - Add an **"Open in portal"** link to `https://chakragroups.in/storage`.

6. **Settings**
   - Storage reporting on/off. Default **on**.
   - "Allow health checks" (the one-time elevation, section 3.2).
   - Add a NAS: a mount path plus a name. It is reported as `kind: "nas"`,
     serial `nas-<hostname>-<share>`, with no `smart`.
   - Exclude a drive from reporting (stored locally by serial).

### Acceptance checks

- Plug in an external drive. Within about 10 seconds it appears on
  `/storage` with its model, capacity, free space and the computer name.
- A drive with SMART shows Good / Warning / Failing. An SD card shows "Not
  checked".
- After the folder scan, the drive's portal page lists its footage folders,
  and folders named like `Client/Nov - 2026` show the client and month.
- Unplug the drive and plug it into a second computer. It is the **same**
  device on the portal (same serial), now "last seen" on the second
  computer.
- Rescanning doesn't duplicate folders.
- With no network, reports are skipped quietly and sent on the next tick.
  Nothing piles up and nothing crashes.
- The system disk is never reported.

## 4. Errors to handle

| Response | Meaning | Do |
|---|---|---|
| 401 | Token expired or revoked | Same as the rest of the app: sign-in screen. |
| 403 `no_access` | Not a studio staff account | Stop reporting. Show the message once. |
| 422 | A field failed validation | Log the `errors` map and drop that report. Don't retry the same payload. |
| 429 | Too many calls | Back off 60 seconds. |
| 5xx / network | Portal unreachable | Retry on the next 15-minute tick. |

## 5. Don'ts

- Don't send file names, only folders and their totals.
- Don't judge health in the app. The portal's rules decide what Warning and
  Failing mean.
- Don't send the full raw `smartctl` output. Send only the fields listed in
  API.md.
- Don't write to the drives. The scan is read-only.
- Don't change the portal or its API. Ask the user if you need something.

## 6. Release

Ship it as a normal app update through the existing updater. Bump the minor
version (e.g. 0.x → 0.(x+1)). If you bundle `smartctl` as a sidecar, add its
GPL licence text to the app's About / licences screen.
