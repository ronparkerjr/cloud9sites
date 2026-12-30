<?php
// Cloud 9 Sites /open — private sent-mail + open/click statistics.
// Secrets and data live OUTSIDE the public website folder (see cloud9_config_path).
// Nothing in this file is secret; the repo is public.

declare(strict_types=1);

function cloud9_private_dir(): ?string
{
    $candidates = [
        dirname(__DIR__, 2) . '/cloud9-private',   // domains/<domain>/cloud9-private
        dirname(__DIR__) . '/.cloud9-private',     // fallback, guarded by .htaccess in setup
    ];
    foreach ($candidates as $dir) {
        if (is_file($dir . '/config.php')) {
            return $dir;
        }
    }
    return null;
}

function cloud9_config(): ?array
{
    $dir = cloud9_private_dir();
    if ($dir === null) {
        return null;
    }
    $cfg = require $dir . '/config.php';
    return is_array($cfg) ? $cfg : null;
}

function cloud9_data_path(string $name): ?string
{
    $dir = cloud9_private_dir();
    return $dir === null ? null : $dir . '/' . $name;
}

function cloud9_read_json(string $name, $default)
{
    $path = cloud9_data_path($name);
    if ($path === null || !is_file($path)) {
        return $default;
    }
    $raw = file_get_contents($path);
    $data = json_decode((string)$raw, true);
    return $data === null ? $default : $data;
}

function cloud9_write_json(string $name, $data): bool
{
    $path = cloud9_data_path($name);
    if ($path === null) {
        return false;
    }
    $tmp = $path . '.tmp';
    if (file_put_contents($tmp, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX) === false) {
        return false;
    }
    @chmod($tmp, 0600);
    return rename($tmp, $path);
}

function cloud9_append_event(array $event): void
{
    $path = cloud9_data_path('events.jsonl');
    if ($path === null) {
        return;
    }
    $line = json_encode($event, JSON_UNESCAPED_SLASHES) . "\n";
    $fh = fopen($path, 'ab');
    if ($fh) {
        flock($fh, LOCK_EX);
        fwrite($fh, $line);
        flock($fh, LOCK_UN);
        fclose($fh);
        @chmod($path, 0600);
    }
}

function cloud9_events(): array
{
    $path = cloud9_data_path('events.jsonl');
    if ($path === null || !is_file($path)) {
        return [];
    }
    $excluded = cloud9_excluded_ips();
    $out = [];
    foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
        $row = json_decode($line, true);
        // Events from exempt IPs (Ron's own) never count in the stats,
        // including any recorded before the exemption was added.
        if (is_array($row) && !in_array((string)($row['ip'] ?? ''), $excluded, true)) {
            $out[] = $row;
        }
    }
    return $out;
}

function cloud9_registry(): array
{
    $rows = cloud9_read_json('emails.json', []);
    return is_array($rows) ? $rows : [];
}

function cloud9_save_registry(array $rows): bool
{
    return cloud9_write_json('emails.json', array_values($rows));
}

// ---------- Muse API connection key ----------
// Only the SHA-256 hash is stored (private folder). The key itself is shown
// once in the dashboard when created, then saved by Ron into Muse's Secure
// Vault; Muse's helper sends it as a Bearer token to /open/api.php.

function cloud9_api_token_record(): ?array
{
    $row = cloud9_read_json('api-token.json', null);
    return is_array($row) && !empty($row['hash']) ? $row : null;
}

/** Create (or replace) the API key. Returns the plain key, shown once. */
function cloud9_api_token_create(): ?string
{
    $token = 'c9_' . bin2hex(random_bytes(24));
    $ok = cloud9_write_json('api-token.json', [
        'hash' => hash('sha256', $token),
        'created_at' => time(),
    ]);
    return $ok ? $token : null;
}

function cloud9_api_token_ok(string $token): bool
{
    $row = cloud9_api_token_record();
    if ($row === null || $token === '') {
        return false;
    }
    return hash_equals((string)$row['hash'], hash('sha256', $token));
}

function cloud9_sign(array $cfg, string $data): string
{
    return substr(hash_hmac('sha256', $data, (string)($cfg['secret'] ?? '')), 0, 32);
}

function cloud9_b64url(string $s): string
{
    return rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
}

