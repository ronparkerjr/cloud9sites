<?php
// Cloud 9 Sites /open — private dashboard: sent mail (live from hello@ mailbox)
// plus granular open/click statistics for tracked emails.
declare(strict_types=1);
require __DIR__ . '/lib.php';

header('X-Robots-Tag: noindex, nofollow, noarchive');
header('Cache-Control: no-store, private');
header('Referrer-Policy: no-referrer');

$cfg = cloud9_config();
date_default_timezone_set('America/New_York');

session_name('cloud9open');
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/open/',
    'secure' => true,
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

function h($s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}
function fmt_ts(int $ts): string
{
    return $ts > 0 ? date('M j, Y g:i A', $ts) . ' ET' : '—';
}
function page_head(string $title): void
{
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<meta name="robots" content="noindex, nofollow, noarchive">'
        . '<title>' . h($title) . '</title><style>'
        . 'body{font-family:system-ui,-apple-system,Segoe UI,Roboto,Arial,sans-serif;margin:0;background:#f2f7fb;color:#123}'
        . '.wrap{max-width:1060px;margin:0 auto;padding:24px 16px 60px}'
        . 'h1{font-size:26px;margin:0 0 4px}h2{font-size:19px;margin:28px 0 10px}'
        . '.sub{color:#567;margin:0 0 18px}'
        . '.cards{display:flex;gap:12px;flex-wrap:wrap;margin:16px 0}'
        . '.card{background:#fff;border:1px solid #d7e6f2;border-radius:12px;padding:14px 18px;min-width:130px}'
        . '.card b{display:block;font-size:26px;color:#0055e5}.card span{color:#567;font-size:13px}'
        . 'table{width:100%;border-collapse:collapse;background:#fff;border:1px solid #d7e6f2;border-radius:12px;overflow:hidden}'
        . 'th,td{text-align:left;padding:10px 12px;border-bottom:1px solid #e6eff7;font-size:14px;vertical-align:top}'
        . 'th{background:#eaf3fb;color:#345}'
        . 'a{color:#0055e5}.pill{display:inline-block;padding:1px 8px;border-radius:99px;font-size:12px;background:#e6f4ea;color:#146c2e}'
        . '.pill.grey{background:#eef1f4;color:#567}.pill.amber{background:#fdf0d5;color:#8a5a00}'
        . '.box{background:#fff;border:1px solid #d7e6f2;border-radius:12px;padding:18px}'
        . 'label{display:block;font-weight:600;margin:14px 0 5px}'
        . 'input[type=text],input[type=email],input[type=password],textarea{width:100%;box-sizing:border-box;padding:10px;border:1px solid #bcd;border-radius:8px;font:inherit}'
        . 'button{background:#0055e5;color:#fff;border:0;border-radius:8px;padding:11px 20px;font:inherit;font-weight:600;cursor:pointer}'
        . '.err{background:#fdecec;border:1px solid #f3b8b8;color:#8a1f1f;border-radius:10px;padding:12px 14px;margin:14px 0}'
        . '.ok{background:#e6f4ea;border:1px solid #a9d8b4;color:#146c2e;border-radius:10px;padding:12px 14px;margin:14px 0}'
        . 'pre{white-space:pre-wrap;background:#f7fafc;border:1px solid #e0ebf4;border-radius:10px;padding:14px;font:14px/1.55 system-ui}'
        . '.small{font-size:12.5px;color:#567}.top{display:flex;justify-content:space-between;align-items:start;gap:12px;flex-wrap:wrap}'
        . '</style></head><body><div class="wrap">';
}
function page_foot(): void
{
    echo '</div></body></html>';
}

if ($cfg === null) {
    page_head('Open — setup needed');
    echo '<h1>Cloud 9 Sites — Open</h1><div class="err">Private config not found on the server yet. '
        . 'Create the <b>cloud9-private</b> folder outside the public website folder with config.php, then reload.</div>';
    page_foot();
    exit;
}

// ---- Logout ----
if (isset($_GET['logout'])) {
    $_SESSION = [];
    session_destroy();
    header('Location: /open/');
    exit;
}

