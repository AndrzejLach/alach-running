<?php
/**
 * The shared score board of The Great Gnomescape. It needs only PHP and a folder it may write to: the scores are kept in
 * scores-data.php next to it. To take a run off the board, delete it from "runs" in that file.
 * Written without newer syntax or functions on purpose: the server runs an old PHP. It works from 5.2 to 8.
 *
 * GET gives the best runs. POST takes JSON: {"do": "begin"} gives a ticket for a run that starts now, and
 * {"do": "save", "ticket", "name", "time", "coins", "enemies"} puts the finished run on the board.
 * A browser can always be made to lie. The ticket and the limits only keep out what nobody could have played.
 */
ini_set('display_errors', '0'); // Nothing may stand before the JSON.
define('DATA_FILE', dirname(__FILE__) . '/scores-data.php');
define('NEW_FILE', dirname(__FILE__) . '/scores-new.php'); // Also ends in .php, so nobody can read it while it is written.
define('GUARD', "<?php header('HTTP/1.0 404 Not Found'); exit; ?>\n"); // Whoever opens the file in a browser sees nothing.
define('POINTS_FOR_ENEMY', 5); // As in scripts/runner_rules.gd. A second and a coin give one point.
define('SHOWN', 10);
define('KEPT', 100); // For each order.
define('NAME_LENGTH', 14);
define('LONGEST', 14400); // Seconds.
define('MOST_A_MINUTE', 60); // Runs saved by all players together.
$ORDERS = array('score', 'time', 'coins', 'enemies');

