<?php
// Cloud 9 Sites /open API — lets Muse register a tracked email that will be
// sent from Gmail (trycloud9sites@gmail.com), so it shows on the /open
// dashboard with open/click statistics just like hello@ sends.
//
// Auth: Authorization: Bearer <key>. The key is created in the dashboard
// (shown once) and saved by Ron into Muse's Secure Vault. Only its hash
// is stored on this server, in the private folder.
//
// Actions (POST JSON):
//   {"action":"status"}
//   {"action":"register","from":"trycloud9sites@gmail.com","to":"...",
//    "subject":"...","body":"plain text, links as plain URLs"}
//     -> registers a PENDING tracked email and returns its id plus the
//        tracked HTML to send. Nothing is sent by this endpoint.
//   {"action":"confirm","id":"...","gmail_message_id":"..."}
//     -> marks a pending email as sent (call after Gmail accepts it).
//   {"action":"cancel","id":"..."}
//     -> removes a pending email that was never sent.
declare(strict_types=1);
require __DIR__ . '/lib.php';

header('Content-Type: application/json');
header('Cache-Control: no-store, private');
header('X-Robots-Tag: noindex, nofollow, noarchive');
header('Referrer-Policy: no-referrer');

function api_reply(int $status, array $data): void
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_SLASHES);
    exit;
}

$cfg = cloud9_config();
if ($cfg === null) {
    api_reply(503, ['ok' => false, 'error' => 'Private config not found on the server.']);
}
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    api_reply(405, ['ok' => false, 'error' => 'POST only.']);
}

// Simple rate limit on failed auth, per IP (same spirit as dashboard login).
$ip = cloud9_client_ip();
$now = time();
$attempts = cloud9_read_json('api-attempts.json', []);
$attempts = array_values(array_filter(is_array($attempts) ? $attempts : [],
    fn($a) => is_array($a) && (int)($a['ts'] ?? 0) > $now - 900));
$mine = array_filter($attempts, fn($a) => (string)($a['ip'] ?? '') === $ip);
if (count($mine) >= 20) {
    api_reply(429, ['ok' => false, 'error' => 'Too many failed tries. Wait 15 minutes.']);
}

// Some Apache/PHP setups strip the Authorization header; check the usual
// fallbacks too (.htaccess also passes it through as an env variable).
$auth = (string)($_SERVER['HTTP_AUTHORIZATION']
    ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
if ($auth === '' && function_exists('getallheaders')) {
    foreach ((array)getallheaders() as $name => $value) {
        if (strtolower((string)$name) === 'authorization') {
            $auth = (string)$value;
            break;
        }
    }
}
$token = '';
if (preg_match('/^Bearer\s+(.+)$/i', $auth, $m)) {
    $token = trim($m[1]);
}
if (!cloud9_api_token_ok($token)) {
    $attempts[] = ['ip' => $ip, 'ts' => $now];
    cloud9_write_json('api-attempts.json', $attempts);
    api_reply(401, ['ok' => false, 'error' => 'Missing or wrong connection key. Create one in the /open dashboard and save it in Muse.']);
}

$input = json_decode((string)file_get_contents('php://input'), true);
if (!is_array($input)) {
    api_reply(400, ['ok' => false, 'error' => 'Send a JSON body.']);
}
$action = (string)($input['action'] ?? '');

if ($action === 'status') {
    $record = cloud9_api_token_record();
    api_reply(200, [
        'ok' => true,
        'key_created_at' => (int)($record['created_at'] ?? 0),
        'tracked_emails' => count(cloud9_registry()),
    ]);
}

if ($action === 'register') {
    $from = strtolower(trim((string)($input['from'] ?? 'trycloud9sites@gmail.com')));
    $to = trim((string)($input['to'] ?? ''));
    $subject = trim((string)($input['subject'] ?? ''));
    $body = trim((string)($input['body'] ?? ''));
    // Only Ron's own sending addresses may be registered.
    $allowedFrom = ['trycloud9sites@gmail.com', 'hello@cloud9sites.com'];
    if (!in_array($from, $allowedFrom, true)) {
        api_reply(400, ['ok' => false, 'error' => 'From must be trycloud9sites@gmail.com or hello@cloud9sites.com.']);
    }
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
        api_reply(400, ['ok' => false, 'error' => 'A valid recipient email is required.']);
    }
    if ($subject === '' || strlen($subject) > 300) {
        api_reply(400, ['ok' => false, 'error' => 'Subject is required (300 characters max).']);
    }
    if ($body === '' || strlen($body) > 30000) {
        api_reply(400, ['ok' => false, 'error' => 'Message body is required (30,000 characters max).']);
    }
    $id = bin2hex(random_bytes(8));
    $registry = cloud9_registry();
    $registry[] = [
        'id' => $id,
        'from' => $from,
        'to' => $to,
        'subject' => $subject,
        'body' => $body,
        'channel' => 'gmail',
        'status' => 'pending',
        'sent_at' => 0,
        'registered_at' => $now,
        'message_id' => '',
        'saved_to_sent' => false,
    ];
    if (!cloud9_save_registry($registry)) {
        api_reply(500, ['ok' => false, 'error' => 'Could not save the tracked email on the server.']);
    }
    api_reply(200, [
        'ok' => true,
        'id' => $id,
        'from' => $from,
        'to' => $to,
        'subject' => $subject,
        'html' => cloud9_tracked_html($cfg, $id, $body, true),
        'text' => $body,
        'note' => 'Send this HTML from ' . $from . ' via Gmail, then call confirm with this id. If the send is declined or fails, call cancel.',
    ]);
}