// ---- Login (with simple rate limiting) ----
$loginError = '';
if (empty($_SESSION['cloud9_auth'])) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['password'])) {
        $attempts = cloud9_read_json('login-attempts.json', []);
        $ip = cloud9_client_ip();
        $now = time();
        $attempts = array_filter(is_array($attempts) ? $attempts : [],
            fn($a) => ($a['ts'] ?? 0) > $now - 900);
        $mine = array_filter($attempts, fn($a) => ($a['ip'] ?? '') === $ip);
        if (count($mine) >= 10) {
            $loginError = 'Too many tries. Wait 15 minutes and try again.';
        } elseif (cloud9_password_ok($cfg, (string)$_POST['password'])) {
            session_regenerate_id(true);
            $_SESSION['cloud9_auth'] = true;
            $_SESSION['csrf'] = bin2hex(random_bytes(16));
            header('Location: /open/');
            exit;
        } else {
            $attempts[] = ['ip' => $ip, 'ts' => $now];
            cloud9_write_json('login-attempts.json', array_values($attempts));
            $loginError = 'That password did not match.';
        }
    }
    page_head('Open — sign in');
    echo '<h1>Cloud 9 Sites — Open</h1><p class="sub">Private sent-mail and open statistics.</p>';
    if ($loginError !== '') {
        echo '<div class="err">' . h($loginError) . '</div>';
    }
    echo '<form method="post" class="box" style="max-width:380px">'
        . '<label for="pw">Password</label>'
        . '<input id="pw" type="password" name="password" autocomplete="current-password" required autofocus>'
        . '<p><button type="submit">Open</button></p></form>';
    page_foot();
    exit;
}

if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(16));
}
$csrf = (string)$_SESSION['csrf'];
$notice = (string)($_SESSION['notice'] ?? '');
unset($_SESSION['notice']);
$error = '';

// Anyone signed in here is Ron, so exempt this connection's IP from the
// open/click stats automatically. Stored privately on the server; this
// also covers a changed home/mobile IP the next time he signs in.
$myIp = cloud9_client_ip();
$myIpExempt = cloud9_exempt_ip($myIp);

// ---- Create / replace the Muse API connection key ----
$newApiKey = (string)($_SESSION['new_api_key'] ?? '');
unset($_SESSION['new_api_key']);
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'create_api_key') {
    if (!hash_equals($csrf, (string)($_POST['csrf'] ?? ''))) {
        $error = 'Form expired. Reload and try again.';
    } else {
        $created = cloud9_api_token_create();
        if ($created === null) {
            $error = 'Could not create the connection key on the server.';
        } else {
            // Shown once on the next page load, then removed from the session.
            // Only its hash is stored on the server.
            $_SESSION['new_api_key'] = $created;
            $_SESSION['notice'] = 'New Muse connection key created. Copy it below and paste it into the secure card in your Muse chat — it is shown only once, and any older key no longer works.';
            header('Location: /open/', true, 303);
            exit;
        }
    }
}

// ---- Send a tracked email ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'send') {
    if (!hash_equals($csrf, (string)($_POST['csrf'] ?? ''))) {
        $error = 'Form expired. Reload and try again.';
    } else {
        $to = trim((string)($_POST['to'] ?? ''));
        $subject = trim((string)($_POST['subject'] ?? ''));
        $body = trim((string)($_POST['body'] ?? ''));
        if (!filter_var($to, FILTER_VALIDATE_EMAIL) || $subject === '' || $body === '') {
            $error = 'Recipient, subject and message are all required.';
        } else {
            $id = bin2hex(random_bytes(8));
            $built = cloud9_build_tracked_message($cfg, $id, $to, $subject, $body);
            $sent = cloud9_smtp_send($cfg, $to, $subject, $built['message']);
            if (!$sent['ok']) {
                $error = $sent['error'];
            } else {
                // Save an UNTRACKED copy to the Sent folder (same Message-ID,
                // direct links, no pixel) so Ron opening his own copy never
                // counts as a recipient open/click, even via Gmail's proxy.
                $sentCopy = cloud9_build_tracked_message($cfg, $id, $to, $subject, $body, false, $built['message_id']);
                $savedToSent = false;
                $imap = cloud9_imap($cfg);
                if ($imap !== null) {
                    $savedToSent = $imap->append(cloud9_sent_folder($imap, $cfg), $sentCopy['message']);
                    $imap->close();
                }
                $registry = cloud9_registry();
                $registry[] = [
                    'id' => $id,
                    'from' => 'hello@cloud9sites.com',
                    'to' => $to,
                    'subject' => $subject,
                    'body' => $body,
                    'channel' => 'hello',
                    'status' => 'sent',
                    'sent_at' => time(),
                    'message_id' => $built['message_id'],
                    'saved_to_sent' => $savedToSent,
                ];
                cloud9_save_registry($registry);
                $_SESSION['notice'] = 'Tracked email sent to ' . $to . '.'
                    . ($savedToSent ? ' A copy is in the hello@ Sent folder.'
                                     : ' Warning: the copy could not be saved to the Sent folder.');
                // Redirect after POST so reloading the dashboard can never
                // resubmit the send form and duplicate the email.
                header('Location: /open/', true, 303);
                exit;
            }
        }
    }
}

