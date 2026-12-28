<?php
// Open-tracking pixel. Logs the open, returns a 1x1 transparent GIF.
declare(strict_types=1);
require __DIR__ . '/lib.php';

$cfg = cloud9_config();
$id = (string)($_GET['e'] ?? '');
$sig = (string)($_GET['s'] ?? '');
if ($cfg !== null && preg_match('/^[a-f0-9]{16}$/', $id)
    && hash_equals(cloud9_sign($cfg, 'pixel:' . $id), $sig)
    && !cloud9_is_excluded_ip(cloud9_client_ip())) {
    $ua = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
    cloud9_append_event([
        'type' => 'open',
        'email_id' => $id,
        'ts' => time(),
        'ip' => cloud9_client_ip(),
        'ua' => substr($ua, 0, 300),
        'machine' => cloud9_machine_open($ua, cloud9_client_ip()),
    ]);
}
header('Content-Type: image/gif');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('X-Robots-Tag: noindex, nofollow');
echo base64_decode('R0lGODlhAQABAJAAAP8AAAAAACH5BAUQAAAALAAAAAABAAEAAAICBAEAOw==');
