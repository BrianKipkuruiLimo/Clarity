<?php

declare(strict_types=1);

final class GalleryCategory
{
    public static function all(): array
    {
        return Database::fetchAll('SELECT id, name, slug, sort_order FROM gallery_categories ORDER BY sort_order, name');
    }

    /** Categories that have at least one publicly visible project. */
    public static function withPublishedProjects(): array
    {
        return Database::fetchAll(
            'SELECT gc.id, gc.name, gc.slug, COUNT(p.id) AS project_count
             FROM gallery_categories gc
             JOIN projects p ON p.gallery_category_id = gc.id AND ' . Project::PUBLIC_CONDITION . '
             GROUP BY gc.id, gc.name, gc.slug, gc.sort_order
             ORDER BY gc.sort_order, gc.name'
        );
    }

    public static function findBySlug(string $slug): ?array
    {
        return Database::fetchOne('SELECT id, name, slug FROM gallery_categories WHERE slug = :slug', ['slug' => $slug]);
    }
}
