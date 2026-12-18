<?php

declare(strict_types=1);

/**
 * Actions a Super Administrator can grant to individual designers (D-036).
 * Designers can always view every project and order; these control what they may change.
 * Some actions are never grantable: client accounts, designers, permissions, access codes,
 * gallery publication and consent stay with the Super Administrator.
 * Keep this list in step with the user_permissions.permission ENUM in database/schema.sql.
 */
final class Permissions
{
    public const LABELS = [
        'manage_orders' => 'Change order status, assign designers and record order notes',
        'manage_quotations' => 'Prepare, revise and send quotations and record client decisions',
        'manage_payments' => 'Record and void payments',
        'upload_files' => 'Upload drafts, final artwork, print files and brand assets',
        'review_download_requests' => 'Approve or reject historical file download requests',
        'manage_catalog' => 'Manage catalog categories, items, prices and specifications',
        'moderate_reviews' => 'Approve or reject customer reviews',
    ];

    public static function isValid(string $permission): bool
    {
        return array_key_exists($permission, self::LABELS);
    }
}
