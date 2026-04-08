#!/usr/bin/env python3
"""
Streamora API — Developer Example Script (Python 3)

Full working examples for channel management via the Streamora REST API.
Covers: create, update, bulk import, list streams, packages, and more.

Usage:
  python3 streamora_api_example.py

Requirements: Python 3.6+ (no external dependencies)
Full API docs: http://your-streamora:8080/#/api-docs
"""

# =============================================================================
# CONFIGURATION
# =============================================================================

STREAMORA_URL = "http://localhost:8585"
USERNAME      = "admin"
PASSWORD      = ""

# Profile ID to assign to new channels (None = no profile).
# Profiles define running_mode, codecs, proxy, headers etc.
# See your profiles at: http://your-streamora:8080/#/profiles
PROFILE_ID = None

# Defaults applied to NEW channels only (updates preserve existing settings)
DEFAULTS = {
    "source_type":   "hls",         # direct | hls | dash | smooth
    "stream_mode":   "on_demand",   # on_demand | live
    "output_format": "hls",         # hls | mpegts
    "running_mode":  "",            # ffmpeg_remux | ffmpeg_transcode | direct | pipe | internal_remux (empty = profile default)
    "is_active":     True,
}

# =============================================================================
# Don't touch the code below if unsure, all you need is to fill config above and in the bottom.
# Read the API Docs from streamora menu to create your own custom script.
# =============================================================================

import json, os, ssl, sys, urllib.request, urllib.error, urllib.parse

_SSL = ssl.create_default_context()
_SSL.check_hostname = False
_SSL.verify_mode = ssl.CERT_NONE


