<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * API TENANT ISOLATION — every /api/v1 route, generated from the route table.
 *
 * Company B's records all carry a unique marker string. Acting as company
 * A's admin (who passes every module-permission check, so requests reach the
 * controllers), we call every route:
 *   - list routes          must never return the marker;
 *   - routes with B's ids  must refuse (403/404/422) and never return it;
 *   - write routes         must also leave B's rows untouched.
 *
 * New routes are covered automatically. A route whose parameter isn't
 * mapped in PARAMS fails the test, so it can't silently go untested.
 */
class ApiTenantIsolationTest extends TestCase
{
    use DatabaseTransactions;

    /** Route parameter => table holding that record. */
    protected const PARAMS = [
        'project' => 'cde_projects',
        'document' => 'cde_documents',
        'rfi' => 'rfis',
        'submittal' => 'submittals',
        'workOrder' => 'work_orders',
        'task' => 'tasks',
        'diary' => 'daily_site_diaries',
        'report' => 'daily_site_diaries',
        'attendance' => 'crew_attendance',
        'ncr' => 'ncrs',
        'incident' => 'safety_incidents',
        'submission' => 'document_submissions',
        'boq' => 'boqs',
        'changeOrder' => 'change_orders',
        'paymentCertificate' => 'payment_certificates',
    ];

    /** Extra company-B data that only appears in list endpoints. */
    protected const LIST_ONLY = ['equipment_allocations', 'equipment_fuel_logs', 'employees'];

    /** Routes that are not tenant data (auth, token management). */
    protected const SKIP = ['api/v1/auth/', 'api/v1/health'];

    protected string $marker;

    protected User $adminA;

    protected int $projectA;

    protected int $companyB;

    protected int $userB;

    /** table => B's row id */
    protected array $bRows = [];

    protected function setUp(): void
    {
        parent::setUp();

        // This test fires every route in one go; the per-minute API throttle is not under test.
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);

        $this->marker = 'LEAKB'.Str::upper(Str::random(10));
        $s = uniqid();

        $companyA = Company::create(['name' => "Api A {$s}", 'code' => "APA{$s}", 'status' => 'active', 'is_active' => true]);
        $companyB = Company::create(['name' => "Api B {$s}", 'code' => "APB{$s}", 'status' => 'active', 'is_active' => true]);
        $this->companyB = $companyB->id;

        $this->adminA = User::create(['name' => 'API admin A', 'email' => "api_a_{$s}@test.com", 'password' => bcrypt('x'), 'company_id' => $companyA->id, 'user_type' => 'company_admin', 'is_active' => true]);
        $this->userB = User::create(['name' => "B {$this->marker}", 'email' => "api_b_{$s}@test.com", 'password' => bcrypt('x'), 'company_id' => $companyB->id, 'user_type' => 'company_admin', 'is_active' => true])->id;

        $this->projectA = DB::table('cde_projects')->insertGetId(['company_id' => $companyA->id, 'name' => 'A project', 'code' => "AP{$s}", 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);

        foreach ([...array_values(self::PARAMS), ...self::LIST_ONLY] as $table) {
            $this->companyBRow($table);
        }
    }

    public function test_list_routes_never_return_another_companys_data(): void
    {
        $this->actingAs($this->adminA, 'sanctum');

        foreach ($this->routes('GET') as $uri) {
            if (str_contains($uri, '{')) {
                continue;
            }

            $response = $this->getJson('/'.$uri);

            $this->assertStringNotContainsString($this->marker, $response->getContent(), "GET {$uri} leaked company B data");
            $this->assertLessThan(500, $response->status(), "GET {$uri} errored: ".Str::limit($response->getContent(), 300));
        }
    }

    public function test_routes_refuse_another_companys_record_ids(): void
    {
        $this->actingAs($this->adminA, 'sanctum');

        foreach (['GET', 'POST', 'PUT', 'PATCH', 'DELETE'] as $method) {
            foreach ($this->routes($method) as $uri) {
                if (! str_contains($uri, '{')) {
                    continue;
                }

                // Variant 1: every id is B's. Variant 2: A's own project, B's child record.
                $variants = [$this->fill($uri, false)];
                if (str_contains($uri, '{project}') && substr_count($uri, '{') > 1) {
                    $variants[] = $this->fill($uri, true);
                }

                foreach ($variants as $url) {
                    $before = $this->snapshotB();
                    $response = $this->json($method, '/'.$url, ['title' => 'x', 'name' => 'x', 'status' => 'closed', 'progress' => 100]);

                    $this->assertContains($response->status(), [401, 403, 404, 405, 422], "{$method} {$url} returned {$response->status()} for another company's record: ".Str::limit($response->getContent(), 300));
                    $this->assertStringNotContainsString($this->marker, $response->getContent(), "{$method} {$url} leaked company B data");
                    $this->assertSame($before, $this->snapshotB(), "{$method} {$url} modified company B data");
                }
            }
        }
    }

