<?php

/*
|--------------------------------------------------------------------------
| Company (tenant) self-service backup & restore
|--------------------------------------------------------------------------
| Each company can snapshot its own records + files and roll back to a
| snapshot. This is separate from spatie/laravel-backup, which backs up
| the whole platform for disaster recovery.
|
| See App\Services\CompanyBackup\* for how ownership is resolved.
*/

return [

    // Disk where archives are kept. Private — never web-served.
    'disk' => env('COMPANY_BACKUP_DISK', 'company_backups'),

    // Folder on that disk; archives land in {root}/{company_id}/.
    'root' => 'archives',

    // Folder on that disk for archives uploaded by company admins.
    'upload_dir' => 'incoming',

    // Disks scanned for tenant files (uploads use `documents` and `public`).
    'file_disks' => ['documents', 'public'],

    // Archives kept per company, per type. Older ones are pruned.
    'retention' => [
        'manual' => 10,
        'scheduled' => 7,
        'pre_restore' => 3,
        'uploaded' => 3,
    ],

    // Nightly automatic backup of every active company.
    'scheduled' => env('COMPANY_BACKUP_SCHEDULED', true),

    // Largest archive a company admin may upload for restore (MB).
    // Also bounded by livewire.temporary_file_upload.rules (100 MB today);
    // larger archives can be restored by platform staff via `company:restore`.
    'max_upload_mb' => env('COMPANY_BACKUP_MAX_UPLOAD_MB', 100),

    /*
    | Tables never exported or overwritten by a company restore.
    | Tables that don't trace back to a company are skipped automatically;
    | list here the ones that DO, but must stay under live control:
    | identity, security tokens, billing/entitlements, audit trails.
    */
    'excluded_tables' => [
        // Framework / platform
        'migrations', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs',
        'sessions', 'password_reset_tokens', 'personal_access_tokens', 'notifications',
        'permissions', 'modules', 'subscriptions', 'companies', 'blocked_ips',
        'model_has_permissions', 'company_backups',

        // Read again from the files by documents:index
        'cde_document_indexes', 'cde_document_pages',

        // Identity & access — users are handled separately (insert-only)
        'users', 'password_history', 'login_activities', 'company_user',
        'user_invitations', 'project_invitations', 'document_shares',

        // Billing & entitlements — set by the platform, not the tenant
        'billing_records', 'company_module_access',

        // Audit trails must not be rewritable by the audited party: a restore
        // neither deletes nor re-inserts them, so the history of what happened
        // after the backup (including the restore itself) survives.
        'api_audit_logs', 'cde_activity_logs', 'stage_audit_logs', 'inventory_audit_logs',
        'workflow_logs', 'bid_stage_transitions', 'tender_stage_transitions',
    ],

    // User columns never written into an archive.
    'user_secret_columns' => [
        'password', 'remember_token', 'google_id', 'two_factor_secret',
        'two_factor_recovery_codes', 'app_authentication_secret',
    ],

    // Column names treated as possible file references when collecting files.
    // Deliberately narrow (no "document", which matches document_number etc.):
    // a referenced path is only a candidate; ownership is verified separately.
    'file_column_pattern' => '/(^|_)(file|files|file_path|path|image|images|photo|photos|attachment|attachments|logo|avatar|receipt|signature|thumbnail)$/',

    /*
    | Legacy upload folders shared by all companies, keyed by the ONE column
    | that writes there ("table.column" => folder). A file in these folders is
    | backed up only when (a) it is referenced from that exact column of a
    | row this company owns and (b) no row of any other company references it
    | in any of these columns. Restore never writes outside companies/{id}/
    | and these folders. `company-files:relocate-shared` moves the files under
    | companies/{id}/, after which this list can be emptied.
    */
    'shared_upload_columns' => [
        'assets.image' => 'assets/images',
        'tender_bids.document_path' => 'bid-documents',
        'drawing_revisions.file_path' => 'drawings',
        'equipment_fuel_logs.receipt_path' => 'fuel-receipts',
        'daily_site_diaries.photos' => 'site-diary-photos',
        'tenders.document_path' => 'tender-documents',
    ],
];
