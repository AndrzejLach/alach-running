<?php
// The medicine list. It is sent to the page only after the PIN, so it is not in index.html.
// dose: [from day, from slot number, text]; the last entry that has started applies.
// optional: slot numbers that don't count towards the day's total. start + days: a course.
if (!defined('MRUCZ')) { http_response_code(404); exit; }
return [
  ['id' => 'furosoral', 'name' => 'Furosoral 10 mg', 'slots' => ['Morning', 'Evening'], 'freq' => '2× a day, ongoing',
   'dose' => [['', 0, '½ tablet'], ['2026-12-17', 1, '¾–1 tablet']],
   'note' => 'Increased from ½ tablet from the evening of 17 Dec 2026'],
  ['id' => 'plavix', 'name' => 'Plavix 75 mg', 'slots' => ['Daily dose'], 'freq' => '1× a day, ongoing', 'dose' => [['', 0, '¼ tablet']]],
  ['id' => 'mibrex', 'name' => 'Mibrex 2.5 mg', 'slots' => ['Daily dose'], 'freq' => '1× a day, ongoing', 'dose' => [['', 0, '1 tablet']]],
  ['id' => 'gabapentyna', 'name' => 'Gabapentyna 100 mg', 'slots' => ['Morning', 'Midday', 'Evening'], 'optional' => [2],
   'freq' => '2–3× a day, ongoing', 'dose' => [['', 0, '½ capsule']], 'note' => 'Pain relief and sedative'],
  ['id' => 'onsior', 'name' => 'Onsior 6 mg', 'slots' => ['Daily dose'], 'freq' => '1× a day', 'dose' => [['', 0, '1 tablet']],
   'start' => '2026-12-17', 'days' => 7],
  ['id' => 'veraflox', 'name' => 'Veraflox syrup 25 mg/ml', 'slots' => ['Daily dose'], 'freq' => '1× a day', 'dose' => [['', 0, '0.6 ml']],
   'start' => '2026-12-17', 'days' => 8],
];
