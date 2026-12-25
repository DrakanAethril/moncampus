<?php

/**
 * Returns the importmap for this application.
 *
 * - "path" is a path inside the asset mapper system. Use the
 *     "debug:asset-map" command to see the full list of paths.
 *
 * - "entrypoint" (JavaScript only) set to true for any module that will
 *     be used as an "entrypoint" (and passed to the importmap() Twig function).
 *
 * The "importmap:require" command can be used to add new entries to this file.
 *
 * @return array<string, array{    // Import name as key, description of the imported file as value
 *     path: string,               // Logical, relative or absolute path to the file
 *     type?: 'js'|'css'|'json',   // Type of the file, defaults to 'js'
 *     entrypoint?: bool,          // Whether the file is an entrypoint, for 'js' only
 * }|array{
 *     version: string,            // Version of the remote package
 *     package_specifier?: string, // Remote "package-name/path" specifier, defaults to the import name
 *     type?: 'js'|'css'|'json',
 *     entrypoint?: bool,
 * }>
 */
return [
    'app' => ['path' => './assets/app.js', 'entrypoint' => true],
    // A live contest's phone pages (templates/quiz_live/_phone_page.html.twig): the contest alone.
    'quiz_live_phone' => ['path' => './assets/quiz_live_phone.js', 'entrypoint' => true],
    // A feedback's public page (templates/feedback/public.html.twig): the questionnaire alone.
    'feedback_respond' => ['path' => './assets/feedback_respond.js', 'entrypoint' => true],
    // Sébastien's own public course page (templates/online_course/sebastien/): that page alone.
    'sebastien_courses' => ['path' => './assets/sebastien_courses.js', 'entrypoint' => true],
    'sebastien_quiz' => ['path' => './assets/sebastien_quiz.js', 'entrypoint' => true],
    '@hotwired/stimulus' => ['version' => '3.2.2'],
    '@symfony/stimulus-bundle' => ['path' => './vendor/symfony/stimulus-bundle/assets/dist/loader.js'],
    '@hotwired/turbo' => ['version' => '8.0.23'],
    'jquery' => ['version' => '4.0.0'],
    'datatables.net-bs5' => ['version' => '2.3.8'],
    'datatables.net' => ['version' => '2.3.8'],
    'datatables.net-bs5/css/dataTables.bootstrap5.min.css' => ['version' => '2.3.8', 'type' => 'css'],
    'tom-select' => ['version' => '2.6.2'],
    '@orchidjs/sifter' => ['version' => '1.1.0'],
    '@orchidjs/unicode-variants' => ['version' => '1.1.2'],
    'tom-select/dist/css/tom-select.bootstrap5.min.css' => ['version' => '2.6.2', 'type' => 'css'],
    'datatables.net-rowgroup-bs5' => ['version' => '1.6.0'],
    'datatables.net-rowgroup' => ['version' => '1.6.0'],
    'datatables.net-rowgroup-bs5/css/rowGroup.bootstrap5.min.css' => ['version' => '1.6.0', 'type' => 'css'],
    'emoji-picker-element' => ['version' => '1.29.1'],
    'sortablejs' => ['version' => '1.15.7'],
    'leaflet' => ['version' => '1.9.4'],
    'leaflet/dist/leaflet.min.css' => ['version' => '1.9.4', 'type' => 'css'],
    '@xterm/xterm' => ['version' => '6.0.0'],
    '@xterm/addon-fit' => ['version' => '0.11.0'],
    '@xterm/xterm/css/xterm.min.css' => ['version' => '6.0.0', 'type' => 'css'],
    'preact' => ['version' => '10.12.1'],
    'preact/compat' => ['version' => '10.12.1'],
    'preact/hooks' => ['version' => '10.12.1'],
    '@fullcalendar/core' => ['path' => './assets/fullcalendar/core/index.js'],
    '@fullcalendar/core/index.js' => ['path' => './assets/fullcalendar/core/index.js'],
    '@fullcalendar/core/internal.js' => ['path' => './assets/fullcalendar/core/internal.js'],
    '@fullcalendar/core/internal-common.js' => ['path' => './assets/fullcalendar/core/internal-common.js'],
    '@fullcalendar/core/preact.js' => ['path' => './assets/fullcalendar/core/preact.js'],
    '@fullcalendar/core/locales/fr.js' => ['path' => './assets/fullcalendar/core/locales/fr.js'],
    '@fullcalendar/interaction' => ['path' => './assets/fullcalendar/interaction/index.js'],
    '@fullcalendar/daygrid' => ['path' => './assets/fullcalendar/daygrid/index.js'],
    '@fullcalendar/daygrid/internal.js' => ['path' => './assets/fullcalendar/daygrid/internal.js'],
    '@fullcalendar/timegrid' => ['path' => './assets/fullcalendar/timegrid/index.js'],
    '@fullcalendar/timegrid/internal.js' => ['path' => './assets/fullcalendar/timegrid/internal.js'],
    // The field of grains behind it (assets/online_course/grains.js), imported on demand.
    'three' => ['version' => '0.158.0'],
];
