<x-filament-panels::page>
    <div class="ch-container">
        <style>
            .ch-container {
                max-width: 840px;
                margin: 0 auto;
                display: flex;
                flex-direction: column;
                gap: 1.25rem;
            }

            .ch-hero {
                display: flex;
                align-items: center;
                gap: 1rem;
                padding: 1.5rem 1.75rem;
                border-radius: 0.75rem;
                background: linear-gradient(135deg, rgba(29, 78, 216, 0.08), rgba(37, 99, 235, 0.03));
                border: 1px solid rgba(29, 78, 216, 0.18);
            }

            .dark .ch-hero {
                background: linear-gradient(135deg, rgba(29, 78, 216, 0.2), rgba(30, 64, 175, 0.08));
                border-color: rgba(59, 130, 246, 0.28);
            }

            .ch-hero-icon {
                width: 2.75rem;
                height: 2.75rem;
                border-radius: 0.75rem;
                background: rgba(29, 78, 216, 0.12);
                color: #1d4ed8;
                display: flex;
                align-items: center;
                justify-content: center;
                flex-shrink: 0;
            }

            .dark .ch-hero-icon {
                background: rgba(59, 130, 246, 0.2);
                color: #60a5fa;
            }

            .ch-hero h1 {
                font-size: 1.25rem;
                font-weight: 700;
                color: #0f172a;
                margin: 0;
            }

            .dark .ch-hero h1 {
                color: #f8fafc;
            }

            .ch-hero p {
                font-size: 0.875rem;
                color: #475569;
                margin: 0.25rem 0 0;
            }

            .dark .ch-hero p {
                color: #94a3b8;
            }

            .ch-sections {
                display: flex;
                flex-direction: column;
                gap: 0.875rem;
            }

            .ch-prose {
                font-size: 0.875rem;
                line-height: 1.65;
                color: #334155;
            }

            .dark .ch-prose {
                color: #cbd5e1;
            }

            .ch-prose h4 {
                font-size: 0.875rem;
                font-weight: 600;
                color: #0f172a;
                margin: 1rem 0 0.5rem;
            }

            .dark .ch-prose h4 {
                color: #f1f5f9;
            }

            .ch-prose h4:first-child {
                margin-top: 0;
            }

            .ch-prose ul {
                list-style: disc;
                padding-left: 1.25rem;
                margin: 0.5rem 0;
            }

            .ch-prose li {
                margin-bottom: 0.35rem;
            }

            .ch-prose strong {
                color: #0f172a;
                font-weight: 600;
            }

            .dark .ch-prose strong {
                color: #f8fafc;
            }

            .ch-prose code {
                background: rgba(29, 78, 216, 0.08);
                color: #1d4ed8;
                padding: 0.125rem 0.375rem;
                border-radius: 0.25rem;
                font-size: 0.8rem;
                font-weight: 500;
            }

            .dark .ch-prose code {
                background: rgba(59, 130, 246, 0.16);
                color: #93c5fd;
            }

            .ch-step {
                display: flex;
                gap: 0.75rem;
                margin-bottom: 0.75rem;
                align-items: flex-start;
            }

            .ch-step:last-child {
                margin-bottom: 0;
            }

            .ch-step-num {
                width: 1.5rem;
                height: 1.5rem;
                border-radius: 9999px;
                flex-shrink: 0;
                background: rgba(29, 78, 216, 0.12);
                color: #1d4ed8;
                display: flex;
                align-items: center;
                justify-content: center;
                font-size: 0.75rem;
                font-weight: 700;
                margin-top: 0.1rem;
            }

            .dark .ch-step-num {
                background: rgba(59, 130, 246, 0.22);
                color: #93c5fd;
            }

            .ch-status-list {
                list-style: none !important;
                padding-left: 0 !important;
                display: flex;
                flex-direction: column;
                gap: 0.5rem;
            }

            .ch-status-item {
                display: flex;
                align-items: center;
                gap: 0.625rem;
            }

            .ch-tip {
                display: flex;
                align-items: flex-start;
                gap: 0.625rem;
                margin-top: 0.875rem;
                padding: 0.75rem 0.875rem;
                border-radius: 0.5rem;
                background: #f8fafc;
                border: 1px solid #e2e8f0;
                font-size: 0.825rem;
                color: #334155;
            }

            .dark .ch-tip {
                background: rgba(255, 255, 255, 0.04);
                border-color: rgba(255, 255, 255, 0.1);
                color: #cbd5e1;
            }

            .ch-tip-icon {
                color: #1d4ed8;
                flex-shrink: 0;
                margin-top: 0.1rem;
            }

            .dark .ch-tip-icon {
                color: #60a5fa;
            }

            .ch-contact-grid {
                display: grid;
                grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
                gap: 0.875rem;
            }

            .ch-contact-card {
                display: flex;
                align-items: center;
                gap: 0.75rem;
                padding: 1rem;
                border-radius: 0.625rem;
                background: #f8fafc;
                border: 1px solid #e2e8f0;
            }

            .dark .ch-contact-card {
                background: rgba(255, 255, 255, 0.03);
                border-color: rgba(255, 255, 255, 0.1);
            }

            .ch-contact-icon {
                width: 2.25rem;
                height: 2.25rem;
                border-radius: 0.5rem;
                background: rgba(29, 78, 216, 0.1);
                color: #1d4ed8;
                display: flex;
                align-items: center;
                justify-content: center;
                flex-shrink: 0;
            }

            .dark .ch-contact-icon {
                background: rgba(59, 130, 246, 0.18);
                color: #60a5fa;
            }

            .ch-contact-label {
                font-size: 0.7rem;
                font-weight: 600;
                text-transform: uppercase;
                letter-spacing: 0.04em;
                color: #64748b;
            }

            .dark .ch-contact-label {
                color: #94a3b8;
            }

            .ch-contact-value {
                font-size: 0.85rem;
                font-weight: 600;
                color: #0f172a;
                word-break: break-all;
            }

            .dark .ch-contact-value {
                color: #f8fafc;
            }
        </style>

        {{-- Hero --}}
        <div class="ch-hero">
            <div class="ch-hero-icon">
                <x-filament::icon icon="heroicon-o-lifebuoy" class="w-6 h-6" />
            </div>
            <div>
                <h1>Welcome to the InfraHub Client Portal</h1>
                <p>View your assigned projects, track invoices, and download approved documents.</p>
            </div>
        </div>

        {{-- Collapsible Guide Sections --}}
        <div class="ch-sections">
            {{-- Getting Started --}}
            <x-filament::section
                icon="heroicon-o-rocket-launch"
                icon-color="primary"
                collapsible
            >
                <x-slot name="heading">Getting Started</x-slot>
                <x-slot name="description">First steps after logging in</x-slot>

                <div class="ch-prose">
                    <div class="ch-step">
                        <span class="ch-step-num">1</span>
                        <div><strong>Set your personal password</strong> — On first login, you'll be asked to set a new password. Choose a strong password that meets the security requirements.</div>
                    </div>
                    <div class="ch-step">
                        <span class="ch-step-num">2</span>
                        <div><strong>Explore the Dashboard</strong> — Your dashboard provides a live overview of your projects, pending invoices, outstanding balance, and approved documents.</div>
                    </div>
                    <div class="ch-step">
                        <span class="ch-step-num">3</span>
                        <div><strong>Check your projects</strong> — Click <code>Projects</code> in the sidebar to see all projects associated with your client account.</div>
                    </div>
                    <div class="ch-step">
                        <span class="ch-step-num">4</span>
                        <div><strong>Keep 2FA active</strong> — Two-Factor Authentication verifies your sign-in via email code for added account security.</div>
                    </div>
                </div>
            </x-filament::section>

            {{-- Projects --}}
            <x-filament::section
                icon="heroicon-o-building-office-2"
                icon-color="info"
                collapsible
                collapsed
            >
                <x-slot name="heading">Projects</x-slot>
                <x-slot name="description">View and track your construction projects</x-slot>

                <div class="ch-prose">
                    <h4>What you can see</h4>
                    <ul>
                        <li><strong>Project overview</strong> — Name, project code, status, timeline, and budget (when enabled)</li>
                        <li><strong>Progress tracking</strong> — Current project status from planning through completion</li>
                        <li><strong>Project manager</strong> — Who is managing your project and team size</li>
                    </ul>

                    <h4>Project statuses</h4>
                    <ul class="ch-status-list">
                        <li class="ch-status-item">
                            <x-filament::badge color="primary">Planning</x-filament::badge>
                            <span>Project is being set up and scoped</span>
                        </li>
                        <li class="ch-status-item">
                            <x-filament::badge color="success">Active</x-filament::badge>
                            <span>Work is currently underway</span>
                        </li>
                        <li class="ch-status-item">
                            <x-filament::badge color="warning">On Hold</x-filament::badge>
                            <span>Temporarily paused</span>
                        </li>
                        <li class="ch-status-item">
                            <x-filament::badge color="info">Completed</x-filament::badge>
                            <span>Project finished and handed over</span>
                        </li>
                    </ul>

                    <div class="ch-tip">
                        <x-filament::icon icon="heroicon-o-information-circle" class="w-5 h-5 ch-tip-icon" />
                        <span>Need changes to a project? Contact your project manager directly or reach out to support.</span>
                    </div>
                </div>
            </x-filament::section>

            {{-- Invoices --}}
            <x-filament::section
                icon="heroicon-o-banknotes"
                icon-color="success"
                collapsible
                collapsed
            >
                <x-slot name="heading">Invoices &amp; Payments</x-slot>
                <x-slot name="description">View invoices and track payment status</x-slot>

                <div class="ch-prose">
                    <h4>Viewing invoices</h4>
                    <ul>
                        <li>Navigate to <code>Invoices</code> from the sidebar</li>
                        <li>Review all issued invoices with totals, amounts paid, due dates, and status</li>
                        <li>Click any invoice to inspect the full details</li>
                    </ul>

                    <h4>Invoice statuses</h4>
                    <ul class="ch-status-list">
                        <li class="ch-status-item">
                            <x-filament::badge color="info">Sent</x-filament::badge>
                            <span>Invoice has been issued to your account</span>
                        </li>
                        <li class="ch-status-item">
                            <x-filament::badge color="warning">Partially Paid</x-filament::badge>
                            <span>Partial payment received; balance remaining</span>
                        </li>
                        <li class="ch-status-item">
                            <x-filament::badge color="danger">Overdue</x-filament::badge>
                            <span>Payment is past the due date</span>
                        </li>
                        <li class="ch-status-item">
                            <x-filament::badge color="success">Paid</x-filament::badge>
                            <span>Payment received in full</span>
                        </li>
                    </ul>

                    <h4>Making payments</h4>
                    <p>Payment instructions are included on each invoice. If you have questions about payment methods or amounts, contact the project team.</p>
                </div>
            </x-filament::section>

            {{-- Documents --}}
            <x-filament::section
                icon="heroicon-o-document-text"
                icon-color="warning"
                collapsible
                collapsed
            >
                <x-slot name="heading">Documents</x-slot>
                <x-slot name="description">Access approved shared project documents</x-slot>

                <div class="ch-prose">
                    <h4>What's available</h4>
                    <ul>
                        <li><strong>Contracts &amp; agreements</strong> — Signed project contracts</li>
                        <li><strong>Drawings &amp; plans</strong> — Approved architectural and engineering drawings</li>
                        <li><strong>Reports</strong> — Progress reports, safety reports, and QA summaries</li>
                        <li><strong>Certificates</strong> — Completion and payment certificates</li>
                    </ul>

                    <h4>Downloading documents</h4>
                    <p>Click any document to view its details and download a copy to your device. Portal documents are read-only and managed by your project team.</p>

                    <div class="ch-tip">
                        <x-filament::icon icon="heroicon-o-information-circle" class="w-5 h-5 ch-tip-icon" />
                        <span>Need a specific document? Ask your project manager to approve and share it through the portal.</span>
                    </div>
                </div>
            </x-filament::section>

            {{-- Account & Security --}}
            <x-filament::section
                icon="heroicon-o-shield-check"
                icon-color="danger"
                collapsible
                collapsed
            >
                <x-slot name="heading">Account &amp; Security</x-slot>
                <x-slot name="description">Manage your password and session protection</x-slot>

                <div class="ch-prose">
                    <h4>Changing your password</h4>
                    <ul>
                        <li>Click <code>Change Password</code> in the sidebar</li>
                        <li>Enter your current password and your new password</li>
                        <li>Passwords expire every {{ config('security.password.max_age_days', 90) }} days — you'll be prompted when renewal is due</li>
                    </ul>

                    <h4>Two-Factor Authentication (2FA)</h4>
                    <ul>
                        <li>After logging in, you may be asked to verify your identity via email</li>
                        <li>A 6-digit verification code is sent to your email and remains valid for 10 minutes</li>
                    </ul>

                    <h4>Session security</h4>
                    <ul>
                        <li>Sessions expire automatically after inactivity</li>
                        <li>Always log out when using shared or public computers</li>
                        <li>If you suspect unauthorized access, change your password immediately</li>
                    </ul>
                </div>
            </x-filament::section>

            {{-- Mobile Access --}}
            <x-filament::section
                icon="heroicon-o-device-phone-mobile"
                icon-color="primary"
                collapsible
                collapsed
            >
                <x-slot name="heading">Mobile Access</x-slot>
                <x-slot name="description">Access InfraHub on your phone or tablet</x-slot>

                <div class="ch-prose">
                    <p>InfraHub works on any modern mobile browser. For the fastest experience:</p>

                    <div class="ch-step" style="margin-top: 0.75rem;">
                        <span class="ch-step-num">1</span>
                        <div>Open <code>{{ config('app.url') }}/client/login</code> in your phone's browser.</div>
                    </div>
                    <div class="ch-step">
                        <span class="ch-step-num">2</span>
                        <div>Sign in with your portal credentials.</div>
                    </div>
                    <div class="ch-step">
                        <span class="ch-step-num">3</span>
                        <div><strong>Add to Home Screen</strong> — In Safari (iOS), tap Share then Add to Home Screen. In Chrome (Android), open the browser menu and select Add to Home Screen.</div>
                    </div>

                    <div class="ch-tip">
                        <x-filament::icon icon="heroicon-o-sparkles" class="w-5 h-5 ch-tip-icon" />
                        <span>The portal is a Progressive Web App (PWA) — once installed, it launches full-screen like a native app.</span>
                    </div>
                </div>
            </x-filament::section>

            {{-- FAQ --}}
            <x-filament::section
                icon="heroicon-o-question-mark-circle"
                icon-color="gray"
                collapsible
                collapsed
            >
                <x-slot name="heading">Frequently Asked Questions</x-slot>
                <x-slot name="description">Common questions answered</x-slot>

                <div class="ch-prose">
                    <h4>I forgot my password</h4>
                    <p>Click <strong>Forgot Password?</strong> on the login page to receive a reset link by email. Check your spam folder if it does not arrive within 5 minutes.</p>

                    <h4>I can't see my project</h4>
                    <p>Only projects assigned to your client account appear here. Contact your project team if a project needs to be linked.</p>

                    <h4>Can I upload documents?</h4>
                    <p>The client portal is read-only for documents. Send files directly to your project manager or request upload access.</p>

                    <h4>How do I get notified about updates?</h4>
                    <p>Important updates trigger email notifications and appear in the <strong>notification bell</strong> in the top-right corner.</p>

                    <h4>Can I add team members from my company?</h4>
                    <p>Contact your project team to request additional client portal accounts for colleagues.</p>
                </div>
            </x-filament::section>
        </div>

        {{-- Support & Links --}}
        <x-filament::section icon="heroicon-o-phone" icon-color="primary">
            <x-slot name="heading">Need Help?</x-slot>
            <x-slot name="description">Reach out to our support team or access portal links</x-slot>

            <div class="ch-contact-grid">
                <div class="ch-contact-card">
                    <div class="ch-contact-icon">
                        <x-filament::icon icon="heroicon-o-envelope" class="w-5 h-5" />
                    </div>
                    <div>
                        <div class="ch-contact-label">Email Support</div>
                        <div class="ch-contact-value">support@infrahub.click</div>
                    </div>
                </div>
                <div class="ch-contact-card">
                    <div class="ch-contact-icon">
                        <x-filament::icon icon="heroicon-o-globe-alt" class="w-5 h-5" />
                    </div>
                    <div>
                        <div class="ch-contact-label">Client Portal</div>
                        <div class="ch-contact-value">{{ config('app.url') }}/client</div>
                    </div>
                </div>
                <div class="ch-contact-card">
                    <div class="ch-contact-icon">
                        <x-filament::icon icon="heroicon-o-device-phone-mobile" class="w-5 h-5" />
                    </div>
                    <div>
                        <div class="ch-contact-label">Field Mobile App</div>
                        <div class="ch-contact-value">{{ config('app.url') }}/mobile</div>
                    </div>
                </div>
            </div>
        </x-filament::section>
    </div>
</x-filament-panels::page>
