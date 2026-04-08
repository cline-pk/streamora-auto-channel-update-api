<?php
/**
 * Streamora API — Developer Example Script (PHP)
 *
 * Full working examples for channel management via the Streamora REST API.
 * Covers: create, update, bulk import, list streams, packages, and more.
 *
 * Usage:
 *   php streamora_api_example.php
 *
 * Requirements: PHP 7.4+ with cURL extension
 * Full API docs: http://your-streamora:8080/#/api-docs
 */

// =============================================================================
// CONFIGURATION
// =============================================================================

$STREAMORA_URL = 'http://localhost:8585';
$USERNAME      = 'admin';
$PASSWORD      = '';

// Profile ID to assign to new channels (null = no profile).
// Profiles define running_mode, codecs, proxy, headers etc.
// See your profiles at: http://your-streamora:8080/#/profiles
$PROFILE_ID = null;

// Defaults applied to NEW channels only (updates preserve existing settings)
$DEFAULTS = [
    'source_type'   => 'hls',         // direct | hls | dash | smooth
    'stream_mode'   => 'on_demand',   // on_demand | live
    'output_format' => 'hls',         // hls | mpegts
    'running_mode'  => '',            // ffmpeg_remux | ffmpeg_transcode | direct | pipe | internal_remux (empty = profile default)
    'is_active'     => true,
];

// =============================================================================
// Don't touch the code below if unsure, all you need is to fill config above and in the bottom.
// Read the API Docs from streamora menu to create your own custom script.
// =============================================================================

class StreamoraAPI {
    private $baseUrl, $token, $timeout;

    public function __construct($baseUrl, $username, $password, $timeout = 30) {
        $this->baseUrl = rtrim($baseUrl, '/');
        $this->timeout = $timeout;
        $this->login($username, $password);
    }

    // ── HTTP ────────────────────────────────────────────────────────────

