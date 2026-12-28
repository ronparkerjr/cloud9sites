<?php
// Click tracker. Logs the click, redirects to the real link.
declare(strict_types=1);
require __DIR__ . '/lib.php';

$cfg = cloud9_config();
$id = (string)($_GET['e'] ?? '');
$url = cloud9_b64url_decode((string)($_GET['u'] ?? ''));
$sig = (string)($_GET['s'] ?? '');

if ($cfg === null || !preg_match('/^[a-f0-9]{16}$/', $id)
    || !preg_match('#^https?://#i', $url)
    || !hash_equals(cloud9_sign($cfg, 'click:' . $id . ':' . $url), $sig)) {
    http_response_code(404);
    header('X-Robots-Tag: noindex, nofollow');
    echo 'Not found.';
    exit;
}
$ua = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
if (!cloud9_is_excluded_ip(cloud9_client_ip())) {
    cloud9_append_event([
    'type' => 'click',
    'email_id' => $id,
    'ts' => time(),
    'ip' => cloud9_client_ip(),
    'ua' => substr($ua, 0, 300),
    'url' => $url,
        'machine' => cloud9_machine_open($ua, cloud9_client_ip()),
    ]);
}
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');
header('Location: ' . $url, true, 302);
