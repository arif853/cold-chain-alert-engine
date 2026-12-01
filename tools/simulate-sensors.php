<?php
/**
 * Sensor simulator.
 *   Backfill demo (alerts fire immediately because evaluation uses reading timestamps):
 *     php tools/simulate-sensors.php --key=ccs_xxx --sensors=fridge-01 --backfill=40 --spike=10:25
 *   Live mode:
 *     php tools/simulate-sensors.php --key=ccs_xxx --sensors=fridge-01 --live --interval=10 [--breach]
 */
$o = getopt('', ['url::', 'key:', 'sensors:', 'backfill::', 'spike::', 'live', 'interval::', 'breach']);
$url = rtrim($o['url'] ?? 'http://127.0.0.1:8000', '/').'/api/readings';
$key = $o['key'] ?? exit("--key is required\n");
$sensors = explode(',', $o['sensors'] ?? 'fridge-01');

function send(string $url, string $key, string $sensor, float $value, int $ts): int
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 5,
        CURLOPT_HTTPHEADER => ["Authorization: Bearer $key", 'Content-Type: application/json', 'Accept: application/json'],
        CURLOPT_POSTFIELDS => json_encode(['sensor_id' => $sensor, 'value' => round($value, 1), 'timestamp' => gmdate('Y-m-d\TH:i:s\Z', $ts)]),
    ]);
    curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);

    return $code;
}

if (isset($o['live'])) {
    $interval = (int) ($o['interval'] ?? 10);
    while (true) {
        foreach ($sensors as $s) {
            $v = isset($o['breach']) ? 9.5 + mt_rand(0, 9) / 10 : 4 + mt_rand(0, 20) / 10;
            echo gmdate('H:i:s')." $s $v => ".send($url, $key, $s, $v, time())."\n";
        }
        sleep($interval);
    }
}

$minutes = (int) ($o['backfill'] ?? 40);
[$from, $to] = array_map('intval', explode(':', $o['spike'] ?? '10:25'));
for ($m = $minutes; $m >= 0; $m--) {
    foreach ($sensors as $s) {
        $inSpike = ($minutes - $m) >= $from && ($minutes - $m) <= $to;
        $v = $inSpike ? 9 + mt_rand(0, 15) / 10 : 4 + mt_rand(0, 20) / 10;
        $code = send($url, $key, $s, $v, time() - $m * 60);
        echo sprintf("T-%02dm %s %.1f => %d%s\n", $m, $s, $v, $code, $inSpike ? '  (spike)' : '');
    }
}
