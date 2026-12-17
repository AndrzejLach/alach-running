<?php
// Storage for the medicine tracker: one small file per day in data/. There is no PIN:
// anyone with the address can read and tick, so it accepts only known doses on recent days.
// Files in data/ start with a PHP exit line, so they show nothing even if opened by address.
// Written without newer syntax or functions on purpose: the server may run a very old PHP.
define('MRUCZ', 1);
ini_set('display_errors', '0');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-LiteSpeed-Cache-Control: no-cache');
header('X-Content-Type-Options: nosniff');

define('GUARD', "<?php exit; ?>\n");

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
$dir = dirname(__FILE__) . '/data';
if (!is_dir($dir) && !@mkdir($dir, 0700) && !is_dir($dir)) out(500, array('error' => 'storage'));
if (!file_exists("$dir/.htaccess")) @file_put_contents("$dir/.htaccess", "Require all denied\n");
$lock = @fopen("$dir/lock.php", 'c');
if (!$lock || !flock($lock, LOCK_EX)) out(500, array('error' => 'storage'));   // released when the request ends

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  // JSON only: another site's form can't send it.
  $type = isset($_SERVER['CONTENT_TYPE']) ? $_SERVER['CONTENT_TYPE'] : '';
  $q = strpos($type, 'application/json') === 0 ? json_decode(file_get_contents('php://input', false, null, 0, 2000), true) : null;
  if (!is_array($q)) out(400, array('error' => 'request'));
} else {
  $q = $_GET;
}

$day = isset($q['day']) && is_string($q['day']) ? $q['day'] : '';
if (!preg_match('/^(20\d\d)-(\d\d)-(\d\d)$/D', $day, $m) || !checkdate((int)$m[2], (int)$m[3], (int)$m[1])) out(400, array('error' => 'day'));
$meds = require dirname(__FILE__) . '/meds.php';
$doses = load($day);
if (!$doses) $doses = array();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  // 60 days back, 2 ahead: enough for corrections, and the folder can't be filled with junk days.
  $t = gmmktime(12, 0, 0, (int)$m[2], (int)$m[3], (int)$m[1]);
  if ($t < time() - 60 * 86400 || $t > time() + 2 * 86400) out(400, array('error' => 'range'));
  $keys = array();
  foreach ($meds as $med) foreach ($med['slots'] as $i => $_) $keys[] = $med['id'] . '-' . $i;
  if (!isset($q['k'], $q['done']) || !in_array($q['k'], $keys, true) || !is_bool($q['done'])) out(400, array('error' => 'request'));
  $doses[$q['k']] = array('done' => $q['done'], 'at' => gmdate('Y-m-d\TH:i:s\Z'));
  save($day, $doses);
  out(200, array('dose' => $doses[$q['k']]));
}
out(200, array('meds' => $meds, 'doses' => (object)$doses));