class StreamoraAPI:
    """Streamora REST API client (stdlib only, no pip dependencies)."""

    def __init__(self, base_url, username, password):
        self.base_url = base_url.rstrip("/")
        self.token = None
        self._login(username, password)

    # ── HTTP ──────────────────────────────────────────────────────────────

    def _request(self, method, path, data=None):
        url = self.base_url + path
        headers = {"User-Agent": "StreamoraScript/1.0"}
        if self.token:
            headers["Authorization"] = f"Bearer {self.token}"
        body = None
        if data is not None:
            body = json.dumps(data).encode()
            headers["Content-Type"] = "application/json"
        req = urllib.request.Request(url, data=body, headers=headers, method=method)
        try:
            with urllib.request.urlopen(req, timeout=30, context=_SSL) as r:
                return r.status, json.loads(r.read().decode())
        except urllib.error.HTTPError as e:
            try:
                return e.code, json.loads(e.read().decode("utf-8", errors="replace"))
            except Exception:
                return e.code, {"error": str(e)}

    def get(self, path):               return self._request("GET", path)
    def post(self, path, data=None):   return self._request("POST", path, data)
    def put(self, path, data):         return self._request("PUT", path, data)
    def delete(self, path):            return self._request("DELETE", path)

    # ── AUTH ──────────────────────────────────────────────────────────────

    def _login(self, username, password):
        code, data = self.post("/api/auth/login", {"username": username, "password": password})
        if code != 200 or "token" not in data:
            raise SystemExit(f"Login failed (HTTP {code}): {data}")
        self.token = data["token"]

    # ── CHANNELS ─────────────────────────────────────────────────────────
    #
    # Available channel fields (all optional except name + source_url on create):
    #   name, source_url, source_type, stream_mode, output_format, running_mode,
    #   transcode_profile_id, drm_type, drm_keys, drm_license_url, drm_headers,
    #   drm_device, user_agent, referer, proxy_url, epg_channel_id, logo_url,
    #   unique_id, provider_channel_id, sort_order, is_active

    def list_channels(self, page=1, limit=50, search="", source_type="", stream_mode=""):
        params = f"?page={page}&limit={limit}"
        if search:      params += f"&search={urllib.parse.quote(search)}"
        if source_type: params += f"&source_type={source_type}"
        if stream_mode: params += f"&stream_mode={stream_mode}"
        return self.get(f"/api/channels{params}")

    def get_all_channels(self):
        all_ch, page = [], 1
        while True:
            code, data = self.list_channels(page=page, limit=500)
            if code != 200: raise Exception(f"Fetch channels failed: {data}")
            items = data.get("data", [])
            if not items: break
            all_ch.extend(items)
            if len(all_ch) >= data.get("total", 0): break
            page += 1
        return all_ch

    def get_channel(self, channel_id):         return self.get(f"/api/channels/{channel_id}")
    def create_channel(self, data):            return self.post("/api/channels", data)
    def update_channel(self, cid, data):       return self.put(f"/api/channels/{cid}", data)
    def delete_channel(self, cid):             return self.delete(f"/api/channels/{cid}")
    def restart_channel(self, cid):            return self.post(f"/api/channels/{cid}/restart")
    def stop_channel(self, cid):               return self.post(f"/api/channels/{cid}/stop")

    # ── STREAMS ──────────────────────────────────────────────────────────

    def get_active_streams(self):              return self.get("/api/streams/active")
    def get_stream_logs(self, cid):            return self.get(f"/api/streams/{cid}/logs")

    # ── PROFILES ─────────────────────────────────────────────────────────

    def list_profiles(self):                   return self.get("/api/profiles")
    def create_profile(self, data):            return self.post("/api/profiles", data)
    def update_profile(self, pid, data):       return self.put(f"/api/profiles/{pid}", data)

    # ── PACKAGES ─────────────────────────────────────────────────────────

    def list_packages(self):                   return self.get("/api/packages")
    def create_package(self, name, ch_ids):    return self.post("/api/packages", {"name": name, "channel_ids": [int(x) for x in ch_ids]})
    def update_package(self, pid, data):       return self.put(f"/api/packages/{pid}", data)

    # ── HELPERS ──────────────────────────────────────────────────────────

    def sync_channels(self, channels, profile_id=None, defaults=None):
        """Create or update channels by name. Returns stats dict."""
        existing = self.get_all_channels()
        name_map = {ch["name"].strip().lower(): ch for ch in existing}
        stats = {"created": 0, "updated": 0, "skipped": 0, "errors": 0}

        for entry in channels:
            name = entry.get("name", "").strip()
            if not name or not entry.get("source_url"):
                print(f"  [SKIP] missing name or source_url"); stats["skipped"] += 1; continue

            match = name_map.get(name.lower())
            if match:
                code, data = self.update_channel(match["id"], entry)
                if code == 200: print(f"  [UPDATE] '{name}' (ID:{match['id']})"); stats["updated"] += 1
                else: print(f"  [ERROR]  '{name}': {data}"); stats["errors"] += 1
            else:
                payload = dict(defaults or {})
                if profile_id is not None: payload["transcode_profile_id"] = profile_id
                payload.update(entry)
                code, data = self.create_channel(payload)
                if code in (200, 201): print(f"  [CREATE] '{name}' → ID:{data.get('id', '?')}"); stats["created"] += 1
                else: print(f"  [ERROR]  '{name}': {data}"); stats["errors"] += 1

        print(f"\n  created:{stats['created']}  updated:{stats['updated']}  skipped:{stats['skipped']}  errors:{stats['errors']}")
        return stats

    def import_json_file(self, path, profile_id=None, defaults=None):
        """Import channels from a JSON array file."""
        with open(path) as f:
            channels = json.load(f)
        print(f"  Importing {len(channels)} channels from {path}...")
        return self.sync_channels(channels, profile_id, defaults)

    def print_active_streams(self):
        """Print a table of currently active streams."""
        code, streams = self.get_active_streams()
        if code != 200: print(f"Error: {streams}"); return
        if not streams: print("No active streams."); return
        print(f"{'ID':<6} {'Name':<30} {'Status':<10} {'Codec':<10} {'Resolution':<12} {'Uptime'}")
        print("-" * 86)
        for cid, s in sorted(streams.items(), key=lambda x: int(x[0])):
            info = s.get("info", {})
            res = f"{info['width']}x{info['height']}" if info.get("width") else ""
            print(f"{cid:<6} {(s.get('channel_name') or '')[:29]:<30} {s.get('status',''):<10} {info.get('video_codec',''):<10} {res:<12} {s.get('uptime','')}")


# =============================================================================
# EXAMPLES — uncomment what you need
# =============================================================================

api = StreamoraAPI(STREAMORA_URL, USERNAME, PASSWORD)

# ── List active streams ──
api.print_active_streams()

# ── Create/update channels from a list ──
# api.sync_channels([
#     {"name": "My Channel",   "source_url": "https://example.com/live.m3u8"},
#     {"name": "My DRM Ch",    "source_url": "https://example.com/live.mpd", "source_type": "dash", "drm_type": "clearkey", "drm_keys": "kid:key"},
#     {"name": "My Widevine",  "source_url": "https://example.com/live.mpd", "source_type": "dash", "drm_type": "widevine", "drm_license_url": "https://lic.example.com/wv", "drm_device": "/path/to.wvd"},
# ], profile_id=PROFILE_ID, defaults=DEFAULTS)

# ── Import channels from JSON file ──
# api.import_json_file("/path/to/channels.json", profile_id=PROFILE_ID, defaults=DEFAULTS)

# ── Quick one-liner operations ──
# api.create_channel({"name": "New Channel", "source_url": "https://...", "source_type": "hls"})
# api.update_channel(123, {"source_url": "https://new-url...", "drm_keys": "kid:key"})
# api.restart_channel(123)
# api.stop_channel(123)
# api.delete_channel(123)
# api.create_package("Premium", [1, 2, 3, 4, 5])