    // ─── Helpers ────────────────────────────────────────────────────

    protected function routes(string $method): array
    {
        $uris = [];
        foreach (Route::getRoutes() as $route) {
            $uri = $route->uri();
            if (! str_starts_with($uri, 'api/v1/') || ! in_array($method, $route->methods(), true)) {
                continue;
            }
            foreach (self::SKIP as $skip) {
                if (str_starts_with($uri, $skip)) {
                    continue 2;
                }
            }
            $uris[] = $uri;
        }

        return $uris;
    }

    protected function fill(string $uri, bool $ownProject): string
    {
        return preg_replace_callback('/\{(\w+)\??\}/', function ($m) use ($uri, $ownProject) {
            $param = $m[1];
            if ($ownProject && $param === 'project') {
                return (string) $this->projectA;
            }
            if ($param === 'index') {
                return '0'; // position in a list, not a record
            }
            $this->assertArrayHasKey($param, self::PARAMS, "Route {$uri}: map parameter {{$param}} in ApiTenantIsolationTest::PARAMS");

            return (string) $this->bRows[self::PARAMS[$param]];
        }, $uri);
    }

    /** Fingerprint of every company-B row we seeded (detects any write). */
    protected function snapshotB(): array
    {
        $snap = [];
        foreach ($this->bRows as $table => $id) {
            $snap[$table] = md5(json_encode(DB::table($table)->where('id', $id)->first()));
        }

        return $snap;
    }

    /**
     * Insert a company-B row into $table, filling every required column.
     * Text columns carry the marker so any leak is detectable.
     */
    protected function companyBRow(string $table): int
    {
        if (isset($this->bRows[$table])) {
            return $this->bRows[$table];
        }

        $foreign = [];
        foreach (Schema::getForeignKeys($table) as $fk) {
            if (count($fk['columns']) === 1) {
                $foreign[$fk['columns'][0]] = $fk['foreign_table'];
            }
        }

        $row = [];
        foreach (Schema::getColumns($table) as $col) {
            $name = $col['name'];
            if ($col['auto_increment'] || in_array($name, ['created_at', 'updated_at', 'deleted_at'], true)) {
                continue;
            }

            if ($name === 'company_id') {
                $row[$name] = $this->companyB;
            } elseif (isset($foreign[$name])) {
                $parent = $foreign[$name];
                if ($parent === 'users') {
                    $row[$name] = $this->userB;
                } elseif ($parent === 'companies') {
                    $row[$name] = $this->companyB;
                } elseif ($parent !== $table && ($parent === 'cde_projects' || ! $col['nullable'])) {
                    $row[$name] = $this->companyBRow($parent);
                }
            } elseif (! $col['nullable'] && $col['default'] === null) {
                $row[$name] = $this->dummy($col);
            } elseif (in_array($name, ['name', 'title', 'subject', 'description', 'notes', 'remarks', 'question', 'summary'], true)) {
                $row[$name] = Str::limit($this->marker.' '.$name, $this->length($col) ?? 255, '');
            }
        }

        $row['created_at'] = now();
        $row['updated_at'] = now();

        return $this->bRows[$table] = DB::table($table)->insertGetId($row);
    }

    protected function dummy(array $col): mixed
    {
        $type = $col['type_name'];

        if ($type === 'enum') {
            preg_match("/'([^']*)'/", $col['type'], $m);

            return $m[1];
        }

        return match (true) {
            in_array($type, ['int', 'bigint', 'smallint', 'mediumint', 'decimal', 'double', 'float'], true) => 1,
            $type === 'tinyint' => 0,
            $type === 'date' => now()->toDateString(),
            in_array($type, ['datetime', 'timestamp'], true) => now(),
            $type === 'time' => '08:00:00',
            $type === 'year' => (int) now()->format('Y'),
            $type === 'json' => '[]',
            default => Str::limit($this->marker.'-'.Str::random(4), $this->length($col) ?? 255, ''),
        };
    }

    protected function length(array $col): ?int
    {
        return preg_match('/\((\d+)\)/', $col['type'], $m) ? (int) $m[1] : null;
    }
}