    private function request($method, $path, $data = null) {
        $url = $this->baseUrl . $path;
        $headers = ['User-Agent: StreamoraScript/1.0'];
        if ($this->token) $headers[] = 'Authorization: Bearer ' . $this->token;
        if ($data !== null) $headers[] = 'Content-Type: application/json';

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => $this->timeout,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_HTTPHEADER     => $headers,
        ]);
        if ($data !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
        if ($method === 'POST')     curl_setopt($ch, CURLOPT_POST, true);
        elseif ($method !== 'GET')  curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);

        $resp = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);
        curl_close($ch);
        if ($err) throw new Exception("Request failed: $err ($url)");
        return ['code' => $code, 'data' => json_decode($resp, true) ?: []];
    }

    public function get($path)             { return $this->request('GET', $path); }
    public function post($path, $d = null) { return $this->request('POST', $path, $d); }
    public function put($path, $d)         { return $this->request('PUT', $path, $d); }
    public function del($path)             { return $this->request('DELETE', $path); }

    // ── AUTH ────────────────────────────────────────────────────────────

    private function login($username, $password) {
        $r = $this->post('/api/auth/login', ['username' => $username, 'password' => $password]);
        if ($r['code'] !== 200 || empty($r['data']['token']))
            throw new Exception('Login failed: ' . json_encode($r['data']));
        $this->token = $r['data']['token'];
    }

    // ── CHANNELS ────────────────────────────────────────────────────────
    //
    // Available channel fields (all optional except name + source_url on create):
    //   name, source_url, source_type, stream_mode, output_format, running_mode,
    //   transcode_profile_id, drm_type, drm_keys, drm_license_url, drm_headers,
    //   drm_device, user_agent, referer, proxy_url, epg_channel_id, logo_url,
    //   unique_id, provider_channel_id, sort_order, is_active

    public function listChannels($page = 1, $limit = 50, $search = '', $sourceType = '', $streamMode = '') {
        $p = "?page=$page&limit=$limit";
        if ($search)     $p .= '&search=' . urlencode($search);
        if ($sourceType) $p .= "&source_type=$sourceType";
        if ($streamMode) $p .= "&stream_mode=$streamMode";
        return $this->get("/api/channels$p");
    }

    public function getAllChannels() {
        $all = []; $page = 1;
        do {
            $r = $this->listChannels($page, 500);
            if ($r['code'] !== 200) throw new Exception('Fetch channels failed: ' . json_encode($r['data']));
            $items = $r['data']['data'] ?? [];
            if (empty($items)) break;
            $all = array_merge($all, $items);
            $page++;
        } while (count($all) < ($r['data']['total'] ?? 0));
        return $all;
    }

    public function getChannel($id)         { return $this->get("/api/channels/$id"); }
    public function createChannel($data)    { return $this->post('/api/channels', $data); }
    public function updateChannel($id, $d)  { return $this->put("/api/channels/$id", $d); }
    public function deleteChannel($id)      { return $this->del("/api/channels/$id"); }
    public function restartChannel($id)     { return $this->post("/api/channels/$id/restart"); }
    public function stopChannel($id)        { return $this->post("/api/channels/$id/stop"); }

    // ── STREAMS ─────────────────────────────────────────────────────────

    public function getActiveStreams()       { return $this->get('/api/streams/active'); }
    public function getStreamLogs($id)      { return $this->get("/api/streams/$id/logs"); }

    // ── PROFILES ────────────────────────────────────────────────────────

    public function listProfiles()             { return $this->get('/api/profiles'); }
    public function createProfile($data)       { return $this->post('/api/profiles', $data); }
    public function updateProfile($id, $data)  { return $this->put("/api/profiles/$id", $data); }

    // ── PACKAGES ────────────────────────────────────────────────────────

    public function listPackages()             { return $this->get('/api/packages'); }
    public function createPackage($name, $ids) { return $this->post('/api/packages', ['name' => $name, 'channel_ids' => array_map('intval', $ids)]); }
    public function updatePackage($id, $data)  { return $this->put("/api/packages/$id", $data); }

    // ── HELPERS ─────────────────────────────────────────────────────────

    /** Create or update channels by name match. */
    public function syncChannels($channels, $profileId = null, $defaults = []) {
        $existing = $this->getAllChannels();
        $nameMap = [];
        foreach ($existing as $ch) $nameMap[strtolower(trim($ch['name']))] = $ch;
        $stats = ['created' => 0, 'updated' => 0, 'skipped' => 0, 'errors' => 0];

        foreach ($channels as $entry) {
            $name = trim($entry['name'] ?? '');
            if (!$name || empty($entry['source_url'])) { echo "  [SKIP] missing name or source_url\n"; $stats['skipped']++; continue; }
            $match = $nameMap[strtolower($name)] ?? null;

            if ($match) {
                $r = $this->updateChannel($match['id'], $entry);
                if ($r['code'] == 200) { echo "  [UPDATE] '$name' (ID:{$match['id']})\n"; $stats['updated']++; }
                else { echo "  [ERROR]  '$name': " . json_encode($r['data']) . "\n"; $stats['errors']++; }
            } else {
                $payload = array_merge($defaults, $entry);
                if ($profileId !== null) $payload['transcode_profile_id'] = $profileId;
                $r = $this->createChannel($payload);
                if ($r['code'] == 200 || $r['code'] == 201) { $nid = $r['data']['id'] ?? '?'; echo "  [CREATE] '$name' → ID:$nid\n"; $stats['created']++; }
                else { echo "  [ERROR]  '$name': " . json_encode($r['data']) . "\n"; $stats['errors']++; }
            }
        }
        echo "\n  created:{$stats['created']}  updated:{$stats['updated']}  skipped:{$stats['skipped']}  errors:{$stats['errors']}\n";
        return $stats;
    }

    /** Import channels from a JSON array file. */
    public function importJsonFile($path, $profileId = null, $defaults = []) {
        $channels = json_decode(file_get_contents($path), true);
        echo "  Importing " . count($channels) . " channels from $path...\n";
        return $this->syncChannels($channels, $profileId, $defaults);
    }

    /** Print a table of active streams. */
    public function printActiveStreams() {
        $r = $this->getActiveStreams();
        if ($r['code'] !== 200) { echo "Error: " . json_encode($r['data']) . "\n"; return; }
        if (empty($r['data'])) { echo "No active streams.\n"; return; }
        printf("%-6s %-30s %-10s %-10s %-12s %s\n", 'ID', 'Name', 'Status', 'Codec', 'Resolution', 'Uptime');
        echo str_repeat('-', 86) . "\n";
        ksort($r['data']);
        foreach ($r['data'] as $cid => $s) {
            $i = $s['info'] ?? [];
            $res = !empty($i['width']) ? "{$i['width']}x{$i['height']}" : '';
            printf("%-6s %-30s %-10s %-10s %-12s %s\n", $cid, substr($s['channel_name'] ?? '', 0, 29), $s['status'] ?? '', $i['video_codec'] ?? '', $res, $s['uptime'] ?? '');
        }
    }
}

// =============================================================================
// EXAMPLES — uncomment what you need
// =============================================================================

$api = new StreamoraAPI($STREAMORA_URL, $USERNAME, $PASSWORD);

// ── List active streams ──
$api->printActiveStreams();

// ── Create/update channels from a list ──
// $api->syncChannels([
//     ['name' => 'My Channel',   'source_url' => 'https://example.com/live.m3u8'],
//     ['name' => 'My DRM Ch',    'source_url' => 'https://example.com/live.mpd', 'source_type' => 'dash', 'drm_type' => 'clearkey', 'drm_keys' => 'kid:key'],
//     ['name' => 'My Widevine',  'source_url' => 'https://example.com/live.mpd', 'source_type' => 'dash', 'drm_type' => 'widevine', 'drm_license_url' => 'https://lic.example.com/wv', 'drm_device' => '/path/to.wvd'],
// ], $PROFILE_ID, $DEFAULTS);

// ── Import channels from JSON file ──
// $api->importJsonFile('/path/to/channels.json', $PROFILE_ID, $DEFAULTS);

// ── Quick one-liner operations ──
// $api->createChannel(['name' => 'New Channel', 'source_url' => 'https://...', 'source_type' => 'hls']);
// $api->updateChannel(123, ['source_url' => 'https://new-url...', 'drm_keys' => 'kid:key']);
// $api->restartChannel(123);
// $api->stopChannel(123);
// $api->deleteChannel(123);
// $api->createPackage('Premium', [1, 2, 3, 4, 5]);
