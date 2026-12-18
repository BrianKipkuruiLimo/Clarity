<?php

declare(strict_types=1);

$megabyte = 1024 * 1024;

// Upload policy approved as D-040. Each extension lists the MIME types the server's own
// content inspection may report for it; extension and detected type must agree.
return [
    // Must resolve outside public/. On Render this is the persistent disk mount.
    'storage_root' => env('STORAGE_PATH', APP_ROOT . '/storage/private'),

    'policies' => [
        // Briefs and reference material sent by clients or guests.
        'client' => [
            'max_bytes' => 20 * $megabyte,
            'max_files' => 10,
            'extensions' => ['pdf', 'jpg', 'jpeg', 'png', 'docx', 'zip'],
        ],
        // Drafts, final artwork, print files, brand assets, evidence uploaded by staff.
        'staff' => [
            'max_bytes' => 100 * $megabyte,
            'max_files' => 10,
            'extensions' => ['pdf', 'jpg', 'jpeg', 'png', 'svg', 'docx', 'xlsx', 'zip', 'ai', 'psd', 'eps'],
        ],
        // Public gallery images are displayed inline, so only raster image formats are allowed.
        'gallery' => [
            'max_bytes' => 10 * $megabyte,
            'max_files' => 10,
            'extensions' => ['jpg', 'jpeg', 'png', 'webp'],
        ],
    ],

    'mime_map' => [
        'pdf' => ['application/pdf'],
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png' => ['image/png'],
        'webp' => ['image/webp'],
        'svg' => ['image/svg+xml', 'text/xml', 'application/xml'],
        // Office files are ZIP containers; some libmagic builds report them as plain ZIP.
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'],
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip'],
        'zip' => ['application/zip', 'application/x-zip-compressed'],
        // Modern Illustrator files are PDF-compatible; older ones are PostScript.
        'ai' => ['application/pdf', 'application/postscript', 'application/illustrator'],
        'psd' => ['image/vnd.adobe.photoshop', 'application/x-photoshop', 'image/x-photoshop'],
        'eps' => ['application/postscript', 'image/x-eps'],
    ],
];