function cloud9_b64url_decode(string $s): string
{
    $pad = strlen($s) % 4;
    if ($pad) {
        $s .= str_repeat('=', 4 - $pad);
    }
    return (string)base64_decode(strtr($s, '-_', '+/'), true);
}

function cloud9_client_ip(): string
{
    return (string)($_SERVER['REMOTE_ADDR'] ?? '');
}

/**
 * IPs exempt from open/click stats (Ron's own connections).
 * Stored only in the private folder, never in this public repo.
 * An 'excluded_ips' list in the private config is honoured too.
 */
function cloud9_excluded_ips(): array
{
    $ips = [];
    $saved = cloud9_read_json('excluded-ips.json', []);
    foreach (is_array($saved) ? $saved : [] as $row) {
        $ip = is_array($row) ? (string)($row['ip'] ?? '') : (string)$row;
        if ($ip !== '') {
            $ips[] = $ip;
        }
    }
    $cfg = cloud9_config();
    foreach ((array)($cfg['excluded_ips'] ?? []) as $ip) {
        if ((string)$ip !== '') {
            $ips[] = (string)$ip;
        }
    }
    return array_values(array_unique($ips));
}

function cloud9_is_excluded_ip(string $ip): bool
{
    return $ip !== '' && in_array($ip, cloud9_excluded_ips(), true);
}

/** Add an IP to the private exemption list. Returns true if it is exempt now. */
function cloud9_exempt_ip(string $ip): bool
{
    if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
        return false;
    }
    if (cloud9_is_excluded_ip($ip)) {
        return true;
    }
    $saved = cloud9_read_json('excluded-ips.json', []);
    $saved = is_array($saved) ? array_values($saved) : [];
    $saved[] = ['ip' => $ip, 'added_at' => time()];
    return cloud9_write_json('excluded-ips.json', $saved);
}

function cloud9_machine_open(string $ua, string $ip): bool
{
    $needles = ['GoogleImageProxy', 'ggpht.com', 'AppleMail', 'CFNetwork', 'YahooMailProxy', 'Outlook-iOS', 'Microsoft Office'];
    foreach ($needles as $n) {
        if (stripos($ua, $n) !== false) {
            return true;
        }
    }
    // Gmail also fetches images from Google IP ranges with a spoofed old
    // Chrome/Edge user agent and no proxy marker (seen Dec 28, 2026 from
    // 66.249.90.x). Treat Google-range fetches as possible machine opens.
    $googlePrefixes = ['66.249.', '66.102.', '64.233.', '72.14.', '74.125.', '173.194.', '209.85.', '216.58.', '216.239.'];
    foreach ($googlePrefixes as $p) {
        if (str_starts_with($ip, $p)) {
            return true;
        }
    }
    return false;
}

function cloud9_device_label(string $ua): string
{
    if ($ua === '') {
        return 'Unknown device';
    }
    if (stripos($ua, 'GoogleImageProxy') !== false) {
        return 'Gmail image proxy';
    }
    if (preg_match('/iPhone|iPad/i', $ua)) {
        return 'iPhone/iPad';
    }
    if (preg_match('/Android/i', $ua)) {
        return 'Android';
    }
    if (preg_match('/Macintosh|Mac OS X/i', $ua)) {
        return 'Mac';
    }
    if (preg_match('/Windows/i', $ua)) {
        return 'Windows';
    }
    if (preg_match('/Linux/i', $ua)) {
        return 'Linux';
    }
    return 'Other';
}

function cloud9_password_ok(array $cfg, string $password): bool
{
    $stored = (string)($cfg['dashboard_password'] ?? '');
    // Format: pbkdf2$iterations$salt_hex$hash_hex
    $parts = explode('$', $stored);
    if (count($parts) === 4 && $parts[0] === 'pbkdf2') {
        $calc = substr(hash_pbkdf2('sha256', $password, hex2bin($parts[2]), (int)$parts[1], 0), 0, strlen($parts[3]));
        return hash_equals($parts[3], $calc);
    }
    if ($stored !== '' && str_starts_with($stored, '$2y$')) {
        return password_verify($password, $stored);
    }
    return false;
}

// ---------- Minimal IMAP client (TLS) ----------

class Cloud9Imap
{
    private $fp = null;
    private int $tag = 0;
    public string $error = '';

