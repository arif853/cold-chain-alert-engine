<?php
/**
 * Mock webhook receiver that VERIFIES the signature.
 *   WEBHOOK_SECRET=whsec_demo_secret_123456 FAIL_FIRST=2 php -S 127.0.0.1:9000 tools/mock-receiver.php
 * FAIL_FIRST=N answers 500 to the first N attempts of every event => demonstrates retries + same event id.
 */
$secret = getenv('WEBHOOK_SECRET') ?: 'whsec_demo_secret_123456';
$failFirst = (int) (getenv('FAIL_FIRST') ?: 0);

$body = file_get_contents('php://input');
$h = array_change_key_case(function_exists('getallheaders') ? getallheaders() : [], CASE_LOWER);
$ts = $h['x-timestamp'] ?? '';
$sig = $h['x-signature'] ?? '';
$eventId = $h['x-event-id'] ?? 'unknown';

$expected = 'sha256='.hash_hmac('sha256', $ts.'.'.$body, $secret);
$valid = hash_equals($expected, $sig) && abs(time() - (int) $ts) <= 300;

$counter = sys_get_temp_dir().'/mock-receiver-'.md5($eventId);
$attempt = (int) @file_get_contents($counter) + 1;
file_put_contents($counter, $attempt);

error_log(sprintf('[%s] event=%s attempt=%d signature=%s', date('H:i:s'), $eventId, $attempt, $valid ? 'VALID' : 'INVALID'));
error_log($body);

header('Content-Type: application/json');
if (! $valid) {
    http_response_code(401);
    echo json_encode(['error' => 'invalid signature']);
    exit;
}
if ($attempt <= $failFirst) {
    http_response_code(500);
    echo json_encode(['error' => 'simulated failure']);
    exit;
}
echo json_encode(['received' => true]);
