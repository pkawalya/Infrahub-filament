<?php

namespace App\Services;

use App\Services\Ai\AiClient;
use App\Services\Ai\AiUnavailable;
use App\Services\Ai\ProjectAssistant;

/**
 * Ready-made writing help for the modules (incidents, tasks, BOQ, reports, tenders, diaries).
 * Questions about projects and documents are answered by Ai\ProjectAssistant.
 */
class AiAssistantService
{
    public function __construct(protected AiClient $client) {}

    public function isAvailable(): bool
    {
        return $this->client->isAvailable();
    }

    /** One question, one answer; a problem comes back as a message the person can read. */
    public function ask(string $prompt, string $systemContext = '', int $maxTokens = 1024, float $temperature = 0.3, bool $jsonMode = false): string
    {
        try {
            if ($user = auth()->user()) {
                ProjectAssistant::countQuestion($user);
            }

            return $this->client->text($prompt, $systemContext, $maxTokens, $temperature, $jsonMode);
        } catch (AiUnavailable $e) {
            return '⚠️ '.$e->getMessage();
        }
    }

    private function parseJson(string $raw): ?array
    {
        $data = json_decode(trim(preg_replace('/^```(?:json)?|```$/m', '', $raw)), true);

        return is_array($data) ? $data : null;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // SHEQ — Safety Intelligence
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Analyse a safety incident description and extract structured insights.
     * Used in the SHEQ module to auto-populate root cause and corrective actions.
     */
    public function analyseSafetyIncident(string $title, string $description, string $type = '', string $severity = ''): array
    {
        $context = "Incident type: {$type}. Severity: {$severity}.";

        $prompt = <<<PROMPT
Analyse this construction site safety incident and return a JSON object with these exact fields:
- root_cause: (string) the most likely root cause in 1-2 sentences
- corrective_actions: (array of 3-5 strings) specific actions to fix and prevent recurrence
- prevention_tips: (array of 2-4 strings) broader preventive measures for future
- risk_level: (string) one of: low | medium | high | critical
- regulatory_reference: (string) relevant safety standard or regulation if applicable (e.g. OSHA 1926, ISO 45001), or empty string

Incident Title: {$title}
{$context}
Description: {$description}

Return ONLY valid JSON. No markdown. No explanation.
PROMPT;

        $raw = $this->ask(
            $prompt,
            'You are a certified HSE (Health, Safety and Environment) expert specializing in construction safety.',
            800,
            0.2,
            true  // JSON mode
        );

        return $this->parseJson($raw) ?? [
            'root_cause' => 'Unable to parse AI response. Please analyse manually.',
            'corrective_actions' => [],
            'prevention_tips' => [],
            'risk_level' => 'medium',
            'regulatory_reference' => '',
        ];
    }

    /**
     * Generate a site-specific inspection checklist based on project type and scope.
     */
    public function generateInspectionChecklist(string $projectType, string $inspectionType, string $phase = ''): array
    {
        $phaseContext = $phase ? " Currently in {$phase} phase." : '';

        $prompt = <<<PROMPT
Generate a construction site inspection checklist for:
- Project type: {$projectType}
- Inspection type: {$inspectionType}{$phaseContext}

Return a JSON array of checklist items. Each item: {"item": "Check description", "category": "category name", "critical": true/false}
Include 10-15 items covering safety, quality, and compliance.
Return ONLY valid JSON array.
PROMPT;

        $raw = $this->ask(
            $prompt,
            'You are a construction safety inspector with 20 years of experience.',
            1024,
            0.3,
            true  // JSON mode
        );

        return $this->parseJson($raw) ?? [];
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Tasks & Workflows
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Generate a structured task list from a scope-of-work description.
     * Used in the Task Management module.
     */
    public function generateTaskList(string $scopeOfWork, string $projectType = 'construction'): array
    {
        $prompt = <<<PROMPT
Break down this {$projectType} scope of work into a structured task list.
Return a JSON array where each item has:
{
  "title": "Task name",
  "description": "What needs to be done",
  "estimated_days": 0,
  "phase": "Planning|Design|Procurement|Construction|Commissioning|Closeout",
  "priority": "low|medium|high"
}

Scope of Work:
{$scopeOfWork}

Return ONLY a valid JSON array with 5-15 tasks. No markdown.
PROMPT;

        $raw = $this->ask(
            $prompt,
            'You are an expert project manager for infrastructure and construction projects.',
            1200,
            0.3,
            true  // JSON mode
        );

        return $this->parseJson($raw) ?? [];
    }

    // ─────────────────────────────────────────────────────────────────────────
    // BOQ — Cost Intelligence
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Suggest a full BOQ item description from a short label.
     */
    public function completeBOQDescription(string $shortLabel, string $projectType = 'building'): string
    {
        $prompt = <<<PROMPT
Write a professional Bill of Quantities (BOQ) item description for use in a {$projectType} construction contract.
The short label is: "{$shortLabel}"

Provide a clear, complete, and measurable description (2-4 sentences) suitable for a formal BOQ document.
Include material specification hints where appropriate.
PROMPT;

        return $this->ask(
            $prompt,
            'You are a quantity surveyor with 15 years of experience writing construction BOQ specifications.',
            300,
            0.4
        );
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Reporting — Narrative Intelligence
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Generate a plain-English executive summary from project KPI data.
     * Used in the Reporting module.
     *
     * @param  array  $kpis  e.g. ['budget_spent_pct' => 65, 'tasks_complete' => 42, ...]
     */
    public function generateProjectSummary(string $projectName, array $kpis): string
    {
        $kpiText = collect($kpis)
            ->map(fn ($v, $k) => '- '.str_replace('_', ' ', ucfirst($k)).": {$v}")
            ->implode("\n");

        $prompt = <<<PROMPT
Write a concise, professional executive summary (3-4 paragraphs) for a construction project status report.

Project: {$projectName}
Current KPIs:
{$kpiText}

The summary should:
1. Give an overall health assessment (on track / at risk / critical)
2. Highlight key achievements
3. Flag concerns or risks
4. Suggest 2-3 recommended actions for the project team

Write in a professional but clear tone suitable for a client-facing report.
PROMPT;

        return $this->ask(
            $prompt,
            'You are a senior project manager writing an executive summary for a board-level project report.',
            800,
            0.5
        );
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Tenders
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Extract key requirements from a tender document description.
     */
    public function extractTenderRequirements(string $tenderDescription): array
    {
        $prompt = <<<PROMPT
Extract key information from this tender/procurement opportunity description.
Return a JSON object with:
{
  "key_requirements": ["array of main requirements"],
  "deadlines": ["array of important dates mentioned"],
  "evaluation_criteria": ["array of scoring/evaluation criteria"],
  "risks": ["array of potential risks or concerns"],
  "bid_recommendation": "Bid | No-Bid | Needs More Info",
  "bid_reason": "One sentence explaining the recommendation"
}

Tender Description:
{$tenderDescription}

Return ONLY valid JSON. No markdown.
PROMPT;

        $raw = $this->ask(
            $prompt,
            'You are a bid manager with 15 years of experience evaluating construction tenders.',
            1024,
            0.3,
            true  // JSON mode
        );

        return $this->parseJson($raw) ?? [];
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Daily Site Diary
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Draft a Daily Site Diary entry from structured inputs.
     */
    public function draftDiaryEntry(array $inputs): string
    {
        $crewCount = $inputs['crew_count'] ?? 0;
        $weather = $inputs['weather'] ?? 'clear';
        $activities = $inputs['activities'] ?? '';
        $issues = $inputs['issues'] ?? '';
        $date = $inputs['date'] ?? now()->toDateString();

        $prompt = <<<PROMPT
Write a professional Daily Site Diary entry for a construction project.

Date: {$date}
Weather: {$weather}
Crew on site: {$crewCount} personnel
Activities carried out: {$activities}
Issues or observations: {$issues}

Write a clear, professional diary entry (2-3 paragraphs) in past tense, as if written by the Site Manager.
Include weather conditions, work progress, any issues encountered, and next day's plan.
PROMPT;

        return $this->ask(
            $prompt,
            'You are an experienced Site Manager writing a formal daily site diary entry for a construction project.',
            600,
            0.5
        );
    }
}