    public function connect(string $host, int $port, string $user, string $pass): bool
    {
        $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true]]);
        $this->fp = @stream_socket_client("ssl://{$host}:{$port}", $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $ctx);
        if (!$this->fp) {
            $this->error = 'Could not connect to the mailbox server.';
            return false;
        }
        stream_set_timeout($this->fp, 20);
        $this->read_until_tag(null); // greeting
        $resp = $this->command('LOGIN ' . $this->quote($user) . ' ' . $this->quote($pass));
        if (!$this->ok($resp)) {
            $this->error = 'Mailbox sign-in failed. The mailbox password in the private config may be wrong.';
            return false;
        }
        return true;
    }

    private function quote(string $s): string
    {
        return '"' . str_replace(['\\', '"'], ['\\\\', '\\"'], $s) . '"';
    }

    private function ok(array $resp): bool
    {
        foreach ($resp as $line) {
            if (preg_match('/^a\d+ OK\b/', $line)) {
                return true;
            }
        }
        return false;
    }

    public function command(string $cmd): array
    {
        $tag = 'a' . (++$this->tag);
        fwrite($this->fp, $tag . ' ' . $cmd . "\r\n");
        return $this->read_until_tag($tag);
    }

    private function read_until_tag(?string $tag): array
    {
        $lines = [];
        while (!feof($this->fp)) {
            $line = fgets($this->fp);
            if ($line === false) {
                break;
            }
            // Literal string {n} at end of line: read n bytes verbatim.
            if (preg_match('/\{(\d+)\}\r?\n$/', $line, $m)) {
                $need = (int)$m[1];
                $buf = '';
                while (strlen($buf) < $need && !feof($this->fp)) {
                    $chunk = fread($this->fp, min(8192, $need - strlen($buf)));
                    if ($chunk === false || $chunk === '') {
                        break;
                    }
                    $buf .= $chunk;
                }
                $lines[] = $line . $buf;
                continue;
            }
            $lines[] = $line;
            if ($tag === null) {
                break;
            }
            if (str_starts_with($line, $tag . ' ')) {
                break;
            }
        }
        return $lines;
    }

    public function list_folders(): array
    {
        $resp = $this->command('LIST "" "*"');
        $folders = [];
        foreach ($resp as $line) {
            if (preg_match('/^\* LIST \([^)]*\) "[^"]*" (.+?)\r?\n?$/s', trim($line), $m)) {
                $name = trim($m[1]);
                if (str_starts_with($name, '"') && str_ends_with($name, '"')) {
                    $name = stripcslashes(substr($name, 1, -1));
                }
                $folders[] = $name;
            }
        }
        return $folders;
    }

    public function select(string $folder): bool
    {
        return $this->ok($this->command('SELECT ' . $this->quote($folder)));
    }

    public function search_all_uids(): array
    {
        $resp = $this->command('UID SEARCH ALL');
        foreach ($resp as $line) {
            if (preg_match('/^\* SEARCH([ 0-9]*)/', $line, $m)) {
                $ids = array_filter(array_map('intval', explode(' ', trim($m[1]))));
                return array_values($ids);
            }
        }
        return [];
    }

    public function fetch_message(int $uid): ?array
    {
        $resp = $this->command(
            'UID FETCH ' . $uid .
            ' (BODY.PEEK[HEADER.FIELDS (DATE FROM TO SUBJECT MESSAGE-ID)] BODY.PEEK[TEXT])'
        );
        $raw = implode('', $resp);
        // Split header literal and body literal.
        if (!preg_match_all('/\{(\d+)\}\r?\n/', $raw, $mm, PREG_OFFSET_CAPTURE)) {
            return null;
        }
        $parts = [];
        foreach ($mm[0] as $i => $whole) {
            $start = $whole[1] + strlen($whole[0]);
            $len = (int)$mm[1][$i][0];
            $parts[] = substr($raw, $start, $len);
        }
        $headers = cloud9_parse_headers($parts[0] ?? '');
        $body = cloud9_extract_text($parts[1] ?? '', $headers);
        return ['uid' => $uid, 'headers' => $headers, 'body' => $body];
    }

    public function append(string $folder, string $message): bool
    {
        $tag = 'a' . (++$this->tag);
        fwrite($this->fp, $tag . ' APPEND ' . $this->quote($folder) . ' (\\Seen) {' . strlen($message) . "}\r\n");
        $line = fgets($this->fp);
        if ($line === false || !str_starts_with($line, '+')) {
            return false;
        }
        fwrite($this->fp, $message . "\r\n");
        $resp = $this->read_until_tag($tag);
        return $this->ok($resp);
    }

    public function close(): void
    {
        if ($this->fp) {
            @fwrite($this->fp, 'a999 LOGOUT' . "\r\n");
            fclose($this->fp);
            $this->fp = null;
        }
    }
}

