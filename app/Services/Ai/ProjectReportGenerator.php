<?php

namespace App\Services\Ai;

use App\Models\CdeProject;
use App\Models\User;

/**
 * Generates structured Progress Reports and high-level Project / Portfolio Analysis
 * grounded strictly in live data fetched through AssistantTools (so it never exposes
 * anything the signed-in person is not allowed to see).
 */
class ProjectReportGenerator
{
    public const PERIODS = [
        'weekly' => 'Weekly',
        'monthly' => 'Monthly',
        'quarterly' => 'Quarterly',
        'executive' => 'Executive Snapshot',
    ];

    public const AUDIENCES = [
        'client' => 'Client / Stakeholder',
        'internal' => 'Internal / Management',
        'board' => 'Board / Executive',
        'consultant' => 'Consultant / Engineer',
    ];

    public function __construct(private AiClient $client) {}

    /**
     * Gather structured live data for one project or the user's whole portfolio.
     *
     * @return array<string, mixed>
     */
    public function gatherSnapshot(User $user, ?CdeProject $project = null): array
    {
        $tools = new AssistantTools($user);
        $projects = $project
            ? [['id' => $project->id, 'name' => $project->name]]
            : array_slice($tools->call('list_projects', [])['projects'] ?? [], 0, 12);

        $snapshot = [
            'generated_on' => now()->format('l j F Y'),
            'scope' => $project ? "Project: {$project->name}" : 'Portfolio ('.count($projects).' projects)',
            'projects' => [],
        ];

        foreach ($projects as $p) {
            $pid = (int) $p['id'];
            $overview = $tools->call('project_overview', ['project_id' => $pid]);
            if (isset($overview['error'])) {
                continue;
            }

            $entry = [
                'name' => $p['name'] ?? "Project #{$pid}",
                'overview' => $overview,
                'overdue_tasks' => array_slice($tools->call('list_records', ['project_id' => $pid, 'kind' => 'task', 'overdue_only' => true])['items'] ?? [], 0, 10),
                'open_rfis' => array_slice($tools->call('list_records', ['project_id' => $pid, 'kind' => 'rfi', 'overdue_only' => true])['items'] ?? [], 0, 8),
                'open_ncrs' => array_slice($tools->call('list_records', ['project_id' => $pid, 'kind' => 'ncr', 'open_only' => true])['items'] ?? [], 0, 8),
                'recent_incidents' => array_slice($tools->call('list_records', ['project_id' => $pid, 'kind' => 'incident', 'open_only' => true])['items'] ?? [], 0, 8),
                'recent_diaries' => array_slice($tools->call('list_records', ['project_id' => $pid, 'kind' => 'site_diary'])['items'] ?? [], 0, 5),
                'milestones' => array_slice($tools->call('list_records', ['project_id' => $pid, 'kind' => 'milestone', 'open_only' => true])['items'] ?? [], 0, 8),
            ];

            $snapshot['projects'][] = $entry;
        }

        return $snapshot;
    }

    /**
     * @return array{text: string, tokens: int, snapshot: array<string, mixed>}
     */
    public function generateProgressReport(
        User $user,
        ?CdeProject $project = null,
        string $period = 'weekly',
        string $audience = 'client',
        string $notes = '',
    ): array {
        ProjectAssistant::countQuestion($user);
        $snapshot = $this->gatherSnapshot($user, $project);
        $periodLabel = self::PERIODS[$period] ?? 'Weekly';
        $audienceLabel = self::AUDIENCES[$audience] ?? 'Client / Stakeholder';

        $system = implode("\n", [
            'You are a senior construction project controls manager writing a formal progress report in InfraHub.',
            'Today is '.now()->format('l j F Y').'.',
            'Use ONLY the figures, dates, names, and statuses provided in the JSON snapshot. Never invent numbers, percentages, or milestones.',
            'If a section has no data in the snapshot (for example, no commercial access or no recorded diaries), state that briefly instead of guessing.',
            'Output clean Markdown with these exact sections:',
            '## Executive Summary',
            '(2-3 sentences + **Overall Status:** GREEN / AMBER / RED with justification)',
            '## Schedule & Progress',
            '(key task counts, overdue tasks, upcoming milestones)',
            '## Site & SHEQ Summary',
            '(recent diaries, open incidents, open NCRs, snags)',
            '## RFIs & Submittals',
            '(open/overdue items needing responses)',
            '## Commercial & Cost Snapshot',
            '(only include figures present in the snapshot; otherwise note "Not available for your role")',
            '## Key Risks & Blockers',
            '(concise bullet list)',
            '## Priorities for Next Period',
            '(3-5 concrete, actionable bullets)',
            'Do not show internal database IDs or raw JSON keys. Write units cleanly in plain text.',
        ]);

        $prompt = "Write a **{$periodLabel} Progress Report** tailored for a **{$audienceLabel}** audience."
            .($notes !== '' ? "\n\nAdditional focus notes from the user:\n{$notes}" : '')
            ."\n\nProject data snapshot (JSON):\n".json_encode($snapshot, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

        $reply = $this->client->withModel(fn (string $model) => $this->client->generate(
            $model,
            [['role' => 'user', 'parts' => [['text' => $prompt]]]],
            $system,
        ));

        return ['text' => $reply['text'], 'tokens' => $reply['tokens'], 'snapshot' => $snapshot];
    }

    /**
     * @return array{text: string, tokens: int, snapshot: array<string, mixed>}
     */
    public function analyseProject(User $user, ?CdeProject $project = null): array
    {
        ProjectAssistant::countQuestion($user);
        $snapshot = $this->gatherSnapshot($user, $project);

        $system = implode("\n", [
            'You are a construction portfolio director and project controls advisor.',
            'Today is '.now()->format('l j F Y').'.',
            'Analyse the supplied JSON snapshot strictly using the real data provided. Never fabricate figures or dates.',
            'Be direct, analytical, and executive-ready — highlight what is actually slipping, blocked, or exposed to risk.',
            'Output clean Markdown with these exact sections:',
            '## Overall Health Verdict',
            '(**Health:** GREEN / AMBER / RED + crisp 2-3 sentence diagnosis)',
            '## Top Risks & Bottlenecks',
            '(ranked bullets citing specific counts and item names from the data)',
            '## Cross-Area Patterns',
            '(e.g. schedule delays vs overdue RFIs, open NCRs, safety trends, or project-by-project comparison if multiple projects)',
            '## Recommended Actions (Next 7–14 Days)',
            '(3-6 prioritised, specific actions)',
            'Do not show internal database IDs or raw JSON keys.',
        ]);

        $scopeLabel = $project ? "project \"{$project->name}\"" : 'the portfolio of accessible projects';
        $prompt = "Provide a high-level management analysis of {$scopeLabel}.\n\nProject data snapshot (JSON):\n"
            .json_encode($snapshot, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

        $reply = $this->client->withModel(fn (string $model) => $this->client->generate(
            $model,
            [['role' => 'user', 'parts' => [['text' => $prompt]]]],
            $system,
        ));

        return ['text' => $reply['text'], 'tokens' => $reply['tokens'], 'snapshot' => $snapshot];
    }
}
