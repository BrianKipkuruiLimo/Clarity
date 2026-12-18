<?php

declare(strict_types=1);

final class Project
{
    /**
     * SQL condition (alias p) for "visible to the public": published AND an active consent exists.
     * Checked on every public query, so a withdrawn consent hides the project even if some code
     * path forgot to unpublish it.
     */
    public const PUBLIC_CONDITION = "p.gallery_status = 'published'
        AND EXISTS (SELECT 1 FROM gallery_consents gcn WHERE gcn.project_id = p.id AND gcn.withdrawn_at IS NULL)";

    private const PUBLIC_COLUMNS = 'p.id, p.title, p.slug, p.summary, p.case_study, p.completed_on, p.published_at,
        gc.name AS category_name, gc.slug AS category_slug,
        IF(con.show_company_name, c.name, NULL) AS display_company,
        (SELECT pi.file_id FROM project_images pi JOIN files f ON f.id = pi.file_id AND f.deleted_at IS NULL
         WHERE pi.project_id = p.id ORDER BY pi.sort_order, pi.id LIMIT 1) AS cover_file_id,
        (SELECT pi.alt_text FROM project_images pi JOIN files f ON f.id = pi.file_id AND f.deleted_at IS NULL
         WHERE pi.project_id = p.id ORDER BY pi.sort_order, pi.id LIMIT 1) AS cover_alt';

    private const PUBLIC_FROM = 'FROM projects p
        JOIN companies c ON c.id = p.company_id
        LEFT JOIN gallery_consents con ON con.project_id = p.id AND con.withdrawn_at IS NULL
        LEFT JOIN gallery_categories gc ON gc.id = p.gallery_category_id';

    // ---- Public showcase ------------------------------------------------------------------

    /** @return array{items: list<array>, total: int} */
    public static function publicList(?int $categoryId, int $limit, int $offset = 0): array
    {
        $where = 'WHERE ' . self::PUBLIC_CONDITION . ($categoryId !== null ? ' AND p.gallery_category_id = :category_id' : '');
        $parameters = $categoryId !== null ? ['category_id' => $categoryId] : [];
        $total = (int) Database::fetchValue('SELECT COUNT(*) ' . self::PUBLIC_FROM . ' ' . $where, $parameters);
        $items = Database::fetchAll(
            'SELECT ' . self::PUBLIC_COLUMNS . ' ' . self::PUBLIC_FROM . ' ' . $where
            . ' ORDER BY p.published_at DESC, p.id DESC LIMIT ' . max(1, $limit) . ' OFFSET ' . max(0, $offset),
            $parameters
        );
        return ['items' => $items, 'total' => $total];
    }

    public static function publicBySlug(string $slug): ?array
    {
        return Database::fetchOne(
            'SELECT ' . self::PUBLIC_COLUMNS . ', p.gallery_category_id ' . self::PUBLIC_FROM
            . ' WHERE p.slug = :slug AND ' . self::PUBLIC_CONDITION,
            ['slug' => $slug]
        );
    }

    /**
     * Same shape as publicBySlug() but without the visibility rule, for staff previews.
     * The company name still follows the consent choice, so the preview matches what the public would see.
     */
    public static function previewBySlug(string $slug): ?array
    {
        return Database::fetchOne(
            'SELECT ' . self::PUBLIC_COLUMNS . ', p.gallery_category_id, p.gallery_status ' . self::PUBLIC_FROM . ' WHERE p.slug = :slug',
            ['slug' => $slug]
        );
    }

    public static function isPublic(int $projectId): bool
    {
        return (bool) Database::fetchValue(
            'SELECT 1 FROM projects p WHERE p.id = :id AND ' . self::PUBLIC_CONDITION,
            ['id' => $projectId]
        );
    }

    /** Other public projects in the same category. */
    public static function related(int $projectId, ?int $categoryId, int $limit = 3): array
    {
        if ($categoryId === null) {
            return [];
        }
        return Database::fetchAll(
            'SELECT ' . self::PUBLIC_COLUMNS . ' ' . self::PUBLIC_FROM
            . ' WHERE ' . self::PUBLIC_CONDITION . ' AND p.gallery_category_id = :category_id AND p.id <> :id
              ORDER BY p.published_at DESC LIMIT ' . max(1, $limit),
            ['category_id' => $categoryId, 'id' => $projectId]
        );
    }