function cloud9_parse_headers(string $raw): array
{
    $raw = str_replace("\r\n", "\n", $raw);
    $raw = preg_replace('/\n[ \t]+/', ' ', $raw);
    $headers = [];
    foreach (explode("\n", $raw) as $line) {
        if (preg_match('/^([A-Za-z-]+):\s*(.*)$/', $line, $m)) {
            $headers[strtolower($m[1])] = cloud9_decode_mime(trim($m[2]));
        }
    }
    return $headers;
}

function cloud9_decode_mime(string $s): string
{
    if (function_exists('mb_decode_mimeheader')) {
        $d = @mb_decode_mimeheader($s);
        if (is_string($d) && $d !== '') {
            return $d;
        }
    }
    return preg_replace_callback('/=\?[^?]+\?([bq])\?([^?]*)\?=/i', function ($m) {
        $data = strtolower($m[1]) === 'b'
            ? base64_decode($m[2])
            : quoted_printable_decode(str_replace('_', ' ', $m[2]));
        return (string)$data;
    }, $s);
}

function cloud9_extract_text(string $body, array $headers): string
{
    // Multipart: pull the text/plain part.
    if (preg_match('/boundary="?([^";]+)"?/', $body, $bm) || str_contains($body, 'Content-Type:')) {
        if (preg_match('/--([A-Za-z0-9\'()+_,.\/:=?-]+)/', $body, $bm)) {
            $boundary = $bm[1];
            foreach (explode('--' . $boundary, $body) as $part) {
                if (stripos($part, 'Content-Type: text/plain') !== false) {
                    $split = preg_split("/\r?\n\r?\n/", $part, 2);
                    $text = $split[1] ?? '';
                    if (stripos($part, 'base64') !== false) {
                        $text = (string)base64_decode(preg_replace('/\s+/', '', $text));
                    } elseif (stripos($part, 'quoted-printable') !== false) {
                        $text = quoted_printable_decode($text);
                    }
                    return trim($text);
                }
            }
        }
    }
    if (preg_match('/^[A-Za-z0-9+\/=\r\n]+$/', trim($body)) && strlen(trim($body)) > 40) {
        $decoded = base64_decode(preg_replace('/\s+/', '', trim($body)), true);
        if ($decoded !== false && mb_check_encoding($decoded, 'UTF-8')) {
            return trim($decoded);
        }
    }
    return trim(quoted_printable_decode($body));
}

function cloud9_imap(array $cfg): ?Cloud9Imap
{
    $imap = new Cloud9Imap();
    $ok = $imap->connect(
        (string)($cfg['imap_host'] ?? 'sunfire.mxroute.com'),
        (int)($cfg['imap_port'] ?? 993),
        (string)($cfg['mailbox_user'] ?? 'hello@cloud9sites.com'),
        (string)($cfg['mailbox_password'] ?? '')
    );
    return $ok ? $imap : null;
}

function cloud9_sent_folder(Cloud9Imap $imap, array $cfg): string
{
    if (!empty($cfg['sent_folder'])) {
        return (string)$cfg['sent_folder'];
    }
    foreach ($imap->list_folders() as $folder) {
        if (preg_match('/(^|\.)Sent( Items| Messages)?$/i', $folder)) {
            return $folder;
        }
    }
    return 'INBOX.Sent';
}