if ($action === 'confirm' || $action === 'cancel') {
    $id = (string)($input['id'] ?? '');
    if (!preg_match('/^[a-f0-9]{16}$/', $id)) {
        api_reply(400, ['ok' => false, 'error' => 'A valid tracked-email id is required.']);
    }
    $registry = cloud9_registry();
    $found = null;
    foreach ($registry as $i => $row) {
        if ((string)($row['id'] ?? '') === $id) {
            $found = $i;
            break;
        }
    }
    if ($found === null) {
        api_reply(404, ['ok' => false, 'error' => 'That tracked email was not found.']);
    }
    if ($action === 'cancel') {
        if (($registry[$found]['status'] ?? 'sent') === 'sent'
            && (int)($registry[$found]['sent_at'] ?? 0) > 0) {
            api_reply(409, ['ok' => false, 'error' => 'That email is already marked sent, so it cannot be cancelled.']);
        }
        array_splice($registry, $found, 1);
        if (!cloud9_save_registry($registry)) {
            api_reply(500, ['ok' => false, 'error' => 'Could not update the tracked-email list.']);
        }
        api_reply(200, ['ok' => true, 'id' => $id, 'status' => 'cancelled']);
    }
    // confirm
    $registry[$found]['status'] = 'sent';
    if ((int)($registry[$found]['sent_at'] ?? 0) === 0) {
        $registry[$found]['sent_at'] = $now;
    }
    $gmailId = trim((string)($input['gmail_message_id'] ?? ''));
    if ($gmailId !== '' && strlen($gmailId) <= 200) {
        $registry[$found]['gmail_message_id'] = $gmailId;
    }
    if (!cloud9_save_registry($registry)) {
        api_reply(500, ['ok' => false, 'error' => 'Could not update the tracked-email list.']);
    }
    api_reply(200, [
        'ok' => true,
        'id' => $id,
        'status' => 'sent',
        'sent_at' => (int)$registry[$found]['sent_at'],
        'dashboard_url' => 'https://cloud9sites.com/open/?id=' . $id,
    ]);
}

api_reply(400, ['ok' => false, 'error' => 'Unknown action. Use status, register, confirm or cancel.']);
