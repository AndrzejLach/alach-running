<?php
// The medicine list, sent to the page by api.php.
// dose: from day, from slot number, text; the last entry that has started applies.
// slots: the times of the doses; reminders use them too. Ticks are saved by position, so keep the order.
// optional: slot numbers that don't count towards the day's total. start + days: a course.
// Written without newer syntax on purpose: the server may run a very old PHP.
if (!defined('MRUCZ')) { header('X-Robots-Tag: noindex', true, 404); exit; }
return array(
  array('id' => 'furosoral', 'name' => 'Furosoral 10 mg', 'slots' => array('6:00', '20:00'), 'freq' => '2× a day, ongoing',
   'dose' => array(array('', 0, '½ tablet'), array('2026-12-17', 1, '¾–1 tablet')),
   'note' => 'Increased from ½ tablet from the evening of 17 Dec 2026'),
  array('id' => 'plavix', 'name' => 'Plavix 75 mg', 'slots' => array('6:00'), 'freq' => '1× a day, ongoing', 'dose' => array(array('', 0, '¼ tablet'))),
  array('id' => 'mibrex', 'name' => 'Mibrex 2.5 mg', 'slots' => array('6:00'), 'freq' => '1× a day, ongoing', 'dose' => array(array('', 0, '1 tablet'))),
  array('id' => 'gabapentyna', 'name' => 'Gabapentyna 100 mg', 'slots' => array('6:00', '14:00', '20:00'), 'optional' => array(2),
   'freq' => '2–3× a day, ongoing', 'dose' => array(array('', 0, '½ capsule')), 'note' => 'Pain relief and sedative'),
  array('id' => 'onsior', 'name' => 'Onsior 6 mg', 'slots' => array('6:00'), 'freq' => '1× a day', 'dose' => array(array('', 0, '1 tablet')),
   'start' => '2026-12-17', 'days' => 7),
  array('id' => 'veraflox', 'name' => 'Veraflox syrup 25 mg/ml', 'slots' => array('6:00'), 'freq' => '1× a day', 'dose' => array(array('', 0, '0.6 ml')),
   'start' => '2026-12-17', 'days' => 8),
);
