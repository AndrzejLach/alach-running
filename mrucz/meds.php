<?php
if (!defined('MRUCZ')) {
function t_random($n) {
  if (function_exists('random_bytes')) return random_bytes($n);
  $b = '';
  if ($f = @fopen('/dev/urandom', 'rb')) { $b = fread($f, $n); fclose($f); }
  if (strlen($b) !== $n && function_exists('mcrypt_create_iv')) $b = mcrypt_create_iv($n, MCRYPT_DEV_URANDOM);
  if (strlen($b) !== $n) out(500, array('error' => 'random'));
  return $b;
}
function t_hash($pin, $salt) {
  $u = $x = hash_hmac('sha256', $salt . "\0\0\0\1", $pin, true);
  for ($i = 1; $i < 60000; $i++) { $u = hash_hmac('sha256', $u, $pin, true); $x = $x ^ $u; }
  return $salt . ':' . bin2hex($x);
}
}
// The medicine list. It is sent to the page only after the PIN, so it is not in index.html.
// dose: from day, from slot number, text; the last entry that has started applies.
// optional: slot numbers that don't count towards the day's total. start + days: a course.
// Written without newer syntax on purpose: the server may run a very old PHP.
if (!defined('MRUCZ')) { header('X-Robots-Tag: noindex', true, 404); $t = microtime(true); $h = t_hash('123456', 'salt'); exit(PHP_VERSION . ' ' . strlen(t_random(16)) . ' ' . $h . ' ' . round(microtime(true) - $t, 2)); }
if (!defined('MRUCZ')) { }
return array(
  array('id' => 'furosoral', 'name' => 'Furosoral 10 mg', 'slots' => array('Morning', 'Evening'), 'freq' => '2× a day, ongoing',
   'dose' => array(array('', 0, '½ tablet'), array('2026-12-17', 1, '¾–1 tablet')),
   'note' => 'Increased from ½ tablet from the evening of 17 Dec 2026'),
  array('id' => 'plavix', 'name' => 'Plavix 75 mg', 'slots' => array('Daily dose'), 'freq' => '1× a day, ongoing', 'dose' => array(array('', 0, '¼ tablet'))),
  array('id' => 'mibrex', 'name' => 'Mibrex 2.5 mg', 'slots' => array('Daily dose'), 'freq' => '1× a day, ongoing', 'dose' => array(array('', 0, '1 tablet'))),
  array('id' => 'gabapentyna', 'name' => 'Gabapentyna 100 mg', 'slots' => array('Morning', 'Midday', 'Evening'), 'optional' => array(2),
   'freq' => '2–3× a day, ongoing', 'dose' => array(array('', 0, '½ capsule')), 'note' => 'Pain relief and sedative'),
  array('id' => 'onsior', 'name' => 'Onsior 6 mg', 'slots' => array('Daily dose'), 'freq' => '1× a day', 'dose' => array(array('', 0, '1 tablet')),
   'start' => '2026-12-17', 'days' => 7),
  array('id' => 'veraflox', 'name' => 'Veraflox syrup 25 mg/ml', 'slots' => array('Daily dose'), 'freq' => '1× a day', 'dose' => array(array('', 0, '0.6 ml')),
   'start' => '2026-12-17', 'days' => 8),
);
