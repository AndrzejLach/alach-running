<?php
/**
 * The shared score board of Gnome Runner. It needs only PHP 7.4 or newer and a folder it may write to: the scores are kept
 * in scores-data.php next to it. To take a run off the board, delete it from "runs" in that file.
 *
 * GET gives the best runs. POST takes JSON: {"do": "begin"} gives a ticket for a run that starts now, and
 * {"do": "save", "ticket", "name", "time", "coins", "enemies"} puts the finished run on the board.
 * A browser can always be made to lie. The ticket and the limits only keep out what nobody could have played.
 */
const FILE = __DIR__ . '/scores-data.php';
const GUARD = "<?php http_response_code(404); exit; ?>\n"; // Whoever opens the file in a browser sees nothing.
const POINTS = ['time' => 1, 'coins' => 1, 'enemies' => 5]; // As in scripts/runner_rules.gd.
const ORDERS = ['score', 'time', 'coins', 'enemies'];
const SHOWN = 10;
const KEPT = 100; // For each order.
const NAME_LENGTH = 14;
const LONGEST = 4 * 3600; // Seconds.
const MOST_A_MINUTE = 60; // Runs saved by all players together.

function answer(array $data, int $status = 200): void {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

/** Changes the stored data while nobody else can. $change gets it by reference. */
function change(callable $change) {
    $lock = @fopen(FILE . '.lock', 'c');
    if (!$lock || !flock($lock, LOCK_EX)) answer(['error' => 'storage'], 500);
    $data = read();
    $before = $data;
    $result = $change($data);
    if ($data !== $before) {
        $text = GUARD . json_encode($data, JSON_UNESCAPED_UNICODE);
        if (@file_put_contents(FILE . '.new', $text) !== strlen($text) || !rename(FILE . '.new', FILE)) answer(['error' => 'storage'], 500);
    }
    flock($lock, LOCK_UN);
    return $result;
}

function read(): array {
    $empty = ['secret' => '', 'used' => [], 'runs' => []];
    if (!is_file(FILE)) return $empty;
    $data = json_decode(substr((string) file_get_contents(FILE), strlen(GUARD)), true);
    if (!is_array($data)) answer(['error' => 'storage'], 500); // Never write over something that cannot be read.
    return $data + $empty;
}

/** The best runs in one order. Each name is there once. */
function best(array $runs, string $order, int $count): array {
    usort($runs, fn($a, $b) => [$b[$order], $b['score'], $a['at']] <=> [$a[$order], $a['score'], $b['at']]);
    $names = [];
    $best = [];
    foreach ($runs as $run) {
        $name = key_of($run['name']);
        if (isset($names[$name])) continue;
        $names[$name] = true;
        $best[] = $run;
        if (count($best) === $count) break;
    }
    return $best;
}

function key_of(string $name): string {
    return function_exists('mb_strtolower') ? mb_strtolower($name, 'UTF-8') : strtolower($name);
}

function boards(array $runs): array {
    $boards = [];
    foreach (ORDERS as $order) {
        $boards[$order] = array_map(fn($run) => ['id' => $run['id'], 'name' => $run['name'], 'score' => $run['score'],
            'time' => $run['time'], 'coins' => $run['coins'], 'enemies' => $run['enemies']], best($runs, $order, SHOWN));
    }
    return $boards;
}

function clean_name($name): string {
    $name = is_string($name) && preg_match('//u', $name) ? $name : '';
    $name = trim(preg_replace(['/[\p{C}\p{Z}\s]+/u', '/\p{M}{3,}/u'], [' ', ''], $name));
    preg_match('/^.{0,' . NAME_LENGTH . '}/u', $name, $start);
    return trim($start[0]) ?: 'Gnome';
}

/** Only whole numbers from 0 to $most. */
function number(array $sent, string $key, int $most): int {
    $value = $sent[$key] ?? null;
    if (!is_int($value) || $value < 0 || $value > $most) answer(['error' => 'run'], 400);
    return $value;
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($method === 'GET') answer(['boards' => boards(read()['runs'])]);
if ($method !== 'POST') answer(['error' => 'method'], 405);

// Only the game's own page may write. Others would have to ask the browser first, because of the JSON.
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if ($origin !== '' && parse_url($origin, PHP_URL_HOST) !== explode(':', $_SERVER['HTTP_HOST'] ?? '')[0]) answer(['error' => 'origin'], 403);
if (strpos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== 0) answer(['error' => 'type'], 415);
$sent = json_decode((string) file_get_contents('php://input', false, null, 0, 2000), true);
if (!is_array($sent)) answer(['error' => 'json'], 400);
$now = time();

$secret = read()['secret'] ?: change(function (array &$data) {
    return $data['secret'] = $data['secret'] ?: bin2hex(random_bytes(32));
});
$sign = fn(string $id, string $begun) => hash_hmac('sha256', "$id.$begun", $secret);

if (($sent['do'] ?? '') === 'begin') {
    $id = bin2hex(random_bytes(8));
    answer(['ticket' => "$id.$now." . $sign($id, (string) $now)]);
}
if (($sent['do'] ?? '') !== 'save') answer(['error' => 'do'], 400);

$parts = explode('.', is_string($sent['ticket'] ?? null) ? $sent['ticket'] : '');
if (count($parts) !== 3 || !hash_equals($sign($parts[0], $parts[1]), $parts[2])) answer(['error' => 'ticket'], 400);
[$id, $begun] = $parts;
$passed = $now - (int) $begun;
$time = number($sent, 'time', LONGEST);
// The bot, which misses nothing, gets about 0.75 coins and 0.2 enemies a second.
$coins = number($sent, 'coins', 30 + 3 * $time);
$enemies = number($sent, 'enemies', 10 + $time);
if ($time > $passed + 10 || $passed > 2 * 86400) answer(['error' => 'time'], 400); // The ticket can arrive a little after the start.

$run = ['id' => substr(hash('sha256', $id), 0, 12), 'name' => clean_name($sent['name'] ?? ''),
    'score' => $time * POINTS['time'] + $coins * POINTS['coins'] + $enemies * POINTS['enemies'],
    'time' => $time, 'coins' => $coins, 'enemies' => $enemies, 'at' => $now];
$runs = change(function (array &$data) use ($run, $now) {
    $data['used'] = array_filter($data['used'], fn($at) => $at > $now - 3 * 86400);
    if (isset($data['used'][$run['id']])) return $data['runs']; // Sent twice: the first one counts.
    if (count(array_filter($data['used'], fn($at) => $at > $now - 60)) >= MOST_A_MINUTE) answer(['error' => 'busy'], 429);
    $data['used'][$run['id']] = $now;
    $data['runs'][] = $run;
    $kept = [];
    foreach (ORDERS as $order) {
        foreach (best($data['runs'], $order, KEPT) as $good) $kept[$good['id']] = $good;
    }
    return $data['runs'] = array_values($kept);
});
answer(['id' => $run['id'], 'boards' => boards($runs)]);