/** Live Sent list from the mailbox, cached briefly in the private dir. */
function cloud9_sent_messages(array $cfg, bool $force = false): array
{
    $cache = cloud9_read_json('sent-cache.json', null);
    if (!$force && is_array($cache) && isset($cache['at'], $cache['rows'])
        && time() - (int)$cache['at'] < 60) {
        return ['rows' => $cache['rows'], 'error' => ''];
    }
    $imap = cloud9_imap($cfg);
    if ($imap === null) {
        return ['rows' => is_array($cache['rows'] ?? null) ? $cache['rows'] : [],
                'error' => 'Could not sign in to the hello@ mailbox. Check the mailbox password in the private config.'];
    }
    $folder = cloud9_sent_folder($imap, $cfg);
    if (!$imap->select($folder)) {
        $imap->close();
        return ['rows' => [], 'error' => 'Could not open the Sent folder (' . $folder . ') in the mailbox.'];
    }
    $uids = $imap->search_all_uids();
    $uids = array_slice($uids, -50);
    $rows = [];
    foreach (array_reverse($uids) as $uid) {
        $msg = $imap->fetch_message((int)$uid);
        if ($msg === null) {
            continue;
        }
        $h = $msg['headers'];
        $rows[] = [
            'uid' => (int)$uid,
            'date' => $h['date'] ?? '',
            'ts' => isset($h['date']) ? (int)strtotime($h['date']) : 0,
            'to' => $h['to'] ?? '',
            'subject' => $h['subject'] ?? '(no subject)',
            'message_id' => trim($h['message-id'] ?? '', '<> '),
            'body' => $msg['body'],
        ];
    }
    $imap->close();
    cloud9_write_json('sent-cache.json', ['at' => time(), 'rows' => $rows]);
    return ['rows' => $rows, 'error' => ''];
}

/** Recent inbox headers, for reply detection. Cached briefly. */
function cloud9_inbox_headers(array $cfg): array
{
    $cache = cloud9_read_json('inbox-cache.json', null);
    if (is_array($cache) && isset($cache['at'], $cache['rows'])
        && time() - (int)$cache['at'] < 60) {
        return $cache['rows'];
    }
    $imap = cloud9_imap($cfg);
    if ($imap === null || !$imap->select('INBOX')) {
        if ($imap) {
            $imap->close();
        }
        return is_array($cache['rows'] ?? null) ? $cache['rows'] : [];
    }
    $uids = array_slice($imap->search_all_uids(), -50);
    $rows = [];
    foreach (array_reverse($uids) as $uid) {
        $msg = $imap->fetch_message((int)$uid);
        if ($msg === null) {
            continue;
        }
        $h = $msg['headers'];
        $rows[] = [
            'uid' => (int)$uid,
            'date' => $h['date'] ?? '',
            'ts' => isset($h['date']) ? (int)strtotime($h['date']) : 0,
            'from' => $h['from'] ?? '',
            'subject' => $h['subject'] ?? '',
        ];
    }
    $imap->close();
    cloud9_write_json('inbox-cache.json', ['at' => time(), 'rows' => $rows]);
    return $rows;
}

// ---------- Tracked sending via SMTP ----------

function cloud9_smtp_send(array $cfg, string $to, string $subject, string $message): array
{
    $host = (string)($cfg['smtp_host'] ?? 'sunfire.mxroute.com');
    $port = (int)($cfg['smtp_port'] ?? 465);
    $user = (string)($cfg['mailbox_user'] ?? 'hello@cloud9sites.com');
    $pass = (string)($cfg['mailbox_password'] ?? '');
    $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true]]);
    $fp = @stream_socket_client("ssl://{$host}:{$port}", $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $ctx);
    if (!$fp) {
        return ['ok' => false, 'error' => 'Could not connect to the mail server.'];
    }
    stream_set_timeout($fp, 20);
    $read = function () use ($fp): string {
        $data = '';
        while (($line = fgets($fp)) !== false) {
            $data .= $line;
            if (preg_match('/^\d{3} /', $line)) {
                break;
            }
        }
        return $data;
    };
    $cmd = function (string $c) use ($fp, $read): string {
        fwrite($fp, $c . "\r\n");
        return $read();
    };
    $read();
    $cmd('EHLO cloud9sites.com');
    $cmd('AUTH LOGIN');
    $cmd(base64_encode($user));
    $resp = $cmd(base64_encode($pass));
    if (!str_starts_with($resp, '235')) {
        fclose($fp);
        return ['ok' => false, 'error' => 'Mail server sign-in failed. Check the mailbox password in the private config.'];
    }
    $cmd('MAIL FROM:<' . $user . '>');
    $resp = $cmd('RCPT TO:<' . $to . '>');
    if (!str_starts_with($resp, '25')) {
        fclose($fp);
        return ['ok' => false, 'error' => 'Mail server rejected the recipient: ' . trim($resp)];
    }
    $cmd('DATA');
    $data = preg_replace('/^\./m', '..', str_replace("\r\n", "\n", $message));
    fwrite($fp, str_replace("\n", "\r\n", $data) . "\r\n.\r\n");
    $resp = $read();
    $cmd('QUIT');
    fclose($fp);
    if (!str_starts_with($resp, '250')) {
        return ['ok' => false, 'error' => 'Mail server did not accept the message: ' . trim($resp)];
    }
    return ['ok' => true, 'error' => ''];
}

