<?php

namespace App\Http\Middleware;

use App\Filament\App\Resources\CdeProjectResource;
use App\Support\RecordUrl;
use Closure;
use Filament\Facades\Filament;
use Filament\Navigation\NavigationBuilder;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * People with the "External" access level reach their projects and their own
 * account, nothing else. Everything not listed here is refused, so a new
 * company page is closed to them without extra code.
 */
class KeepExternalPeopleInProjects
{
    /** Panel routes, after "filament.app.". */
    public const ALLOWED = [
        'auth.*',
        'resources.cde-projects.*',
        'pages.active-sessions',
        'pages.change-password',
        'pages.system-settings', // display preferences
    ];

    public const REFUSED = ['resources.cde-projects.create', 'resources.cde-projects.edit'];

    public function handle(Request $request, Closure $next): Response
    {
        $external = (bool) $request->user()?->isExternal();

        // The mobile and offline API works on company-wide lists.
        if ($request->is('api/*')) {
            abort_if($external && ! $request->is('api/v1/auth/*'), 403, 'Not available for external people. Use the web app.');

            return $next($request);
        }

        Filament::getCurrentPanel()?->navigation($external
            ? fn (NavigationBuilder $builder) => $builder->items(CdeProjectResource::getNavigationItems())
            : true);

        if (! $external) {
            return $next($request);
        }

        $route = Str::after((string) $request->route()?->getName(), 'filament.app.');

        if ($route === 'pages.dashboard') {
            $projects = CdeProjectResource::getEloquentQuery()->limit(2)->get();

            return redirect()->to($projects->count() === 1
                ? CdeProjectResource::getUrl('view', ['record' => $projects->first()])
                : CdeProjectResource::getUrl());
        }

        // Emails link tasks, variations, … to their company page: open the same record in the project.
        if (preg_match('/\.(view|edit)$/', $route) && ! Str::is(self::ALLOWED, $route) && $url = $this->projectPageOf($request)) {
            return redirect()->to($url);
        }

        abort_unless(Str::is(self::ALLOWED, $route) && ! Str::is(self::REFUSED, $route), 403, 'This page is only for people in the company.');

        return $next($request);
    }

    private function projectPageOf(Request $request): ?string
    {
        $page = Str::before((string) $request->route()->getAction('uses'), '@');
        if (! is_subclass_of($page, \Filament\Resources\Pages\Page::class)) {
            return null;
        }

        // Found through the visibility rules, so only a record they may see redirects.
        $record = $page::getResource()::resolveRecordRouteBinding($request->route()->originalParameter('record'));
        $url = $record?->getAttribute('cde_project_id') ? RecordUrl::for($record) : null;

        return $url && str_contains($url, '/cde-projects/') ? $url : null;
    }
}