function answer($data, $status = 200) {
    $names = array(200 => 'OK', 400 => 'Bad Request', 403 => 'Forbidden', 405 => 'Method Not Allowed',
        415 => 'Unsupported Media Type', 429 => 'Too Many Requests', 500 => 'Internal Server Error');
    header('HTTP/1.1 ' . $status . ' ' . $names[$status], true, $status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-LiteSpeed-Cache-Control: no-cache');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($data);
    exit;
}

/** An entry of an array, or $else where there is none. */
function get($array, $key, $else) {
    return isset($array[$key]) ? $array[$key] : $else;
}

/** Nobody else can change the stored data until store() or the end of the script. */
function lock() {
    global $lock; // It must stay open.
    $lock = @fopen(DATA_FILE . '.lock', 'c');
    if (!$lock) $lock = @fopen(DATA_FILE . '.lock', 'a'); // Before PHP 5.2.6.
    if (!$lock || !flock($lock, LOCK_EX)) answer(array('error' => 'storage'), 500);
}

function store($data) {
    global $lock;
    $text = GUARD . json_encode($data);
    if (@file_put_contents(NEW_FILE, $text) !== strlen($text) || !@rename(NEW_FILE, DATA_FILE)) {
        answer(array('error' => 'storage'), 500);
    }
    flock($lock, LOCK_UN);
}

function read_data() {
    $empty = array('secret' => '', 'used' => array(), 'runs' => array());
    clearstatcache();
    if (!is_file(DATA_FILE)) return $empty;
    $text = (string) @file_get_contents(DATA_FILE);
    $data = json_decode(substr($text, (int) strpos($text, "\n")), true); // The first line is the guard.
    if (!is_array($data)) answer(array('error' => 'storage'), 500); // Never write over something that cannot be read.
    return $data + $empty;
}

/** Best first. With the same result, the higher score, and then the earlier run. */
function compare_runs($a, $b) {
    global $order_now;
    if ($a[$order_now] != $b[$order_now]) return $a[$order_now] > $b[$order_now] ? -1 : 1;
    if ($a['score'] != $b['score']) return $a['score'] > $b['score'] ? -1 : 1;
    if ($a['at'] != $b['at']) return $a['at'] < $b['at'] ? -1 : 1;
    return 0;
}

/** The best runs in one order. Each name is there once. */
function best($runs, $order, $count) {
    global $order_now;
    $order_now = $order;
    usort($runs, 'compare_runs');
    $names = array();
    $best = array();
    foreach ($runs as $run) {
        $name = 'n' . key_of($run['name']);
        if (isset($names[$name])) continue;
        $names[$name] = true;
        $best[] = $run;
        if (count($best) === $count) break;
    }
    return $best;
}

function key_of($name) {
    return function_exists('mb_strtolower') ? mb_strtolower($name, 'UTF-8') : strtolower($name);
}

function boards($runs) {
    global $ORDERS;
    $boards = array();
    foreach ($ORDERS as $order) {
        $boards[$order] = array();
        foreach (best($runs, $order, SHOWN) as $run) {
            unset($run['at']);
            $boards[$order][] = $run;
        }
    }
    return $boards;
}

function clean_name($name) {
    $name = is_string($name) && preg_match('//u', $name) ? $name : '';
    $name = trim(preg_replace(array('/[\p{C}\p{Z}\s]+/u', '/\p{M}{3,}/u'), array(' ', ''), $name));
    $name = preg_match('/^.{0,' . NAME_LENGTH . '}/u', $name, $start) ? trim($start[0]) : '';
    return $name === '' ? 'Gnome' : $name;
}

/** Only whole numbers from 0 to $most. */
function number($sent, $key, $most) {
    $value = get($sent, $key, null);
    if (!is_int($value) || $value < 0 || $value > $most) answer(array('error' => 'run'), 400);
    return $value;
}

/** $length random bytes as hexadecimal digits, from the best source this PHP has. */
function random_hex($length) {
    if (function_exists('random_bytes')) return bin2hex(random_bytes($length));
    if (function_exists('openssl_random_pseudo_bytes')) {
        $bytes = openssl_random_pseudo_bytes($length);
        if (is_string($bytes) && strlen($bytes) === $length) return bin2hex($bytes);
    }
    $source = @fopen('/dev/urandom', 'rb');
    if ($source) {
        $bytes = fread($source, $length);
        fclose($source);
        if (is_string($bytes) && strlen($bytes) >= $length) return bin2hex(substr($bytes, 0, $length));
    }
    $text = '';
    for ($i = 0; $i < 20; $i++) $text .= mt_rand() . uniqid('', true) . microtime();
    return substr(hash('sha256', $text), 0, $length * 2);
}

/** Compares without telling by the time it takes how much was right. */
function same($known, $given) {
    if (strlen($known) !== strlen($given)) return false;
    $wrong = 0;
    for ($i = 0; $i < strlen($known); $i++) $wrong |= ord($known[$i]) ^ ord($given[$i]);
    return $wrong === 0;
}

function sign($id, $begun, $secret) {
    return hash_hmac('sha256', $id . '.' . $begun, $secret);
}

foreach (array('json_encode', 'hash_hmac', 'preg_match') as $needed) {
    if (!function_exists($needed)) {
        header('Content-Type: application/json; charset=utf-8', true, 500);
        echo '{"error": "server", "missing": "' . $needed . '"}';
        exit;
    }
}
// The game's own page may write, and its copy on itch.io, whose games run on addresses that end in .itch.zone.
$origin = get($_SERVER, 'HTTP_ORIGIN', '');
$from_itch = preg_match('#^https://[a-z0-9-]+\.itch\.zone$#', $origin) === 1;
header('Vary: Origin');
if ($from_itch) {
    header('Access-Control-Allow-Origin: ' . $origin);
    header('Access-Control-Allow-Methods: GET, POST');
    header('Access-Control-Allow-Headers: Content-Type');
    header('Access-Control-Max-Age: 86400');
}
$method = get($_SERVER, 'REQUEST_METHOD', 'GET');
if ($method === 'OPTIONS' && $from_itch) answer(array()); // The browser asks first whether it may send JSON from there.
if ($method === 'GET') {
    $data = read_data();
    answer(array('boards' => boards($data['runs'])));
}
if ($method !== 'POST') answer(array('error' => 'method'), 405);

// Nobody else may write. They would have to ask the browser first, because of the JSON.
$host = explode(':', get($_SERVER, 'HTTP_HOST', ''));
if (!$from_itch && $origin !== '' && @parse_url($origin, PHP_URL_HOST) !== $host[0]) answer(array('error' => 'origin'), 403);
if (strpos(get($_SERVER, 'CONTENT_TYPE', ''), 'application/json') !== 0) answer(array('error' => 'type'), 415);
$sent = json_decode(substr((string) file_get_contents('php://input'), 0, 2000), true);
if (!is_array($sent)) answer(array('error' => 'json'), 400);
$now = time();

$data = read_data();
if ($data['secret'] === '') {
    lock();
    $data = read_data();
    if ($data['secret'] === '') $data['secret'] = random_hex(32);
    store($data);
}
$secret = $data['secret'];

if (get($sent, 'do', '') === 'begin') {
    $id = random_hex(8);
    answer(array('ticket' => $id . '.' . $now . '.' . sign($id, $now, $secret)));
}
if (get($sent, 'do', '') !== 'save') answer(array('error' => 'do'), 400);

$ticket = get($sent, 'ticket', '');
$parts = explode('.', is_string($ticket) ? $ticket : '');
if (count($parts) !== 3 || !same(sign($parts[0], $parts[1], $secret), $parts[2])) answer(array('error' => 'ticket'), 400);
$passed = $now - (int) $parts[1];
$time = number($sent, 'time', LONGEST);
// The bot, which misses nothing, gets about 0.75 coins and 0.2 enemies a second.
$coins = number($sent, 'coins', 30 + 3 * $time);
$enemies = number($sent, 'enemies', 10 + $time);
if ($time > $passed + 10 || $passed > 2 * 86400) answer(array('error' => 'time'), 400); // The ticket can arrive a little after the start.

$run = array('id' => substr(hash('sha256', $parts[0]), 0, 12), 'name' => clean_name(get($sent, 'name', '')),
    'score' => $time + $coins + $enemies * POINTS_FOR_ENEMY, 'time' => $time, 'coins' => $coins, 'enemies' => $enemies, 'at' => $now);
lock();
$data = read_data();
$used = array();
$lately = 0;
foreach ($data['used'] as $id => $at) {
    if ($at > $now - 3 * 86400) $used[$id] = $at;
    if ($at > $now - 60) $lately++;
}
if (!isset($used[$run['id']])) { // Sent twice: the first one counts.
    if ($lately >= MOST_A_MINUTE) answer(array('error' => 'busy'), 429);
    $used[$run['id']] = $now;
    $data['used'] = $used;
    $data['runs'][] = $run;
    $kept = array();
    foreach ($ORDERS as $order) {
        foreach (best($data['runs'], $order, KEPT) as $good) $kept['r' . $good['id']] = $good;
    }
    $data['runs'] = array_values($kept);
    store($data);
}
answer(array('id' => $run['id'], 'boards' => boards($data['runs'])));