/**
 * HTML version of a plain-text body with tracked links and (optionally)
 * the open-tracking pixel. Used for hello@ SMTP sends and for tracked
 * Gmail sends registered through /open/api.php.
 */
function cloud9_tracked_html(array $cfg, string $id, string $body, bool $tracked = true): string
{
    $pixelSig = cloud9_sign($cfg, 'pixel:' . $id);
    $pixelUrl = 'https://cloud9sites.com/open/p.php?e=' . $id . '&s=' . $pixelSig;

    $htmlBody = htmlspecialchars($body, ENT_QUOTES, 'UTF-8');
    // Track links in the HTML part; the plain-text part keeps the real URLs.
    // The untracked variant (for the Sent-folder copy) keeps direct links and
    // no pixel, so Ron opening his own copy never counts as a recipient open
    // or click — even through Gmail's image proxy, which hides his IP.
    $htmlBody = preg_replace_callback('#https?://[^\s<]+#', function ($m) use ($cfg, $id, $tracked) {
        $url = html_entity_decode($m[0], ENT_QUOTES, 'UTF-8');
        $trimmed = rtrim($url, '.,)');
        $suffix = substr($url, strlen($trimmed));
        $href = $trimmed;
        if ($tracked) {
            $sig = cloud9_sign($cfg, 'click:' . $id . ':' . $trimmed);
            $href = 'https://cloud9sites.com/open/c.php?e=' . $id
                . '&u=' . cloud9_b64url($trimmed) . '&s=' . $sig;
        }
        return '<a href="' . htmlspecialchars($href, ENT_QUOTES, 'UTF-8') . '">'
            . htmlspecialchars($trimmed, ENT_QUOTES, 'UTF-8') . '</a>' . $suffix;
    }, $htmlBody);
    $paragraphs = '';
    foreach (preg_split("/\n\s*\n/", trim($htmlBody)) as $para) {
        $paragraphs .= '<p style="margin:0 0 14px">' . str_replace("\n", "<br>\n", trim($para)) . "</p>\n";
    }
    return "<!DOCTYPE html>\n<html><body style=\"font-family:Arial,Helvetica,sans-serif;font-size:15px;line-height:1.55;color:#1a1a1a\">\n"
        . $paragraphs
        . ($tracked ? '<img src="' . $pixelUrl . '" width="1" height="1" alt="" style="display:none">' : '')
        . "\n</body></html>";
}

function cloud9_build_tracked_message(array $cfg, string $id, string $to, string $subject, string $body, bool $tracked = true, ?string $messageId = null, ?string $from = null): array
{
    $from = $from ?? (string)($cfg['mailbox_user'] ?? 'hello@cloud9sites.com');
    $messageId = $messageId ?? ($id . '.' . time() . '@cloud9sites.com');
    $boundary = 'cloud9-' . bin2hex(random_bytes(12));
    $html = cloud9_tracked_html($cfg, $id, $body, $tracked);

    $headers = [
        'From: Ron Parker <' . $from . '>',
        'To: <' . $to . '>',
        'Subject: ' . (preg_match('/[^\x20-\x7E]/', $subject)
            ? '=?UTF-8?B?' . base64_encode($subject) . '?='
            : $subject),
        'Date: ' . date('r'),
        'Message-ID: <' . $messageId . '>',
        'MIME-Version: 1.0',
        'Content-Type: multipart/alternative; boundary="' . $boundary . '"',
    ];
    $message = implode("\r\n", $headers) . "\r\n\r\n"
        . '--' . $boundary . "\r\n"
        . "Content-Type: text/plain; charset=UTF-8\r\n"
        . "Content-Transfer-Encoding: quoted-printable\r\n\r\n"
        . quoted_printable_encode($body) . "\r\n"
        . '--' . $boundary . "\r\n"
        . "Content-Type: text/html; charset=UTF-8\r\n"
        . "Content-Transfer-Encoding: quoted-printable\r\n\r\n"
        . quoted_printable_encode($html) . "\r\n"
        . '--' . $boundary . "--\r\n";
    return ['message' => $message, 'message_id' => $messageId];
}
