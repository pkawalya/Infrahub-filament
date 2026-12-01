<?php

use App\Models\CdeProject;
use App\Models\Company;
use App\Models\ProjectSuggestion;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;

uses(DatabaseTransactions::class);

beforeEach(function () {
    $this->company = Company::create([
        'name' => 'Suggestion Test Company',
        'slug' => 'suggestion-test-company',
        'is_active' => true,
    ]);

    $this->user = User::create([
        'company_id' => $this->company->id,
        'name' => 'John Field Worker',
        'email' => 'john@suggestiontest.com',
        'password' => bcrypt('password'),
        'user_type' => 'user',
        'is_active' => true,
    ]);

    $this->project = CdeProject::create([
        'company_id' => $this->company->id,
        'name' => 'Highway Construction Alpha',
        'code' => 'PRJ-HW-01',
    ]);
});

test('can create project-specific suggestion', function () {
    $suggestion = ProjectSuggestion::create([
        'company_id' => $this->company->id,
        'cde_project_id' => $this->project->id,
        'user_id' => $this->user->id,
        'title' => 'Add extra safety signages at Gate 2',
        'content' => 'High truck traffic requires additional warning signs.',
        'category' => 'safety',
        'status' => 'submitted',
    ]);

    $this->assertDatabaseHas('project_suggestions', [
        'id' => $suggestion->id,
        'company_id' => $this->company->id,
        'cde_project_id' => $this->project->id,
        'category' => 'safety',
    ]);

    expect($suggestion->cde_project_id)->toBe($this->project->id);
    expect($suggestion->project->name)->toBe('Highway Construction Alpha');
});

test('can create company-wide general suggestion without project context', function () {
    $suggestion = ProjectSuggestion::create([
        'company_id' => $this->company->id,
        'cde_project_id' => null,
        'user_id' => $this->user->id,
        'title' => 'Company-wide weekly safety newsletter',
        'content' => 'Distribute a weekly digest to all site engineers.',
        'category' => 'innovation',
        'status' => 'submitted',
    ]);

    $this->assertDatabaseHas('project_suggestions', [
        'id' => $suggestion->id,
        'company_id' => $this->company->id,
        'cde_project_id' => null,
        'category' => 'innovation',
    ]);

    expect($suggestion->cde_project_id)->toBeNull();
    expect($suggestion->project)->toBeNull();
});

// ─── Suggestion box per company ───────────────────────────────────────

function suggestionAdmin(Company $company, string $tag): User
{
    return User::create([
        'company_id' => $company->id, 'name' => "Admin {$tag}", 'email' => "admin_{$tag}_".uniqid().'@suggestiontest.com',
        'password' => bcrypt('x'), 'user_type' => 'company_admin', 'is_active' => true,
    ]);
}

test('suggestion box is only available to companies that enabled it', function () {
    expect(ProjectSuggestion::availableTo($this->user))->toBeFalse();

    $this->company->enableModule('suggestion_box');
    expect(ProjectSuggestion::availableTo($this->user->fresh()))->toBeTrue();

    $super = User::create(['name' => 'Super', 'email' => 'super_'.uniqid().'@suggestiontest.com', 'password' => bcrypt('x'), 'user_type' => 'super_admin', 'is_active' => true]);
    expect(ProjectSuggestion::availableTo($super))->toBeFalse();
    expect(ProjectSuggestion::availableTo(null))->toBeFalse();
});

test('floating box refuses submissions when the company has not enabled it', function () {
    $this->actingAs($this->user);

    Livewire\Livewire::test(App\Livewire\FloatingSuggestionBox::class)
        ->set('content', 'Please add more water points on site.')
        ->call('submit');

    expect(ProjectSuggestion::where('company_id', $this->company->id)->count())->toBe(0);

    $this->company->enableModule('suggestion_box');

    Livewire\Livewire::test(App\Livewire\FloatingSuggestionBox::class)
        ->set('content', 'Please add more water points on site.')
        ->call('submit');

    expect(ProjectSuggestion::where('company_id', $this->company->id)->count())->toBe(1);
});

test('floating box cannot file a suggestion against another company project', function () {
    $other = Company::create(['name' => 'Other Co', 'slug' => 'other-co-'.uniqid(), 'is_active' => true]);
    $otherProject = CdeProject::withoutGlobalScopes()->create(['company_id' => $other->id, 'name' => 'Other project', 'code' => 'OTH-'.uniqid()]);
    $this->company->enableModule('suggestion_box');
    $this->actingAs($this->user);

    Livewire\Livewire::test(App\Livewire\FloatingSuggestionBox::class)
        ->set('content', 'Trying to post into another company.')
        ->set('projectId', $otherProject->id)
        ->call('submit');

    expect(ProjectSuggestion::withoutGlobalScopes()->where('cde_project_id', $otherProject->id)->exists())->toBeFalse();
});

test('company-wide suggestions notify that company admins only', function () {
    $adminA = suggestionAdmin($this->company, 'a');
    $other = Company::create(['name' => 'Other Co', 'slug' => 'other-co-'.uniqid(), 'is_active' => true]);
    $adminB = suggestionAdmin($other, 'b');

    ProjectSuggestion::create([
        'company_id' => $this->company->id, 'cde_project_id' => null,
        'content' => 'Quarterly safety awards for crews.', 'category' => 'general', 'status' => 'new', 'is_anonymous' => true,
    ]);

    expect(Illuminate\Support\Facades\DB::table('notifications')->where('notifiable_id', $adminA->id)->count())->toBe(1);
    expect(Illuminate\Support\Facades\DB::table('notifications')->where('notifiable_id', $adminB->id)->count())->toBe(0);
});

test('suggestions list is hidden for companies without the suggestion box', function () {
    $admin = suggestionAdmin($this->company, 'list');
    Filament\Facades\Filament::setCurrentPanel('app');
    $this->actingAs($admin);

    expect(App\Filament\App\Resources\ProjectSuggestionResource::canAccess())->toBeFalse();

    $this->company->enableModule('suggestion_box');
    expect(App\Filament\App\Resources\ProjectSuggestionResource::canAccess())->toBeTrue();
});
