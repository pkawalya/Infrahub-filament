<?php

namespace App\Services\Ai;

use App\Models\BoqVarianceAlert;
use App\Models\DailySiteDiary;
use App\Models\Rfi;
use App\Models\User;

/**
 * Human-in-the-loop inline AI draft helpers for InfraHub modules.
 * Everything goes through AiClient (rate limit, model fallback, safe errors)
 * and never saves/approves/sends anything automatically.
 */
class AiModuleHelpers
{
    public function __construct(private AiClient $client) {}

    public function draftRfiResponse(User $user, Rfi $rfi): string
    {
        ProjectAssistant::countQuestion($user);

        $prompt = "Draft a clear, professional, contract-safe response to this construction RFI.\n"
            ."RFI #: {$rfi->rfi_number}\nSubject: {$rfi->subject}\n"
            .'Question: '.strip_tags((string) $rfi->question)."\n"
            .'Note any information that still needs confirmation from drawings or the engineer before sending.';

        return $this->client->text($prompt, 'You are a senior construction engineer drafting an RFI response for human review.', 1024, 0.3);
    }

    /** @return array{risks: list<string>, delays: list<string>, tasks: list<string>} */
    public function extractDiaryActions(User $user, DailySiteDiary $diary): array
    {
        ProjectAssistant::countQuestion($user);

        $prompt = "Extract structured actions from this construction daily site diary. Return ONLY JSON:\n"
            ."{\"risks\": [\"...\"], \"delays\": [\"...\"], \"tasks\": [\"...\"]}\n\n"
            ."Date: {$diary->diary_date}\nWeather: {$diary->weather}\n"
            .'Work performed: '.strip_tags((string) $diary->work_performed)."\n"
            .'Delays: '.strip_tags((string) $diary->delays)."\n"
            .'Safety observations: '.strip_tags((string) $diary->safety_observations);

        $data = $this->client->json($prompt, 'You are a construction site manager reviewing a daily diary.', 1024);

        return [
            'risks' => array_values(array_filter(array_map('strval', (array) ($data['risks'] ?? [])))),
            'delays' => array_values(array_filter(array_map('strval', (array) ($data['delays'] ?? [])))),
            'tasks' => array_values(array_filter(array_map('strval', (array) ($data['tasks'] ?? [])))),
        ];
    }

    /** @param iterable<BoqVarianceAlert> $alerts */
    public function explainBoqVariance(User $user, iterable $alerts): string
    {
        ProjectAssistant::countQuestion($user);

        $lines = [];
        foreach ($alerts as $a) {
            $lines[] = "- [{$a->severity}] {$a->title}: budgeted {$a->budgeted_value}, actual {$a->actual_value} ({$a->variance_percent}%)";
        }
        $summary = implode("\n", array_slice($lines, 0, 20));

        $prompt = "Briefly explain the key cost/quantity overrun risks across these BOQ variance alerts and list 3 practical actions for the QS/PM to investigate first.\n\n{$summary}";

        return $this->client->text($prompt, 'You are a senior quantity surveyor reviewing BOQ variance alerts.', 1024, 0.25);
    }

    /** @return array{hazard: string, controls: string, ppe_required: string, likelihood: int, severity: int, residual_likelihood: int, residual_severity: int} */
    public function draftJsa(User $user, string $activity, string $category = 'safety'): array
    {
        ProjectAssistant::countQuestion($user);

        $prompt = "Draft a concise Job Safety Analysis (JSA) for this construction activity. Return ONLY JSON:\n"
            ."{\"hazard\": \"...\", \"controls\": \"...\", \"ppe_required\": \"...\", \"likelihood\": 4, \"severity\": 4, \"residual_likelihood\": 2, \"residual_severity\": 2}\n"
            ."Scale is 1 (rare/negligible) to 5 (almost certain/catastrophic).\n\n"
            ."Category: {$category}\nActivity: {$activity}";

        $data = $this->client->json($prompt, 'You are a certified HSE engineer preparing a construction risk assessment.', 1024);

        $clamp = fn ($v, int $default) => max(1, min(5, (int) ($v ?: $default)));

        return [
            'hazard' => trim((string) ($data['hazard'] ?? '')),
            'controls' => trim((string) ($data['controls'] ?? '')),
            'ppe_required' => trim((string) ($data['ppe_required'] ?? '')),
            'likelihood' => $clamp($data['likelihood'] ?? null, 3),
            'severity' => $clamp($data['severity'] ?? null, 3),
            'residual_likelihood' => $clamp($data['residual_likelihood'] ?? null, 2),
            'residual_severity' => $clamp($data['residual_severity'] ?? null, 2),
        ];
    }
}
