<?php

namespace App\Services\Collaboration;

use App\Models\CdeActivityLog;
use App\Models\CdeDocument;
use App\Models\CdeProject;
use App\Models\ProjectParty;
use App\Models\Transmittal;
use App\Models\TransmittalItem;
use App\Models\User;
use App\Services\HandOff\HandOffTracker;
use App\Services\ProjectStandards;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Distribution by purpose: choosing why documents are being issued ("For
 * review", "For construction"…) decides which parties receive them. One
 * transmittal per receiving party is created and sent, its people are told
 * (with a one-click "acknowledge" link) and, where a reply is expected, a
 * response date is set. Rules live in Setup → Workflows & responsibilities
 * (company) and each project's Settings (own rules).
 */
class DistributionService
{
    /** Purposes that expect a reply, and the time limit that sets the reply date. */
    public const RESPONSE_LIMITS = ['for_review' => 'submittal_review', 'for_approval' => 'submittal_review'];

    public function __construct(protected ProjectStandards $standards, protected ActionNotifier $notifier) {}

    /** @return array<string, array{roles: list<string>, days: ?int}> */
    public function rules(CdeProject $project): array
    {
        return $this->standards->forProject($project)['distribution'];
    }

    /** Parties that a purpose sends to on this project (never auditors, never the sender's own party). */
    public function recipients(CdeProject $project, string $purpose, ?User $sender = null): Collection
    {
        $roles = $this->rules($project)[$purpose]['roles'] ?? [];
        $own = $sender ? app(HandOffTracker::class)->userPartyIds($project, $sender) : [];

        return ProjectParty::withoutGlobalScopes()->where('cde_project_id', $project->id)
            ->whereIn('role', $roles)->where('role', '!=', 'auditor')
            ->whereNotIn('id', $own)->orderBy('name')->get();
    }

    /**
     * Issue documents for a purpose: one sent transmittal per receiving party.
     *
     * @param  iterable<int>  $documentIds
     * @param  list<int>|null  $partyIds  null = the purpose's rule decides
     * @return Collection<int, Transmittal>
     */
    public function distribute(CdeProject $project, iterable $documentIds, string $purpose, User $by, ?string $note = null, ?array $partyIds = null, ?string $subject = null): Collection
    {
        if (! isset(Transmittal::$purposes[$purpose])) {
            throw new \DomainException('Unknown purpose.');
        }
        $docs = CdeDocument::withoutGlobalScopes()->where('cde_project_id', $project->id)
            ->whereIn('id', collect($documentIds)->map(fn ($id) => (int) $id)->all())->get(['id', 'document_number', 'title', 'revision']);
        if ($docs->isEmpty()) {
            throw new \DomainException('Choose at least one document.');
        }

        $parties = $partyIds === null
            ? $this->recipients($project, $purpose, $by)
            : ProjectParty::withoutGlobalScopes()->where('cde_project_id', $project->id)->whereIn('id', $partyIds)
                ->where('role', '!=', 'auditor')->get();
        if ($parties->isEmpty()) {
            throw new \DomainException('No party receives "'.Transmittal::$purposes[$purpose].'" documents on this project. Add the party, or change the distribution rules.');
        }

        $due = $this->responseDue($project, $purpose);
        $subject ??= Transmittal::$purposes[$purpose].': '.($docs->count() === 1 ? $docs->first()->document_number.' '.$docs->first()->title : $docs->count().' documents');

        $sent = DB::transaction(fn () => $parties->map(function (ProjectParty $party) use ($project, $docs, $purpose, $by, $note, $due, $subject) {
            $transmittal = Transmittal::create([
                'company_id' => $project->company_id,
                'cde_project_id' => $project->id,
                'transmittal_number' => $this->nextNumber($project),
                'subject' => \Illuminate\Support\Str::limit($subject, 250),
                'description' => $note,
                'status' => 'sent',
                'from_user_id' => $by->id,
                'to_organization' => $party->name,
                'project_party_id' => $party->id,
                'purpose' => $purpose,
                'response_due_date' => $due,
                'sent_at' => now(),
            ]);
            foreach ($docs as $doc) {
                TransmittalItem::create([
                    'company_id' => $project->company_id,
                    'transmittal_id' => $transmittal->id,
                    'cde_document_id' => $doc->id,
                    'description' => $doc->title,
                    'copies' => 1,
                ]);
            }
            CdeActivityLog::record($transmittal, 'sent', "Transmittal {$transmittal->transmittal_number} sent to {$party->name} ({$docs->count()} document(s))");

            return $transmittal;
        }));

        $sent->each(fn (Transmittal $t) => $this->notifier->transmittalIssued($t));

        return $sent;
    }

    /** Documents reaching a status that a rule is set to distribute on. */
    public function onDocumentStatus(CdeDocument $document, string $newStatus, User $by): Collection
    {
        $project = CdeProject::withoutGlobalScopes()->find($document->cde_project_id);
        $purpose = $project ? ($this->standards->forProject($project)['distribution_triggers'][$newStatus] ?? null) : null;
        if (! $purpose) {
            return collect();
        }

        try {
            return $this->distribute($project, [$document->id], $purpose, $by);
        } catch (\DomainException) {
            return collect(); // nobody to send to: nothing to do
        }
    }

    public function canAcknowledge(User $user, Transmittal $transmittal): bool
    {
        if ($transmittal->status !== 'sent' || ! $transmittal->project_party_id) {
            return false;
        }
        $project = CdeProject::withoutGlobalScopes()->find($transmittal->cde_project_id);

        return $project && in_array((int) $transmittal->project_party_id, app(HandOffTracker::class)->userPartyIds($project, $user), true);
    }

    public function acknowledge(Transmittal $transmittal, User $by): void
    {
        if (! $this->canAcknowledge($by, $transmittal)) {
            throw new \DomainException('This transmittal is not waiting on you.');
        }
        $transmittal->update(['status' => 'acknowledged', 'acknowledged_at' => now(), 'acknowledged_by' => $by->id]);
        CdeActivityLog::record($transmittal, 'acknowledged', "Transmittal {$transmittal->transmittal_number} acknowledged by {$by->name}");
    }

    protected function responseDue(CdeProject $project, string $purpose): ?string
    {
        $days = $this->rules($project)[$purpose]['days'] ?? null;
        if ($days === null && isset(self::RESPONSE_LIMITS[$purpose])) {
            $days = $this->standards->timeLimit($project, self::RESPONSE_LIMITS[$purpose]);
        }

        return $days ? now()->addDays((int) $days)->toDateString() : null;
    }

    protected function nextNumber(CdeProject $project): string
    {
        $n = Transmittal::withoutGlobalScopes()->withTrashed()->where('cde_project_id', $project->id)->count() + 1;
        do {
            $number = 'TR-'.str_pad((string) $n++, 4, '0', STR_PAD_LEFT);
        } while (Transmittal::withoutGlobalScopes()->withTrashed()->where('cde_project_id', $project->id)->where('transmittal_number', $number)->exists());

        return $number;
    }
}
