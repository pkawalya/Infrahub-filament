<?php

namespace App\Services\Obligations;

use App\Models\CdeProject;
use App\Support\RecordUrl;
use Illuminate\Support\Facades\Schema;

/**
 * The kinds of record a project can REQUIRE on a schedule, and where to
 * find them: table + the date column that says which period a record
 * covers. Adding a type here makes it available to every project.
 */
class RecordTypes
{
    public const TYPES = [
        'daily_diary' => ['label' => 'Daily site diary', 'table' => 'daily_site_diaries', 'date' => 'diary_date', 'page' => 'resource:daily-site-diaries', 'frequency' => 'daily', 'role' => 'main_contractor'],
        'daily_log' => ['label' => 'Daily site log', 'table' => 'daily_site_logs', 'date' => 'log_date', 'page' => 'module-field-management', 'frequency' => 'daily', 'role' => 'main_contractor'],
        'crew_attendance' => ['label' => 'Crew attendance register', 'table' => 'crew_attendance', 'date' => 'attendance_date', 'page' => 'module-field-management', 'frequency' => 'daily', 'role' => 'main_contractor'],
        'safety_inspection' => ['label' => 'Safety inspection', 'table' => 'safety_inspections', 'date' => 'completed_date', 'page' => 'module-sheq', 'frequency' => 'weekly', 'role' => 'supervisor'],
        'toolbox_talk' => ['label' => 'Toolbox talk', 'table' => 'toolbox_talks', 'date' => 'conducted_date', 'page' => 'module-sheq', 'frequency' => 'weekly', 'role' => 'main_contractor'],
        'payment_certificate' => ['label' => 'Payment certificate', 'table' => 'payment_certificates', 'date' => 'submitted_date', 'page' => 'resource:payment-certificates', 'frequency' => 'monthly', 'role' => 'main_contractor'],
        'progress_update' => ['label' => 'Progress update', 'table' => 'progress_updates', 'date' => 'update_date', 'page' => 'module-planning-progress', 'frequency' => 'weekly', 'role' => 'consultant'],
    ];

    public static function get(string $key): ?array
    {
        return self::TYPES[$key] ?? null;
    }

    /** key => label, only for types whose table exists. */
    public static function options(): array
    {
        return collect(self::TYPES)
            ->filter(fn ($t) => Schema::hasTable($t['table']))
            ->map(fn ($t) => $t['label'])
            ->all();
    }

    /** Where people go to add the missing record. */
    public static function addUrl(string $key, CdeProject $project): string
    {
        $page = self::TYPES[$key]['page'] ?? null;

        if ($page && str_starts_with($page, 'resource:')) {
            return url('/app/'.substr($page, 9));
        }

        return RecordUrl::module($project, $page);
    }
}
