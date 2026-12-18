<?php

declare(strict_types=1);

/** Creating and editing gallery projects, their images and specifications, and publication. */
final class ProjectService
{
    public const MAX_SPECIFICATIONS = 12;

    /**
     * Create or update a project's details and specifications.
     *
     * @return int project id
     * @throws ValidationException
     */
    public static function save(?int $projectId, array $input, int $actorId): int
    {
        $errors = [];
        $existing = $projectId === null ? null : Project::find($projectId);
        if ($projectId !== null && $existing === null) {
            throw ValidationException::single('', 'This project no longer exists.');
        }

        $title = Validators::text($input['title'] ?? null, 255);
        if ($title === null) {
            $errors['title'] = 'Enter a title (up to 255 characters).';
        }
        $companyId = Validators::positiveInt($input['company_id'] ?? null);
        $company = $companyId === null ? null : Company::find($companyId);
        if ($company === null || (bool) $company['is_studio'] || $company['status'] === 'archived') {
            $errors['company_id'] = 'Choose the client this work was done for.';
        } elseif ($existing !== null && (int) $existing['company_id'] !== $companyId
            && Project::activeConsent((int) $existing['id']) !== null) {
            // Consent was given by the original client; moving the project would misattribute it.
            $errors['company_id'] = 'This project has active consent from its client, so its client cannot be changed.';
        }
        $categoryId = null;
        if (($input['gallery_category_id'] ?? '') !== '') {
            $categoryId = Validators::positiveInt($input['gallery_category_id']);
            if ($categoryId === null || !Database::fetchValue('SELECT 1 FROM gallery_categories WHERE id = :id', ['id' => $categoryId])) {
                $errors['gallery_category_id'] = 'Choose a valid category.';
            }
        }
        $summary = Validators::optionalText($input['summary'] ?? null, 500);
        if ($summary === false) {
            $errors['summary'] = 'The summary can be up to 500 characters.';
        }
        $caseStudy = Validators::optionalText($input['case_study'] ?? null, 20000);
        if ($caseStudy === false) {
            $errors['case_study'] = 'The case study can be up to 20,000 characters.';
        }
        $completedOn = null;
        if (($input['completed_on'] ?? '') !== '') {
            $completedOn = Validators::date($input['completed_on']);
            if ($completedOn === null || $completedOn > gmdate('Y-m-d', time() + 86400)) {
                $errors['completed_on'] = 'Enter a valid completion date that is not in the future.';
            }
        }
        $specifications = self::parseSpecifications($input, $errors);

        if ($existing !== null && $existing['gallery_status'] === 'published' && ($summary === null || $summary === false)) {
            $errors['summary'] = 'A published project needs a summary. Unpublish it first to remove the summary.';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        return Database::transaction(static function () use ($existing, $title, $companyId, $categoryId, $summary, $caseStudy, $completedOn, $specifications, $actorId): int {
            $values = ['company_id' => $companyId, 'gallery_category_id' => $categoryId, 'title' => $title,
                       'summary' => $summary, 'case_study' => $caseStudy, 'completed_on' => $completedOn];
            if ($existing === null) {
                $projectId = Database::insert(
                    'INSERT INTO projects (company_id, gallery_category_id, title, slug, summary, case_study, completed_on, created_by)
                     VALUES (:company_id, :gallery_category_id, :title, :slug, :summary, :case_study, :completed_on, :created_by)',
                    $values + ['slug' => self::uniqueSlug($title), 'created_by' => $actorId]
                );
                AuditLog::record('project.created', 'project', $projectId, ['company_id' => $companyId]);
            } else {
                $projectId = (int) $existing['id'];
                // The slug stays fixed after creation so shared links keep working.
                Database::execute(
                    'UPDATE projects SET company_id = :company_id, gallery_category_id = :gallery_category_id, title = :title,
                            summary = :summary, case_study = :case_study, completed_on = :completed_on
                     WHERE id = :id',
                    $values + ['id' => $projectId]
                );
                AuditLog::record('project.updated', 'project', $projectId);
            }
            Database::execute('DELETE FROM project_specifications WHERE project_id = :id', ['id' => $projectId]);
            foreach ($specifications as $position => [$label, $value]) {
                Database::execute(
                    'INSERT INTO project_specifications (project_id, label, value, sort_order) VALUES (:project_id, :label, :value, :sort_order)',
                    ['project_id' => $projectId, 'label' => $label, 'value' => $value, 'sort_order' => $position]
                );
            }
            return $projectId;
        });
    }

    /**
     * Store uploaded images for a project. Every image needs alt text, used as its description
     * for screen readers and when the image cannot load.
     *
     * @return int number of images added
     * @throws ValidationException|UploadException
     */
    public static function addImages(int $projectId, ?array $field, mixed $altText, int $actorId): int
    {
        $project = Project::find($projectId);
        if ($project === null) {
            throw ValidationException::single('', 'This project no longer exists.');
        }
        $alt = Validators::text($altText, 255);
        if ($alt === null) {
            throw ValidationException::single('alt_text', 'Describe the image(s) in a few words (up to 255 characters) for people who cannot see them.');
        }
        $uploads = FileStorage::uploadsFrom($field, 'gallery');
        if ($uploads === []) {
            throw ValidationException::single('images', 'Choose at least one image.');
        }

        // Validate and store every file before writing any record, so one bad file adds nothing.
        $stored = [];
        try {
            foreach ($uploads as $upload) {
                $stored[] = FileStorage::store($upload, 'gallery', 'gallery');
            }
            Database::transaction(static function () use ($project, $stored, $alt, $actorId): void {
                $nextPosition = (int) Database::fetchValue(
                    'SELECT COALESCE(MAX(sort_order) + 1, 0) FROM project_images WHERE project_id = :id',
                    ['id' => $project['id']]
                );
                foreach ($stored as $file) {
                    $fileId = Database::insert(
                        "INSERT INTO files (company_id, project_id, category, title, original_name, storage_path, mime_type, size_bytes, sha256, client_visible, uploaded_by)
                         VALUES (:company_id, :project_id, 'gallery_image', :title, :original_name, :storage_path, :mime_type, :size_bytes, :sha256, TRUE, :uploaded_by)",
                        ['company_id' => $project['company_id'], 'project_id' => $project['id'], 'title' => $alt, 'uploaded_by' => $actorId] + $file
                    );
                    Database::execute(
                        'INSERT INTO project_images (project_id, file_id, alt_text, sort_order) VALUES (:project_id, :file_id, :alt_text, :sort_order)',
                        ['project_id' => $project['id'], 'file_id' => $fileId, 'alt_text' => $alt, 'sort_order' => $nextPosition++]
                    );
                    AuditLog::record('file.uploaded', 'file', $fileId, ['category' => 'gallery_image', 'project_id' => (int) $project['id']]);
                }
            });
        } catch (Throwable $exception) {
            foreach ($stored as $file) {
                FileStorage::discard($file['storage_path']);
            }
            throw $exception;
        }
        return count($stored);
    }

    /** @throws ValidationException */
    public static function updateImage(int $projectId, int $imageId, mixed $altText, mixed $caption, mixed $sortOrder): void
    {
        $alt = Validators::text($altText, 255);
        $captionText = Validators::optionalText($caption, 255);
        $position = Validators::integer($sortOrder);
        if ($alt === null || $captionText === false || $position === null || $position < 0 || $position > 999) {
            throw ValidationException::single('', 'Each image needs a description (up to 255 characters); captions can be up to 255 characters; order is a number from 0 to 999.');
        }
        $changed = Database::execute(
            'UPDATE project_images SET alt_text = :alt, caption = :caption, sort_order = :sort_order WHERE id = :id AND project_id = :project_id',
            ['alt' => $alt, 'caption' => $captionText, 'sort_order' => $position, 'id' => $imageId, 'project_id' => $projectId]
        );
        if ($changed === 0 && !Database::fetchValue('SELECT 1 FROM project_images WHERE id = :id AND project_id = :project_id', ['id' => $imageId, 'project_id' => $projectId])) {
            throw ValidationException::single('', 'This image is no longer part of the project.');
        }
    }

    /**
     * Take an image off a project. The file record is soft-deleted and the stored file kept,
     * in line with the rule that file history is never destroyed.
     *
     * @throws ValidationException
     */
    public static function removeImage(int $projectId, int $imageId, int $actorId): void
    {
        Database::transaction(static function () use ($projectId, $imageId, $actorId): void {
            $image = Database::fetchOne(
                'SELECT pi.id, pi.file_id, p.gallery_status FROM project_images pi JOIN projects p ON p.id = pi.project_id
                 WHERE pi.id = :id AND pi.project_id = :project_id FOR UPDATE',
                ['id' => $imageId, 'project_id' => $projectId]
            );
            if ($image === null) {
                throw ValidationException::single('', 'This image is no longer part of the project.');
            }
            if ($image['gallery_status'] === 'published' && count(Project::images($projectId)) <= 1) {
                throw ValidationException::single('', 'A published project needs at least one image. Unpublish it first, or add another image.');
            }
            Database::execute('DELETE FROM project_images WHERE id = :id', ['id' => $imageId]);
            Database::execute(
                "UPDATE files SET deleted_at = UTC_TIMESTAMP(), deleted_by = :actor, delete_reason = 'Removed from gallery project' WHERE id = :id",
                ['actor' => $actorId, 'id' => $image['file_id']]
            );
            AuditLog::record('file.deleted', 'file', (int) $image['file_id'], ['reason' => 'removed from gallery project', 'project_id' => $projectId]);
        });
    }

    /** Reasons the project cannot be published yet; empty when it can. */
    public static function publishBlockers(array $project): array
    {
        $blockers = [];
        if (Project::activeConsent((int) $project['id']) === null) {
            $blockers[] = 'The client has not given consent to show this project.';
        }
        if (Project::images((int) $project['id']) === []) {
            $blockers[] = 'Add at least one image.';
        }
        if (trim((string) $project['summary']) === '') {
            $blockers[] = 'Write a short summary.';
        }
        return $blockers;
    }

    /** @throws ValidationException */
    public static function publish(int $projectId, int $actorId): void
    {
        Database::transaction(static function () use ($projectId, $actorId): void {
            // Locks the project so a concurrent consent withdrawal waits for this decision.
            $project = Database::fetchOne('SELECT * FROM projects WHERE id = :id FOR UPDATE', ['id' => $projectId]);
            if ($project === null) {
                throw ValidationException::single('', 'This project no longer exists.');
            }
            if ($project['gallery_status'] === 'published') {
                return;
            }
            $blockers = self::publishBlockers($project);
            if ($blockers !== []) {
                throw ValidationException::single('', 'It cannot be published yet: ' . implode(' ', $blockers));
            }
            Database::execute(
                "UPDATE projects SET gallery_status = 'published', published_at = UTC_TIMESTAMP(), published_by = :actor WHERE id = :id",
                ['actor' => $actorId, 'id' => $projectId]
            );
            AuditLog::record('project.published', 'project', $projectId);
        });
    }

    /** Take a project out of the gallery. Called directly by staff and on consent withdrawal. */
    public static function unpublish(int $projectId, string $reason, ?int $actorId = null): bool
    {
        $changed = Database::execute(
            "UPDATE projects SET gallery_status = 'private' WHERE id = :id AND gallery_status = 'published'",
            ['id' => $projectId]
        );
        if ($changed > 0) {
            AuditLog::record('project.unpublished', 'project', $projectId, ['reason' => $reason], $actorId);
        }
        return $changed > 0;
    }

    /** Specification rows come in as spec_label[] / spec_value[]; blank rows are ignored. */
    private static function parseSpecifications(array $input, array &$errors): array
    {
        $labels = is_array($input['spec_label'] ?? null) ? array_values($input['spec_label']) : [];
        $values = is_array($input['spec_value'] ?? null) ? array_values($input['spec_value']) : [];
        $rows = [];
        foreach ($labels as $index => $rawLabel) {
            $rawValue = $values[$index] ?? '';
            if (!is_string($rawLabel) || !is_string($rawValue)) {
                continue;
            }
            if (trim($rawLabel) === '' && trim($rawValue) === '') {
                continue;
            }
            $label = Validators::text($rawLabel, 100);
            $value = Validators::text($rawValue, 255);
            if ($label === null || $value === null) {
                $errors['specifications'] = 'Each specification needs a label (up to 100 characters) and a value (up to 255 characters).';
                continue;
            }
            $rows[] = [$label, $value];
        }
        if (count($rows) > self::MAX_SPECIFICATIONS) {
            $errors['specifications'] = 'A project can have up to ' . self::MAX_SPECIFICATIONS . ' specifications.';
        }
        return $rows;
    }

    private static function uniqueSlug(string $title): string
    {
        $base = Validators::slug($title, 180);
        $slug = $base;
        for ($suffix = 2; Database::fetchValue('SELECT 1 FROM projects WHERE slug = :slug', ['slug' => $slug]); $suffix++) {
            $slug = $base . '-' . $suffix;
        }
        return $slug;
    }
}