$registry = cloud9_registry();
$events = cloud9_events();
$byEmail = [];
foreach ($events as $ev) {
    $byEmail[$ev['email_id'] ?? ''][] = $ev;
}
$statsFor = function (string $id) use ($byEmail): array {
    $opens = [];
    $clicks = [];
    foreach ($byEmail[$id] ?? [] as $ev) {
        if (($ev['type'] ?? '') === 'open') {
            $opens[] = $ev;
        } elseif (($ev['type'] ?? '') === 'click') {
            $clicks[] = $ev;
        }
    }
    usort($opens, fn($a, $b) => ($a['ts'] ?? 0) <=> ($b['ts'] ?? 0));
    usort($clicks, fn($a, $b) => ($a['ts'] ?? 0) <=> ($b['ts'] ?? 0));
    $realOpens = array_filter($opens, fn($o) => empty($o['machine']) && !cloud9_machine_open((string)($o['ua'] ?? ''), (string)($o['ip'] ?? '')));
    return [
        'opens' => $opens,
        'clicks' => $clicks,
        'open_count' => count($opens),
        'real_open_count' => count($realOpens),
        'first_open' => $opens[0]['ts'] ?? 0,
        'last_open' => $opens ? $opens[count($opens) - 1]['ts'] : 0,
        'unique_ips' => count(array_unique(array_column($opens, 'ip'))),
    ];
};

