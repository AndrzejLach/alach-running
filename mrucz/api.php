<?php
// Storage for the medicine tracker: one small file per day in data/, behind a PIN.
// The first visitor sets the PIN. To reset it, delete data/auth.php on the server: the ticks stay.
// Files in data/ start with a PHP exit line, so they show nothing even if opened by address.
// Written without newer syntax or functions on purpose: the server may run a very old PHP.
define('MRUCZ', 1);
ini_set('display_errors', '0');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-LiteSpeed-Cache-Control: no-cache');
header('X-Content-Type-Options: nosniff');

define('GUARD', "<?php exit; ?>\n");
define('COOKIE', 'mrucz');
define('KEEP', 31536000);   // a device stays signed in for a year
define('IP_TRIES', 5);      // wrong PINs per address in 15 minutes
define('ALL_TRIES', 50);    // wrong PINs from everyone in an hour

function out($code, $data) { header('X-Robots-Tag: noindex', true, $code); echo json_encode($data); exit; }
function path($name) { return dirname(__FILE__) . '/data/' . $name . '.php'; }
// A file that exists but can't be read stops the request: it must never look like "nothing given".
function load($name) {
  $p = path($name);
  if (!file_exists($p)) return null;
  $s = file_get_contents($p);
  $d = $s === false || strpos($s, GUARD) !== 0 ? null : json_decode(substr($s, strlen(GUARD)), true);
  if (!is_array($d)) out(500, array('error' => 'storage'));
  return $d;
}
function save($name, $data) {
  $tmp = path($name) . '.tmp.php';
  $s = GUARD . json_encode((object)$data);
  if (file_put_contents($tmp, $s) !== strlen($s) || !rename($tmp, path($name))) out(500, array('error' => 'storage'));
}
function cookie($value, $age) {
  $host = isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : '';
  $local = preg_match('/^(localhost|127\.0\.0\.1)(:\d+)?$/', $host);
  $dir = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/') . '/';
  header('Set-Cookie: ' . COOKIE . "=$value; Path=$dir; Max-Age=$age; HttpOnly; SameSite=Strict" . ($local ? '' : '; Secure'));
}

$dir = dirname(__FILE__) . '/data';
if (!is_dir($dir) && !@mkdir($dir, 0700) && !is_dir($dir)) out(500, array('error' => 'storage'));
if (!file_exists("$dir/.htaccess")) @file_put_contents("$dir/.htaccess", "Require all denied\n");
$lock = @fopen("$dir/lock.php", 'c');
if (!$lock || !flock($lock, LOCK_EX)) out(500, array('error' => 'storage'));   // released when the request ends

$auth = load('auth');
$token = isset($_COOKIE[COOKIE]) && is_string($_COOKIE[COOKIE]) ? hash('sha256', $_COOKIE[COOKIE]) : '';
$in = $auth && $token !== '' && isset($auth['devices'][$token]) && $auth['devices'][$token] > time();

// Random bytes and PBKDF2, written out because PHP 5.2 has neither.
function random($n) {
  if (function_exists('random_bytes')) return random_bytes($n);
  $b = '';
  if ($f = @fopen('/dev/urandom', 'rb')) { $b = fread($f, $n); fclose($f); }
  if (strlen($b) !== $n && function_exists('mcrypt_create_iv')) $b = mcrypt_create_iv($n, MCRYPT_DEV_URANDOM);
  if (strlen($b) !== $n) out(500, array('error' => 'random'));
  return $b;
}
function pin_hash($pin, $salt) {
  $u = $x = hash_hmac('sha256', $salt . "\0\0\0\1", $pin, true);
  for ($i = 1; $i < 60000; $i++) { $u = hash_hmac('sha256', $u, $pin, true); $x = $x ^ $u; }
  return $salt . ':' . bin2hex($x);
}
function pin_ok($pin, $stored) {
  $p = explode(':', $stored);
  return pin_hash($pin, $p[0]) === $stored;
}
function sign_in($auth) {
  $t = bin2hex(random(32));
  foreach ($auth['devices'] as $k => $until) if ($until <= time()) unset($auth['devices'][$k]);
  $auth['devices'][hash('sha256', $t)] = time() + KEEP;
  save('auth', $auth);
  cookie($t, KEEP);
  out(200, array('ok' => true));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  // JSON only: another site's form can't send it.
  $type = isset($_SERVER['CONTENT_TYPE']) ? $_SERVER['CONTENT_TYPE'] : '';
  $q = strpos($type, 'application/json') === 0 ? json_decode(file_get_contents('php://input', false, null, 0, 2000), true) : null;
  if (!is_array($q) || !isset($q['a'])) out(400, array('error' => 'request'));

  if ($q['a'] === 'setup' || $q['a'] === 'login') {
    $pin = isset($q['pin']) && is_string($q['pin']) ? $q['pin'] : '';
    if ($q['a'] === 'setup') {
      if ($auth) out(409, array('error' => 'set'));
      if (!preg_match('/^\d{6,12}$/D', $pin)) out(400, array('error' => 'pin'));
      sign_in(array('pin' => pin_hash($pin, bin2hex(random(16))), 'devices' => array()));
    }
    if (!$auth) out(409, array('error' => 'unset'));
    $ip = hash('sha256', $_SERVER['REMOTE_ADDR']);
    $old = load('fails');
    $fails = array();
    $mine = 0;
    foreach ($old ? $old : array() as $f) {
      if ($f[0] > time() - 3600) $fails[] = $f;
      if ($f[0] > time() - 900 && $f[1] === $ip) $mine++;
    }
    if ($mine >= IP_TRIES || count($fails) >= ALL_TRIES) out(429, array('error' => 'wait'));
    if (!pin_ok($pin, $auth['pin'])) {
      $fails[] = array(time(), $ip);
      save('fails', $fails);
      out(403, array('error' => 'wrong'));
    }
    sign_in($auth);
  }
  if (!$in) out(401, array('setup' => !$auth));
  if ($q['a'] === 'lock') {
    unset($auth['devices'][$token]);
    save('auth', $auth);
    cookie('', 0);
    out(200, array('ok' => true));
  }
  if ($q['a'] !== 'tick') out(400, array('error' => 'request'));
} else {
  if (!$in) out(401, array('setup' => !$auth));
  $q = $_GET;
}

$day = isset($q['day']) && is_string($q['day']) ? $q['day'] : '';
if (!preg_match('/^(20\d\d)-(\d\d)-(\d\d)$/D', $day, $m) || !checkdate((int)$m[2], (int)$m[3], (int)$m[1])) out(400, array('error' => 'day'));
$meds = require dirname(__FILE__) . '/meds.php';
$doses = load($day);
if (!$doses) $doses = array();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $keys = array();
  foreach ($meds as $med) foreach ($med['slots'] as $i => $_) $keys[] = $med['id'] . '-' . $i;
  if (!isset($q['k'], $q['done']) || !in_array($q['k'], $keys, true) || !is_bool($q['done'])) out(400, array('error' => 'request'));
  $doses[$q['k']] = array('done' => $q['done'], 'at' => gmdate('Y-m-d\TH:i:s\Z'));
  save($day, $doses);
  out(200, array('dose' => $doses[$q['k']]));
}
out(200, array('meds' => $meds, 'doses' => (object)$doses));
