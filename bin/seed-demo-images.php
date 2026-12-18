<?php

declare(strict_types=1);

// Adds placeholder images to the demo projects from database/seed-demo.sql.
// Images are plain colour blocks drawn in pure PHP (zlib only, no GD) so no assets or extensions
// are needed. Safe to run twice: projects that already have images are skipped.
// Usage: php bin/seed-demo-images.php   (same environment variables as the web app)

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require dirname(__DIR__) . '/app/bootstrap.php';

/** Build a PNG with a background colour and a lighter band, so each placeholder looks distinct. */
function placeholder_png(int $width, int $height, array $background, array $accent): string
{
    $raw = '';
    $bandTop = (int) ($height * 0.55);
    $bandBottom = (int) ($height * 0.75);
    $backgroundRow = str_repeat(pack('C3', ...$background), $width);
    $accentRow = str_repeat(pack('C3', ...$background), (int) ($width * 0.1))
        . str_repeat(pack('C3', ...$accent), $width - 2 * (int) ($width * 0.1))
        . str_repeat(pack('C3', ...$background), (int) ($width * 0.1));
    for ($y = 0; $y < $height; $y++) {
        $raw .= "\0" . ($y >= $bandTop && $y < $bandBottom ? $accentRow : $backgroundRow);
    }
    $chunk = static fn (string $type, string $data): string
        => pack('N', strlen($data)) . $type . $data . pack('N', crc32($type . $data));
    return "\x89PNG\r\n\x1a\n"
        . $chunk('IHDR', pack('NNCCCCC', $width, $height, 8, 2, 0, 0, 0))
        . $chunk('IDAT', (string) gzcompress($raw, 6))
        . $chunk('IEND', '');
}

$images = [
    1 => [['#6b3e26', '#e8c07d', 'Acacia logo on a kraft background'], ['#2f4f3a', '#f2e6d0', 'Acacia business cards and letterhead']],
    2 => [['#111111', '#ffd400', 'Yellow and black gym launch flyer, front']],
    3 => [['#c2a679', '#3b2a1a', 'Kraft coffee bag with printed label']],
];
$hex = static fn (string $colour): array => array_map('hexdec', str_split(ltrim($colour, '#'), 2));
$root = rtrim((string) Config::get('files.storage_root'), '/');

foreach ($images as $projectId => $list) {
    $project = Database::fetchOne('SELECT id, company_id, created_by FROM projects WHERE id = :id', ['id' => $projectId]);
    if ($project === null) {
        fwrite(STDERR, "Project {$projectId} not found; load database/seed-demo.sql first.\n");
        exit(1);
    }
    if ((int) Database::fetchValue('SELECT COUNT(*) FROM project_images WHERE project_id = :id', ['id' => $projectId]) > 0) {
        echo "Project {$projectId}: already has images, skipped.\n";
        continue;
    }
    foreach ($list as $position => [$background, $accent, $alt]) {
        $png = placeholder_png(800, 600, $hex($background), $hex($accent));
        $relative = sprintf('gallery/%s/%s.png', gmdate('Y/m'), bin2hex(random_bytes(16)));
        $absolute = $root . '/' . $relative;
        if (!is_dir(dirname($absolute)) && !mkdir(dirname($absolute), 0750, true) && !is_dir(dirname($absolute))) {
            throw new RuntimeException('Cannot create ' . dirname($absolute));
        }
        file_put_contents($absolute, $png);
        chmod($absolute, 0640);
        Database::transaction(static function () use ($project, $relative, $png, $alt, $position): void {
            $fileId = Database::insert(
                "INSERT INTO files (company_id, project_id, category, title, original_name, storage_path, mime_type, size_bytes, sha256, uploaded_by)
                 VALUES (:company_id, :project_id, 'gallery_image', :title, :original_name, :storage_path, 'image/png', :size, :sha256, :uploaded_by)",
                ['company_id' => $project['company_id'], 'project_id' => $project['id'], 'title' => $alt,
                 'original_name' => 'placeholder-' . ($position + 1) . '.png', 'storage_path' => $relative,
                 'size' => strlen($png), 'sha256' => hash('sha256', $png), 'uploaded_by' => $project['created_by']]
            );
            Database::execute(
                'INSERT INTO project_images (project_id, file_id, alt_text, sort_order) VALUES (:project_id, :file_id, :alt, :sort_order)',
                ['project_id' => $project['id'], 'file_id' => $fileId, 'alt' => $alt, 'sort_order' => $position]
            );
        });
    }
    echo "Project {$projectId}: " . count($list) . " image(s) added.\n";
}