// ---- Detail view ----
$detailId = (string)($_GET['id'] ?? '');
if ($detailId !== '') {
    $row = null;
    foreach ($registry as $r) {
        if (($r['id'] ?? '') === $detailId) {
            $row = $r;
            break;
        }
    }
    page_head('Open — email detail');
    echo '<p><a href="/open/">&larr; All sent email</a></p>';
    if ($row === null) {
        echo '<div class="err">That tracked email was not found.</div>';
        page_foot();
        exit;
    }
    $st = $statsFor($detailId);
    $rowFrom = (string)($row['from'] ?? 'hello@cloud9sites.com');
    $rowPending = (($row['status'] ?? 'sent') === 'pending');
    echo '<h1>' . h($row['subject']) . '</h1>'
        . '<p class="sub">From ' . h($rowFrom) . ' · To ' . h($row['to']) . ' · '
        . ($rowPending
            ? 'Prepared ' . h(fmt_ts((int)($row['registered_at'] ?? 0))) . ' — not confirmed sent yet'
            : 'Sent ' . h(fmt_ts((int)$row['sent_at'])))
        . '</p>'
        . '<div class="cards">'
        . '<div class="card"><b>' . $st['open_count'] . '</b><span>opens (' . $st['real_open_count'] . ' likely human)</span></div>'
        . '<div class="card"><b>' . count($st['clicks']) . '</b><span>link clicks</span></div>'
        . '<div class="card"><b>' . $st['unique_ips'] . '</b><span>unique IPs</span></div>'
        . '</div>'
        . '<p><b>First open:</b> ' . h(fmt_ts((int)$st['first_open']))
        . ' &nbsp; <b>Last open:</b> ' . h(fmt_ts((int)$st['last_open'])) . '</p>';

    echo '<h2>Open activity (' . $st['open_count'] . ' ' . ($st['open_count'] === 1 ? 'entry' : 'entries') . ' — one per open)</h2>';
    if (!$st['opens']) {
        echo '<p class="small">No opens recorded yet. Note: some mail apps block or pre-load tracking images, so opens are directional — clicks and replies are the reliable signals.</p>';
    } else {
        echo '<table><tr><th>#</th><th>When</th><th>IP address</th><th>Device</th><th>Type</th></tr>';
        $openNo = $st['open_count'];
        foreach (array_reverse($st['opens']) as $o) {
            echo '<tr><td>' . $openNo-- . '</td><td>' . h(fmt_ts((int)($o['ts'] ?? 0))) . '</td><td>' . h($o['ip'] ?? '')
                . '</td><td>' . h(cloud9_device_label((string)($o['ua'] ?? '')))
                . '<div class="small">' . h($o['ua'] ?? '') . '</div></td><td>'
                . ((!empty($o['machine']) || cloud9_machine_open((string)($o['ua'] ?? ''), (string)($o['ip'] ?? ''))) ? '<span class="pill amber">possible machine</span>'
                                          : '<span class="pill">likely human</span>')
                . '</td></tr>';
        }
        echo '</table>';
    }

    echo '<h2>Link clicks (' . count($st['clicks']) . ' ' . (count($st['clicks']) === 1 ? 'entry' : 'entries') . ' — one per click)</h2>';
    if (!$st['clicks']) {
        echo '<p class="small">No link clicks recorded yet.</p>';
    } else {
        echo '<table><tr><th>#</th><th>When</th><th>Link</th><th>IP address</th><th>Device</th></tr>';
        $clickNo = count($st['clicks']);
        foreach (array_reverse($st['clicks']) as $c) {
            echo '<tr><td>' . $clickNo-- . '</td><td>' . h(fmt_ts((int)($c['ts'] ?? 0))) . '</td><td>' . h($c['url'] ?? '')
                . '</td><td>' . h($c['ip'] ?? '') . '</td><td>'
                . h(cloud9_device_label((string)($c['ua'] ?? ''))) . '</td></tr>';
        }
        echo '</table>';
    }

    // Replies from this recipient after the send time.
    $replies = array_filter(cloud9_inbox_headers($cfg), function ($m) use ($row) {
        return stripos((string)($m['from'] ?? ''), (string)$row['to']) !== false
            && (int)($m['ts'] ?? 0) >= (int)$row['sent_at'] - 300;
    });
    echo '<h2>Replies</h2>';
    if (($row['channel'] ?? 'hello') === 'gmail') {
        echo '<p class="small">Replies to this email go to ' . h($rowFrom) . ' in Gmail, so they are not checked here.</p>';
    } elseif (!$replies) {
        echo '<p class="small">No reply from this recipient in the hello@ inbox yet.</p>';
    } else {
        echo '<table><tr><th>When</th><th>From</th><th>Subject</th></tr>';
        foreach ($replies as $m) {
            echo '<tr><td>' . h(fmt_ts((int)($m['ts'] ?? 0))) . '</td><td>' . h($m['from'])
                . '</td><td>' . h($m['subject']) . '</td></tr>';
        }
        echo '</table>';
    }

    echo '<h2>Message sent</h2><pre>' . h($row['body']) . '</pre>';
    page_foot();
    exit;
}

// ---- Main dashboard ----
$sent = cloud9_sent_messages($cfg, isset($_GET['refresh']));
$registryByMessageId = [];
foreach ($registry as $r) {
    if (!empty($r['message_id'])) {
        $registryByMessageId[$r['message_id']] = $r;
    }
}
$totalOpens = 0;
$totalClicks = 0;
foreach ($registry as $r) {
    $st = $statsFor((string)$r['id']);
    $totalOpens += $st['open_count'];
    $totalClicks += count($st['clicks']);
}

page_head('Open — Cloud 9 Sites');
echo '<div class="top"><div><h1>Cloud 9 Sites — Open</h1>'
    . '<p class="sub">Sent mail from hello@cloud9sites.com (live from the mailbox) plus tracked sends from trycloud9sites@gmail.com, with open and click statistics.'
    . ($myIpExempt ? '<br>Your current IP (' . h($myIp) . ') is exempt — your own opens and clicks are not counted.' : '')
    . '</p></div>'
    . '<div><a href="/open/?refresh=1">Refresh mailbox</a> · <a href="/open/?logout=1">Sign out</a></div></div>';
