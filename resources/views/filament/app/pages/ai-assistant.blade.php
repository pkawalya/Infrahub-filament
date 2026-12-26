<x-filament-panels::page>
    @php
        $modeMeta = [
            'chat'     => ['Ask AI', 'Live answers grounded in your projects and documents'],
            'report'   => ['Progress Report Generator', 'Executive RAG progress reports built from live project records'],
            'analysis' => ['Project & Portfolio Analysis', 'Candid health diagnosis, bottlenecks, and 7–14 day priorities'],
            'safety'   => ['Safety Incident Analyser', 'Root cause analysis, corrective actions, and prevention tips'],
            'tasks'    => ['Task Breakdown Generator', 'Structured schedule tasks from a scope of work'],
            'boq'      => ['BOQ Description Expander', 'Turn short labels into specification-grade BOQ descriptions'],
            'tender'   => ['Tender Analyser', 'Extract key requirements, risks, and Bid/No-Bid guidance'],
            'diary'    => ['Daily Diary Drafter', 'Turn rough site notes into a clean daily diary entry'],
        ];
        [$modeTitle, $modeSub] = $modeMeta[$activeTool] ?? ['AI Assistant', ''];
        $aiReady = filled(config('services.gemini.key'));
    @endphp

    <div class="ih-ai">
        {{-- Left Rail --}}
        <aside class="ih-ai-rail">
            <button type="button" wire:click="newConversation(); switchTool('chat')" class="ih-ai-new-btn">
                <x-filament::icon icon="heroicon-o-plus" class="w-4 h-4" />
                <span>New conversation</span>
            </button>

            <div>
                <div class="ih-ai-group-title">Workspace</div>
                <nav class="ih-ai-nav" aria-label="AI Workspace">
                    <button type="button" wire:click="switchTool('chat')" class="ih-ai-nav-btn {{ $activeTool === 'chat' ? 'is-active' : '' }}">
                        <x-filament::icon icon="heroicon-o-chat-bubble-left-right" />
                        <span>
                            <span class="ih-ai-nav-label">Ask AI</span>
                            <span class="ih-ai-nav-sub">Live Q&amp;A with citations</span>
                        </span>
                    </button>
                    <button type="button" wire:click="switchTool('report')" class="ih-ai-nav-btn {{ $activeTool === 'report' ? 'is-active' : '' }}">
                        <x-filament::icon icon="heroicon-o-document-chart-bar" />
                        <span>
                            <span class="ih-ai-nav-label">Progress Report</span>
                            <span class="ih-ai-nav-sub">Weekly / monthly RAG brief</span>
                        </span>
                    </button>
                    <button type="button" wire:click="switchTool('analysis')" class="ih-ai-nav-btn {{ $activeTool === 'analysis' ? 'is-active' : '' }}">
                        <x-filament::icon icon="heroicon-o-presentation-chart-line" />
                        <span>
                            <span class="ih-ai-nav-label">Project Analysis</span>
                            <span class="ih-ai-nav-sub">Health, risks &amp; bottlenecks</span>
                        </span>
                    </button>
                </nav>
            </div>

            <div class="ih-ai-divider"></div>

            <div>
                <div class="ih-ai-group-title">Drafting helpers</div>
                <div class="ih-ai-helpers">
                    @foreach ([
                        'safety' => 'Safety',
                        'tasks'  => 'Tasks',
                        'boq'    => 'BOQ',
                        'tender' => 'Tenders',
                        'diary'  => 'Diary',
                    ] as $key => $label)
                        <button type="button" wire:click="switchTool('{{ $key }}')" class="ih-ai-chip {{ $activeTool === $key ? 'is-active' : '' }}">
                            {{ $label }}
                        </button>
                    @endforeach
                </div>
            </div>

            <div class="ih-ai-divider"></div>

            <div>
                <div class="ih-ai-group-title">Saved history</div>
                <div class="ih-ai-history">
                    @forelse ($conversations as $c)
                        <div class="ih-ai-hist-row {{ $c->id === $conversationId && $activeTool === 'chat' ? 'is-active' : '' }}">
                            <button type="button" wire:click="openConversation({{ $c->id }}); switchTool('chat')" class="ih-ai-hist-btn" title="{{ $c->title }}">
                                {{ $c->title }}
                            </button>
                            <button type="button" wire:click="deleteConversation({{ $c->id }})" wire:confirm="Delete this item?" aria-label="Delete" class="ih-ai-hist-del">✕</button>
                        </div>
                    @empty
                        <p style="font-size:12px;color:#94a3b8;padding:4px 8px;margin:0;">Chats, reports and analyses are saved here.</p>
                    @endforelse
                </div>
            </div>
        </aside>

        {{-- Main Canvas --}}
        <section class="ih-ai-main">
            <header class="ih-ai-topbar">
                <div>
                    <h2 class="ih-ai-title">{{ $modeTitle }}</h2>
                    <p class="ih-ai-subtitle">{{ $modeSub }}</p>
                </div>
                <div class="ih-ai-badges">
                    <span class="ih-ai-pill {{ $aiReady ? 'ok' : 'warn' }}">
                        <span>●</span> {{ $aiReady ? 'AI Ready' : 'Key missing' }}
                    </span>
                    <span class="ih-ai-pill {{ $readsDocuments ? 'info' : 'muted' }}">
                        {{ $readsDocuments ? 'Docs: On' : 'Docs: Off' }}
                    </span>
                </div>
            </header>

            {{-- ASK AI --}}
            @if ($activeTool === 'chat')
                <div class="ih-ai-body">
                    <div class="ih-ai-thread" aria-live="polite">
                        @if ($messages->isEmpty())
                            <div class="ih-ai-welcome">
                                <h3>What would you like to know?</h3>
                                <p>
                                    Searches live tasks, milestones, RFIs, submittals, NCRs, site diaries, safety records, and commercial data within your permissions{{ $readsDocuments ? ', plus document text with page citations.' : '.' }}
                                </p>
                            </div>
                            <div class="ih-ai-prompts">
                                @foreach (array_filter([
                                    'What needs attention this week?',
                                    'Which tasks are overdue, and on which projects?',
                                    'Which RFIs are still waiting for an answer?',
                                    $readsDocuments ? 'What do our documents say about retention and payment terms?' : 'Which documents are waiting for review?',
                                ]) as $example)
                                    <button type="button" wire:click="askChat(@js($example))" wire:loading.attr="disabled" class="ih-ai-prompt-card">
                                        {{ $example }}
                                    </button>
                                @endforeach
                            </div>
                        @endif

                        @foreach ($messages as $message)
                            @if ($message->role === 'user')
                                <div class="ih-ai-msg-user">{{ $message->content }}</div>
                            @else
                                <div class="ih-ai-msg-bot">
                                    <div class="ai-answer">{{ \App\Services\Ai\AnswerFormatter::html($message->content) }}</div>
                                </div>
                            @endif
                        @endforeach

                        <p wire:loading wire:target="askChat" style="font-size:13px;color:#64748b;margin:0;">Looking through your projects…</p>
                        @if ($chatError)
                            <div class="ih-ai-alert">{{ $chatError }}</div>
                        @endif
                    </div>
                </div>

                <div class="ih-ai-composer">
                    <form wire:submit="askChat" class="ih-ai-composer-form">
                        <select wire:model="projectId" aria-label="Project" class="ih-ai-select" style="width:210px;">
                            <option value="">All my projects</option>
                            @foreach ($projects as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
                        </select>
                        <input type="text" wire:model="chatQuestion" maxlength="4000" aria-label="Your question"
                            placeholder="{{ $messages->isEmpty() ? 'Ask about schedule, RFIs, safety, or costs…' : 'Ask a follow-up…' }}"
                            class="ih-ai-input" style="flex:1;min-width:200px;" />
                        <button type="submit" wire:loading.attr="disabled" wire:target="askChat" class="ih-ai-btn-primary">Ask</button>
                    </form>
                    <p class="ih-ai-hint" style="margin-bottom:0;">Read-only assistant — verify cited sources before acting.</p>
                </div>
            @endif

            {{-- PROGRESS REPORT --}}
            @if ($activeTool === 'report')
                <div class="ih-ai-body">
                    <div class="ih-ai-no-print" style="display:flex;flex-direction:column;gap:14px;">
                        <div class="ih-ai-grid-3">
                            <div>
                                <label class="ih-ai-label">Project Scope</label>
                                <select wire:model="reportProjectId" class="ih-ai-select">
                                    <option value="">All my projects (Portfolio)</option>
                                    @foreach ($projects as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
                                </select>
                            </div>
                            <div>
                                <label class="ih-ai-label">Reporting Period</label>
                                <select wire:model="reportPeriod" class="ih-ai-select">
                                    @foreach (\App\Services\Ai\ProjectReportGenerator::PERIODS as $k => $lbl)<option value="{{ $k }}">{{ $lbl }}</option>@endforeach
                                </select>
                            </div>
                            <div>
                                <label class="ih-ai-label">Audience</label>
                                <select wire:model="reportAudience" class="ih-ai-select">
                                    @foreach (\App\Services\Ai\ProjectReportGenerator::AUDIENCES as $k => $lbl)<option value="{{ $k }}">{{ $lbl }}</option>@endforeach
                                </select>
                            </div>
                        </div>

                        <div>
                            <label class="ih-ai-label">Focus notes (optional)</label>
                            <textarea wire:model="reportNotes" rows="2" class="ih-ai-textarea"
                                placeholder="e.g. Highlight foundation delay, upcoming handover milestone, or SHEQ achievements…"></textarea>
                        </div>

                        <div class="ih-ai-actions-row">
                            <button type="button" wire:click="generateReport" wire:loading.attr="disabled" wire:target="generateReport" class="ih-ai-btn-primary">
                                <span wire:loading.remove wire:target="generateReport">Generate Progress Report</span>
                                <span wire:loading wire:target="generateReport">Building report from live data…</span>
                            </button>
                            @if ($reportResult)
                                <button type="button" onclick="window.print()" class="ih-ai-btn-secondary">Print / Save as PDF</button>
                                <button type="button" x-data @click="navigator.clipboard.writeText(@js($reportResult))" class="ih-ai-btn-secondary">Copy Markdown</button>
                            @endif
                        </div>
                    </div>

                    @if ($reportError)
                        <div class="ih-ai-alert">{{ $reportError }}</div>
                    @endif

                    @if ($reportResult)
                        <div class="ih-ai-sheet">
                            <div class="ai-answer">{{ \App\Services\Ai\AnswerFormatter::html($reportResult) }}</div>
                        </div>
                    @endif
                </div>
            @endif

            {{-- PROJECT ANALYSIS --}}
            @if ($activeTool === 'analysis')
                <div class="ih-ai-body">
                    <div class="ih-ai-no-print ih-ai-actions-row" style="align-items:flex-end;">
                        <div style="flex:1;min-width:220px;">
                            <label class="ih-ai-label">Project or Portfolio</label>
                            <select wire:model="analysisProjectId" class="ih-ai-select">
                                <option value="">All my projects (Portfolio health)</option>
                                @foreach ($projects as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
                            </select>
                        </div>
                        <button type="button" wire:click="runProjectAnalysis" wire:loading.attr="disabled" wire:target="runProjectAnalysis" class="ih-ai-btn-primary">
                            <span wire:loading.remove wire:target="runProjectAnalysis">Run Analysis</span>
                            <span wire:loading wire:target="runProjectAnalysis">Analysing live data…</span>
                        </button>
                        @if ($analysisResult)
                            <button type="button" onclick="window.print()" class="ih-ai-btn-secondary">Print / PDF</button>
                            <button type="button" x-data @click="navigator.clipboard.writeText(@js($analysisResult))" class="ih-ai-btn-secondary">Copy Markdown</button>
                        @endif
                    </div>

                    @if ($analysisError)
                        <div class="ih-ai-alert">{{ $analysisError }}</div>
                    @endif

                    @if ($analysisResult)
                        <div class="ih-ai-sheet">
                            <div class="ai-answer">{{ \App\Services\Ai\AnswerFormatter::html($analysisResult) }}</div>
                        </div>
                    @endif
                </div>
            @endif

            {{-- SAFETY --}}
            @if ($activeTool === 'safety')
                <div class="ih-ai-body">
                    <div class="ih-ai-grid-2">
                        <div>
                            <label class="ih-ai-label">Incident title *</label>
                            <input type="text" wire:model="incidentTitle" placeholder="e.g. Worker slip near excavation" class="ih-ai-input" />
                        </div>
                        <div>
                            <label class="ih-ai-label">Severity</label>
                            <select wire:model="incidentSeverity" class="ih-ai-select">
                                <option value="">Select severity…</option>
                                <option value="minor">Minor</option>
                                <option value="moderate">Moderate</option>
                                <option value="major">Major</option>
                                <option value="critical">Critical</option>
                            </select>
                        </div>
                    </div>
                    <div>
                        <label class="ih-ai-label">Description</label>
                        <textarea wire:model="incidentDescription" rows="3" placeholder="Describe what happened…" class="ih-ai-textarea"></textarea>
                    </div>
                    <div>
                        <button type="button" wire:click="analyseIncident" wire:loading.attr="disabled" wire:target="analyseIncident" class="ih-ai-btn-primary">
                            <span wire:loading.remove wire:target="analyseIncident">Analyse Incident</span>
                            <span wire:loading wire:target="analyseIncident">Analysing…</span>
                        </button>
                    </div>
                    @if (!empty($incidentResult) && !isset($incidentResult['error']))
                        <div class="ih-ai-sheet" style="display:flex;flex-direction:column;gap:14px;">
                            <div>
                                <span class="ih-ai-pill {{ ($incidentResult['risk_level'] ?? '') === 'critical' ? 'warn' : 'info' }}">Risk: {{ strtoupper($incidentResult['risk_level'] ?? 'N/A') }}</span>
                                <p style="margin:8px 0 0;font-size:13.5px;">{{ $incidentResult['root_cause'] ?? '' }}</p>
                            </div>
                            @foreach (['corrective_actions' => 'Corrective Actions', 'prevention_tips' => 'Prevention Tips'] as $k => $label)
                                @if (!empty($incidentResult[$k]))
                                    <div>
                                        <strong style="font-size:13px;">{{ $label }}</strong>
                                        <ul style="margin:6px 0 0 18px;font-size:13px;line-height:1.6;">
                                            @foreach ($incidentResult[$k] as $item)<li>{{ $item }}</li>@endforeach
                                        </ul>
                                    </div>
                                @endif
                            @endforeach
                        </div>
                    @endif
                </div>
            @endif

            {{-- TASKS --}}
            @if ($activeTool === 'tasks')
                <div class="ih-ai-body">
                    <div>
                        <label class="ih-ai-label">Scope of work</label>
                        <textarea wire:model="scopeOfWork" rows="4" placeholder="Paste or describe your scope of work…" class="ih-ai-textarea"></textarea>
                    </div>
                    <div>
                        <button type="button" wire:click="generateTasks" wire:loading.attr="disabled" wire:target="generateTasks" class="ih-ai-btn-primary">
                            <span wire:loading.remove wire:target="generateTasks">Generate Tasks</span>
                            <span wire:loading wire:target="generateTasks">Generating…</span>
                        </button>
                    </div>
                    @if (!empty($taskResult))
                        <div class="ih-ai-sheet" style="padding:0;overflow-x:auto;">
                            <table style="width:100%;border-collapse:collapse;font-size:13px;">
                                <thead>
                                    <tr style="border-bottom:1px solid #e2e8f0;background:#f8fafc;">
                                        <th style="padding:10px 14px;text-align:left;">Task</th>
                                        <th style="padding:10px 14px;text-align:left;">Phase</th>
                                        <th style="padding:10px 14px;text-align:center;">Days</th>
                                        <th style="padding:10px 14px;text-align:center;">Priority</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($taskResult as $task)
                                        <tr style="border-bottom:1px solid #f1f5f9;">
                                            <td style="padding:10px 14px;">
                                                <div style="font-weight:600;">{{ $task['title'] ?? '' }}</div>
                                                <div style="font-size:12px;color:#64748b;margin-top:2px;">{{ $task['description'] ?? '' }}</div>
                                            </td>
                                            <td style="padding:10px 14px;">{{ $task['phase'] ?? '' }}</td>
                                            <td style="padding:10px 14px;text-align:center;">{{ $task['estimated_days'] ?? '—' }}</td>
                                            <td style="padding:10px 14px;text-align:center;">{{ ucfirst($task['priority'] ?? 'medium') }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            @endif

            {{-- BOQ --}}
            @if ($activeTool === 'boq')
                <div class="ih-ai-body">
                    <div class="ih-ai-actions-row" style="align-items:flex-end;">
                        <div style="flex:1;min-width:220px;">
                            <label class="ih-ai-label">Short BOQ item label</label>
                            <input type="text" wire:model="boqLabel" wire:keydown.enter="expandBOQ" placeholder="e.g. Reinforced concrete slab 150mm" class="ih-ai-input" />
                        </div>
                        <button type="button" wire:click="expandBOQ" wire:loading.attr="disabled" wire:target="expandBOQ" class="ih-ai-btn-primary">
                            <span wire:loading.remove wire:target="expandBOQ">Expand Description</span>
                            <span wire:loading wire:target="expandBOQ">Writing…</span>
                        </button>
                    </div>
                    @if ($boqResult)
                        <div class="ih-ai-sheet"><div class="ai-answer">{{ \App\Services\Ai\AnswerFormatter::html($boqResult) }}</div></div>
                    @endif
                </div>
            @endif

            {{-- TENDER --}}
            @if ($activeTool === 'tender')
                <div class="ih-ai-body">
                    <div>
                        <label class="ih-ai-label">Tender description or requirements</label>
                        <textarea wire:model="tenderDescription" rows="5" placeholder="Paste the tender description or key requirements…" class="ih-ai-textarea"></textarea>
                    </div>
                    <div>
                        <button type="button" wire:click="analyseTender" wire:loading.attr="disabled" wire:target="analyseTender" class="ih-ai-btn-primary">
                            <span wire:loading.remove wire:target="analyseTender">Analyse Tender</span>
                            <span wire:loading wire:target="analyseTender">Analysing…</span>
                        </button>
                    </div>
                    @if (!empty($tenderResult) && !isset($tenderResult['error']))
                        <div class="ih-ai-sheet" style="display:flex;flex-direction:column;gap:14px;">
                            <div>
                                <span class="ih-ai-pill {{ ($tenderResult['bid_recommendation'] ?? '') === 'Bid' ? 'ok' : 'warn' }}">{{ $tenderResult['bid_recommendation'] ?? 'N/A' }}</span>
                                <p style="margin:8px 0 0;font-size:13.5px;">{{ $tenderResult['bid_reason'] ?? '' }}</p>
                            </div>
                            @foreach (['key_requirements' => 'Key Requirements', 'evaluation_criteria' => 'Evaluation Criteria', 'risks' => 'Risks'] as $k => $label)
                                @if (!empty($tenderResult[$k]))
                                    <div>
                                        <strong style="font-size:13px;">{{ $label }}</strong>
                                        <ul style="margin:6px 0 0 18px;font-size:13px;line-height:1.6;">
                                            @foreach ($tenderResult[$k] as $item)<li>{{ $item }}</li>@endforeach
                                        </ul>
                                    </div>
                                @endif
                            @endforeach
                        </div>
                    @endif
                </div>
            @endif

            {{-- DIARY --}}
            @if ($activeTool === 'diary')
                <div class="ih-ai-body">
                    <div class="ih-ai-grid-3">
                        <div>
                            <label class="ih-ai-label">Crew count</label>
                            <input type="number" wire:model="diaryCrewCount" min="0" class="ih-ai-input" />
                        </div>
                        <div>
                            <label class="ih-ai-label">Weather</label>
                            <select wire:model="diaryWeather" class="ih-ai-select">
                                <option value="clear">Clear</option>
                                <option value="cloudy">Cloudy</option>
                                <option value="rainy">Rainy</option>
                                <option value="stormy">Stormy</option>
                                <option value="hot">Hot</option>
                            </select>
                        </div>
                        <div>
                            <label class="ih-ai-label">Date</label>
                            <input type="text" value="{{ now()->format('l, M d, Y') }}" disabled class="ih-ai-input" />
                        </div>
                    </div>
                    <div>
                        <label class="ih-ai-label">Activities carried out today</label>
                        <textarea wire:model="diaryActivities" rows="3" placeholder="Activities carried out today…" class="ih-ai-textarea"></textarea>
                    </div>
                    <div>
                        <label class="ih-ai-label">Issues or observations (optional)</label>
                        <textarea wire:model="diaryIssues" rows="2" placeholder="Delays, safety notes, visitor logs…" class="ih-ai-textarea"></textarea>
                    </div>
                    <div>
                        <button type="button" wire:click="draftDiary" wire:loading.attr="disabled" wire:target="draftDiary" class="ih-ai-btn-primary">
                            <span wire:loading.remove wire:target="draftDiary">Draft Diary Entry</span>
                            <span wire:loading wire:target="draftDiary">Drafting…</span>
                        </button>
                    </div>
                    @if ($diaryResult)
                        <div class="ih-ai-sheet"><div class="ai-answer">{{ \App\Services\Ai\AnswerFormatter::html($diaryResult) }}</div></div>
                    @endif
                </div>
            @endif
        </section>
    </div>
</x-filament-panels::page>