    // ---- Any project (staff and owning client) -------------------------------------------

    public static function find(int $id): ?array
    {
        return Database::fetchOne(
            'SELECT p.*, c.name AS company_name, gc.name AS category_name, pub.name AS published_by_name
             FROM projects p
             JOIN companies c ON c.id = p.company_id
             LEFT JOIN gallery_categories gc ON gc.id = p.gallery_category_id
             LEFT JOIN users pub ON pub.id = p.published_by
             WHERE p.id = :id',
            ['id' => $id]
        );
    }

    /** All projects for the studio list, with image count and consent state. */
    public static function adminList(?string $filter): array
    {
        $where = match ($filter) {
            'published' => "WHERE p.gallery_status = 'published'",
            'private' => "WHERE p.gallery_status = 'private'",
            'needs_consent' => 'WHERE NOT EXISTS (SELECT 1 FROM gallery_consents g WHERE g.project_id = p.id AND g.withdrawn_at IS NULL)',
            default => '',
        };
        return Database::fetchAll(
            "SELECT p.id, p.title, p.slug, p.gallery_status, p.updated_at, c.name AS company_name, gc.name AS category_name,
                    (SELECT COUNT(*) FROM project_images pi JOIN files f ON f.id = pi.file_id AND f.deleted_at IS NULL
                     WHERE pi.project_id = p.id) AS image_count,
                    EXISTS (SELECT 1 FROM gallery_consents g WHERE g.project_id = p.id AND g.withdrawn_at IS NULL) AS has_consent
             FROM projects p
             JOIN companies c ON c.id = p.company_id
             LEFT JOIN gallery_categories gc ON gc.id = p.gallery_category_id
             {$where}
             ORDER BY p.updated_at DESC, p.id DESC"
        );
    }

    public static function forCompany(int $companyId): array
    {
        return Database::fetchAll(
            "SELECT p.id, p.title, p.slug, p.summary, p.gallery_status, p.completed_on,
                    EXISTS (SELECT 1 FROM gallery_consents g WHERE g.project_id = p.id AND g.withdrawn_at IS NULL) AS has_consent
             FROM projects p WHERE p.company_id = :company_id ORDER BY p.created_at DESC",
            ['company_id' => $companyId]
        );
    }

    public static function images(int $projectId): array
    {
        return Database::fetchAll(
            'SELECT pi.id, pi.file_id, pi.alt_text, pi.caption, pi.sort_order, f.original_name, f.size_bytes
             FROM project_images pi
             JOIN files f ON f.id = pi.file_id AND f.deleted_at IS NULL
             WHERE pi.project_id = :project_id
             ORDER BY pi.sort_order, pi.id',
            ['project_id' => $projectId]
        );
    }

    public static function specifications(int $projectId): array
    {
        return Database::fetchAll(
            'SELECT label, value FROM project_specifications WHERE project_id = :project_id ORDER BY sort_order, id',
            ['project_id' => $projectId]
        );
    }

    public static function activeConsent(int $projectId): ?array
    {
        return Database::fetchOne(
            'SELECT g.*, u.name AS granted_by_name, u.role AS granted_by_role
             FROM gallery_consents g JOIN users u ON u.id = g.granted_by
             WHERE g.project_id = :project_id AND g.withdrawn_at IS NULL',
            ['project_id' => $projectId]
        );
    }

    public static function consentHistory(int $projectId): array
    {
        return Database::fetchAll(
            'SELECT g.*, u.name AS granted_by_name, u.role AS granted_by_role, w.name AS withdrawn_by_name
             FROM gallery_consents g
             JOIN users u ON u.id = g.granted_by
             LEFT JOIN users w ON w.id = g.withdrawn_by
             WHERE g.project_id = :project_id
             ORDER BY g.granted_at DESC, g.id DESC',
            ['project_id' => $projectId]
        );
    }

    /** Publication history from the audit log. */
    public static function publicationHistory(int $projectId): array
    {
        return Database::fetchAll(
            "SELECT a.action, a.details, a.created_at, u.name AS actor_name
             FROM audit_log a LEFT JOIN users u ON u.id = a.actor_user_id
             WHERE a.entity_type = 'project' AND a.entity_id = :id
               AND a.action IN ('project.published', 'project.unpublished')
             ORDER BY a.id DESC",
            ['id' => $projectId]
        );
    }
}