if ($notice !== '') {
    echo '<div class="ok">' . h($notice) . '</div>';
}
if ($error !== '') {
    echo '<div class="err">' . h($error) . '</div>';
}
if ($newApiKey !== '') {
    echo '<div class="box" style="border-color:#0055e5;margin:14px 0">'
        . '<b>Your new Muse connection key — shown only once</b>'
        . '<p class="small">Copy it and paste it into the secure card in your Muse chat. '
        . 'Do not paste it into a normal chat message, email, or anywhere else. '
        . 'If you lose it, create a new one below (the old one stops working).</p>'
        . '<input type="text" readonly value="' . h($newApiKey) . '" onclick="this.select()" '
        . 'style="width:100%;box-sizing:border-box;padding:10px;border:1px solid #bcd;border-radius:8px;font:14px monospace">'
        . '</div>';
}
if (($sent['error'] ?? '') !== '') {
    echo '<div class="err">' . h($sent['error']) . ' Showing the last saved list, if any.</div>';
}
echo '<div class="cards">'
    . '<div class="card"><b>' . count($sent['rows']) . '</b><span>sent (mailbox)</span></div>'
    . '<div class="card"><b>' . count($registry) . '</b><span>tracked emails</span></div>'
    . '<div class="card"><b>' . $totalOpens . '</b><span>total opens</span></div>'
    . '<div class="card"><b>' . $totalClicks . '</b><span>total clicks</span></div>'
    . '</div>';

// Recent activity: one entry per open/click event, newest first.
$registryById = [];
foreach ($registry as $r) {
    $registryById[(string)$r['id']] = $r;
}
$activity = array_values(array_filter($events, fn($ev) => in_array($ev['type'] ?? '', ['open', 'click'], true)));
usort($activity, fn($a, $b) => ($b['ts'] ?? 0) <=> ($a['ts'] ?? 0));
echo '<h2>Recent activity (' . count($activity) . ' ' . (count($activity) === 1 ? 'entry' : 'entries') . ' — one per open or click)</h2>';
if (!$activity) {
    echo '<p class="small">No opens or clicks recorded yet.</p>';
} else {
    echo '<table><tr><th>When</th><th>Event</th><th>Email</th><th>Device</th></tr>';
    foreach (array_slice($activity, 0, 50) as $ev) {
        $r = $registryById[(string)($ev['email_id'] ?? '')] ?? null;
        $label = ($ev['type'] ?? '') === 'click' ? 'Link click' : ((!empty($ev['machine']) || cloud9_machine_open((string)($ev['ua'] ?? ''), (string)($ev['ip'] ?? ''))) ? 'Open (possible machine)' : 'Open (likely human)');
        echo '<tr><td>' . h(fmt_ts((int)($ev['ts'] ?? 0))) . '</td><td>' . h($label) . '</td><td>'
            . ($r ? '<a href="/open/?id=' . h($r['id']) . '">' . h($r['subject']) . '</a><div class="small">to ' . h($r['to']) . '</div>' : '—')
            . '</td><td>' . h(cloud9_device_label((string)($ev['ua'] ?? ''))) . '</td></tr>';
    }
    echo '</table>';
}

