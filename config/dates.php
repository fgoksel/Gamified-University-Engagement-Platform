<?php

/*
 * How the app's date patterns read in another language (Sprint 5, U10). The app writes its dates
 * with English patterns, "Thu 26 Nov 2026, 13:22"; Hungarian puts the year first and the day name
 * after: "2026. nov. 26. (cs) 13:22". Carbon fills in the month and day names of the language;
 * this list only changes their order. A pattern missing here is used as it is.
 *
 * Use it through $date->localFormat('D j M Y, H:i') (AppServiceProvider).
 */
return [
    'patterns' => [
        'hu' => [
            'D j M Y, H:i' => 'Y. M j. (D) H:i',
            'D j M Y' => 'Y. M j. (D)',
            'D j M, H:i' => 'M j. (D) H:i',
            'D j M' => 'M j. (D)',
            'j M Y, H:i' => 'Y. M j. H:i',
            'j M Y' => 'Y. M j.',
            'j M, H:i' => 'M j. H:i',
            'j F Y' => 'Y. F j.',
            'l j F Y' => 'Y. F j., l',
            'l j M' => 'M j., l',
        ],
    ],
];
