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
    'disk' => env('COMPANY_BACKUP_DISK', 'local'),

    // Folder on that disk; archives land in {root}/{company_id}/.
    'root' => 'company-backups',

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

        // Identity & access — users are handled separately (insert-only)
        'users', 'password_history', 'login_activities', 'company_user',
        'user_invitations', 'project_invitations', 'document_shares',

        // Billing & entitlements — set by the platform, not the tenant
        'billing_records', 'company_module_access',

        // Audit trails must not be rewritable by the audited party
        'api_audit_logs',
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
    | Legacy upload folders shared by all companies (files not yet under
    | companies/{id}/). A file here is backed up only if the company's rows
    | reference it AND no other company's row does. Restore never writes
    | outside companies/{id}/ and these folders.
    */
    'shared_upload_dirs' => [
        'assets/images', 'bid-documents', 'drawings', 'fuel-receipts',
        'site-diary-photos', 'tender-documents',
    ],
];