echo '<h2>Sent email</h2>';
if (!$sent['rows'] && !$registry) {
    echo '<p class="small">Nothing sent yet.</p>';
} else {
    echo '<table><tr><th>Sent</th><th>From</th><th>To</th><th>Subject</th><th>Opens</th><th>Clicks</th><th>Last activity</th></tr>';
    // One combined list, newest first: hello@ mailbox rows plus tracked
    // registry rows that are not in that mailbox (Gmail sends, pending).
    $listRows = [];
    $shown = [];
    foreach ($sent['rows'] as $row) {
        $tracked = $registryByMessageId[$row['message_id']] ?? null;
        if ($tracked) {
            $shown[$tracked['id']] = true;
        }
        $listRows[] = [
            'ts' => (int)$row['ts'],
            'from' => 'hello@cloud9sites.com',
            'to' => $row['to'],
            'subject' => $row['subject'],
            'tracked' => $tracked,
        ];
    }
    foreach ($registry as $r) {
        if (isset($shown[$r['id']])) {
            continue;
        }
        $listRows[] = [
            'ts' => (int)($r['sent_at'] ?? 0) > 0 ? (int)$r['sent_at'] : (int)($r['registered_at'] ?? 0),
            'from' => (string)($r['from'] ?? 'hello@cloud9sites.com'),
            'to' => $r['to'],
            'subject' => $r['subject'],
            'tracked' => $r,
        ];
    }
    usort($listRows, fn($a, $b) => $b['ts'] <=> $a['ts']);
    foreach ($listRows as $row) {
        $tracked = $row['tracked'];
        if ($tracked) {
            $st = $statsFor((string)$tracked['id']);
            $last = max((int)$st['last_open'],
                $st['clicks'] ? (int)$st['clicks'][count($st['clicks']) - 1]['ts'] : 0);
            $pending = (($tracked['status'] ?? 'sent') === 'pending');
            echo '<tr><td>' . h(fmt_ts((int)$row['ts'])) . '</td><td>' . h($row['from'])
                . '</td><td>' . h($row['to'])
                . '</td><td><a href="/open/?id=' . h($tracked['id']) . '">' . h($row['subject']) . '</a> '
                . ($pending ? '<span class="pill amber">prepared — not confirmed sent</span>'
                            : '<span class="pill">tracked</span>')
                . '</td><td>' . $st['open_count']
                . ' <span class="small">(' . $st['real_open_count'] . ' human)</span></td><td>'
                . count($st['clicks']) . '</td><td>' . h(fmt_ts($last)) . '</td></tr>';
        } else {
            echo '<tr><td>' . h(fmt_ts((int)$row['ts'])) . '</td><td>' . h($row['from'])
                . '</td><td>' . h($row['to'])
                . '</td><td>' . h($row['subject']) . ' <span class="pill grey">not tracked</span></td>'
                . '<td>—</td><td>—</td><td>—</td></tr>';
        }
    }
    echo '</table>';
    echo '<p class="small">Opens are directional: Apple Mail may pre-load the tracking image (possible machine opens are labelled), '
        . 'Gmail proxies images, and blocked images record no open. Clicks and replies are the reliable signals.</p>';
}

echo '<h2>Send a tracked email</h2>'
    . '<form method="post" class="box">'
    . '<input type="hidden" name="action" value="send">'
    . '<input type="hidden" name="csrf" value="' . h($csrf) . '">'
    . '<label for="to">To</label><input id="to" type="email" name="to" required>'
    . '<label for="subject">Subject</label><input id="subject" type="text" name="subject" required>'
    . '<label for="body">Message</label><textarea id="body" name="body" rows="16" required></textarea>'
    . '<p class="small">Sent from hello@cloud9sites.com with open and link-click tracking. '
    . 'Links in the message are tracked automatically; a copy is saved to the Sent folder. '
    . 'For a tracked send from trycloud9sites@gmail.com, ask Muse to send it — Muse registers it here first, then sends it through Gmail.</p>'
    . '<button type="submit">Send tracked email</button></form>';

$apiKeyRecord = cloud9_api_token_record();
echo '<h2>Muse connection for Gmail tracking</h2>'
    . '<div class="box">'
    . '<p class="small" style="margin-top:0">This key lets Muse register tracked emails sent from '
    . 'trycloud9sites@gmail.com so they appear above with open and click statistics. '
    . ($apiKeyRecord
        ? 'A key was created ' . h(fmt_ts((int)($apiKeyRecord['created_at'] ?? 0))) . '. Creating a new one replaces it — Muse will need the new key saved again.'
        : 'No key has been created yet.')
    . '</p>'
    . '<form method="post">'
    . '<input type="hidden" name="action" value="create_api_key">'
    . '<input type="hidden" name="csrf" value="' . h($csrf) . '">'
    . '<button type="submit">' . ($apiKeyRecord ? 'Create a replacement key' : 'Create connection key') . '</button>'
    . '</form></div>';
page_foot();
