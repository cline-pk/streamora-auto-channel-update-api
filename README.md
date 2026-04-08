# Streamora Auto Channel Update API

Automate channel management on your **Streamora DRM Panel** using the REST API. Create, update, bulk import, and sync channels — including **Widevine**, **ClearKey**, and **DRM-protected streams** — with ready-to-use scripts in **PHP** and **Python**.

[![License: MIT](https://img.shields.io/badge/License-MIT-blue.svg)](LICENSE)
[![PHP 7.4+](https://img.shields.io/badge/PHP-7.4%2B-777BB4?logo=php&logoColor=white)](https://www.php.net/)
[![Python 3.6+](https://img.shields.io/badge/Python-3.6%2B-3776AB?logo=python&logoColor=white)](https://www.python.org/)

---

## What Is This?

A developer toolkit for the **Streamora DRM Panel API**. Instead of manually adding or editing channels through the web UI, these scripts let you automate everything via the API — perfect for bulk operations, scheduled syncs, and integration into your own tooling.

**Supported operations:**

- Create, update, and delete channels
- Bulk import channels from JSON files
- Sync channels by name (create new / update existing)
- Manage DRM channels (Widevine, ClearKey, PlayReady)
- List and monitor active streams
- Manage profiles and packages

## Why Use This?

| Without API Scripts | With API Scripts |
|---|---|
| Add channels one by one in the UI | Import hundreds of channels in seconds |
| Manually update source URLs | Bulk update with a single command |
| No automation possible | Schedule syncs via cron or CI/CD |
| Error-prone copy/paste for DRM keys | Programmatic DRM config with validation |

## Quick Start

### Prerequisites

- A running **Streamora** instance (default: `http://localhost:8585`)
- **PHP 7.4+** with cURL extension — or — **Python 3.6+** (no pip dependencies)
- API credentials (admin username & password)

### 1. Clone the Repository

```bash
git clone https://github.com/cline-pk/streamora-auto-channel-update-api.git
cd streamora-auto-channel-update-api
```

### 2. Configure

Open `streamora_api_example.php` or `streamora_api_example.py` and set your connection details:

**PHP:**
```php
$STREAMORA_URL = 'http://localhost:8585';
$USERNAME      = 'admin';
$PASSWORD      = 'your_password';
```

**Python:**
```python
STREAMORA_URL = "http://localhost:8585"
USERNAME      = "admin"
PASSWORD      = "your_password"
```

### 3. Run

```bash
# PHP
php streamora_api_example.php

# Python
python3 streamora_api_example.py
```

By default, both scripts print a table of currently active streams.

## Usage Examples

### Create a Single Channel

**PHP:**
```php
$api->createChannel([
    'name'       => 'My Channel',
    'source_url' => 'https://example.com/live.m3u8',
    'source_type'=> 'hls',
]);
```

**Python:**
```python
api.create_channel({
    "name":        "My Channel",
    "source_url":  "https://example.com/live.m3u8",
    "source_type": "hls",
})
```

### Create a Widevine DRM Channel

**PHP:**
```php
$api->createChannel([
    'name'            => 'Premium Movie',
    'source_url'      => 'https://example.com/live.mpd',
    'source_type'     => 'dash',
    'drm_type'        => 'widevine',
    'drm_license_url' => 'https://license.example.com/wv',
    'drm_device'      => '/path/to/device.wvd',
]);
```

**Python:**
```python
api.create_channel({
    "name":            "Premium Movie",
    "source_url":      "https://example.com/live.mpd",
    "source_type":     "dash",
    "drm_type":        "widevine",
    "drm_license_url": "https://license.example.com/wv",
    "drm_device":      "/path/to/device.wvd",
})
```

### Create a ClearKey DRM Channel

**PHP:**
```php
$api->createChannel([
    'name'        => 'ClearKey Stream',
    'source_url'  => 'https://example.com/live.mpd',
    'source_type' => 'dash',
    'drm_type'    => 'clearkey',
    'drm_keys'    => 'kid:key',
]);
```

**Python:**
```python
api.create_channel({
    "name":        "ClearKey Stream",
    "source_url":  "https://example.com/live.mpd",
    "source_type": "dash",
    "drm_type":    "clearkey",
    "drm_keys":    "kid:key",
})
```

### Bulk Import from JSON File

Prepare a `channels.json` file:

```json
[
    {
        "name": "Channel One",
        "source_url": "https://example.com/ch1.m3u8"
    },
    {
        "name": "Channel Two",
        "source_url": "https://example.com/ch2.m3u8"
    },
    {
        "name": "DRM Channel",
        "source_url": "https://example.com/drm.mpd",
        "source_type": "dash",
        "drm_type": "widevine",
        "drm_license_url": "https://license.example.com/wv",
        "drm_device": "/path/to/device.wvd"
    }
]
```

**PHP:**
```php
$api->importJsonFile('/path/to/channels.json', $PROFILE_ID, $DEFAULTS);
```

**Python:**
```python
api.import_json_file("/path/to/channels.json", profile_id=PROFILE_ID, defaults=DEFAULTS)
```

### Sync Channels (Smart Create/Update)

The `syncChannels` / `sync_channels` method matches channels **by name**. If a channel already exists, it updates it. If not, it creates a new one.

**PHP:**
```php
$api->syncChannels([
    ['name' => 'Sports HD',   'source_url' => 'https://new-provider.com/sports.m3u8'],
    ['name' => 'News Live',   'source_url' => 'https://new-provider.com/news.m3u8'],
], $PROFILE_ID, $DEFAULTS);
```

**Python:**
```python
api.sync_channels([
    {"name": "Sports HD",   "source_url": "https://new-provider.com/sports.m3u8"},
    {"name": "News Live",   "source_url": "https://new-provider.com/news.m3u8"},
], profile_id=PROFILE_ID, defaults=DEFAULTS)
```

Output:
```
  [UPDATE] 'Sports HD' (ID:42)
  [CREATE] 'News Live' → ID:108

  created:1  updated:1  skipped:0  errors:0
```

### Other Operations

```python
# Update a channel
api.update_channel(123, {"source_url": "https://new-url.com/stream.m3u8"})

# Restart / Stop a channel
api.restart_channel(123)
api.stop_channel(123)

# Delete a channel
api.delete_channel(123)

# Create a package
api.create_package("Premium", [1, 2, 3, 4, 5])

# List all profiles
api.list_profiles()

# List all packages
api.list_packages()
```

## Channel Fields Reference

| Field | Type | Required | Description |
|---|---|---|---|
| `name` | string | Yes (create) | Channel display name |
| `source_url` | string | Yes (create) | Stream source URL |
| `source_type` | string | No | `hls` \| `direct` \| `dash` \| `smooth` |
| `stream_mode` | string | No | `on_demand` \| `live` |
| `output_format` | string | No | `hls` \| `mpegts` |
| `running_mode` | string | No | `ffmpeg_remux` \| `ffmpeg_transcode` \| `direct` \| `pipe` \| `internal_remux` |
| `transcode_profile_id` | int | No | Profile ID for encoding settings |
| `drm_type` | string | No | `clearkey` \| `widevine` |
| `drm_keys` | string | No | ClearKey `kid:key` pair |
| `drm_license_url` | string | No | Widevine license server URL |
| `drm_headers` | string | No | Custom DRM request headers |
| `drm_device` | string | No | Path to `.wvd` device file |
| `user_agent` | string | No | Custom User-Agent header |
| `referer` | string | No | Custom Referer header |
| `proxy_url` | string | No | Proxy for source fetching |
| `epg_channel_id` | string | No | EPG guide mapping ID |
| `logo_url` | string | No | Channel logo URL |
| `unique_id` | string | No | Your custom unique identifier |
| `provider_channel_id` | string | No | Provider-side channel ID |
| `sort_order` | int | No | Display sort order |
| `is_active` | bool | No | Enable/disable the channel |

## API Endpoints

| Method | Endpoint | Description |
|---|---|---|
| POST | `/api/auth/login` | Authenticate and get JWT token |
| GET | `/api/channels` | List channels (paginated, filterable) |
| POST | `/api/channels` | Create a channel |
| PUT | `/api/channels/{id}` | Update a channel |
| DELETE | `/api/channels/{id}` | Delete a channel |
| POST | `/api/channels/{id}/restart` | Restart a channel stream |
| POST | `/api/channels/{id}/stop` | Stop a channel stream |
| GET | `/api/streams/active` | List all active streams |
| GET | `/api/streams/{id}/logs` | Get stream logs |
| GET | `/api/profiles` | List transcode profiles |
| POST | `/api/profiles` | Create a profile |
| PUT | `/api/profiles/{id}` | Update a profile |
| GET | `/api/packages` | List packages |
| POST | `/api/packages` | Create a package |
| PUT | `/api/packages/{id}` | Update a package |

Full interactive API documentation is available at `http://your-streamora:8080/#/api-docs`

## Default Settings

New channels are created with these defaults (configurable in the script):

```python
DEFAULTS = {
    "source_type":   "hls",
    "stream_mode":   "on_demand",
    "output_format": "hls",
    "running_mode":  "",           # empty = use profile default
    "is_active":     True,
}
```

## Keywords

Streamora API, DRM Panel, DRM Panel API, Widevine API Client, ClearKey DRM, DASH streaming, HLS channel management, bulk channel import, IPTV panel API, stream automation, Streamora channel sync, Widevine license integration, DRM streaming panel, channel management API, IPTV API script

## License

MIT — see [LICENSE](LICENSE) for details.
