@php
    [$title, $text] = match (filament()->getCurrentOrDefaultPanel()->getId()) {
        'admin' => ['Platform administration', 'Companies, accounts and settings for the whole of InfraHub.'],
        'client' => ['Follow your project', 'Progress, documents and invoices from your project team, as they are issued.'],
        default => ['Every project, on one record', 'Drawings, site diaries, approvals and payments, shared with the people who build and supervise the work.'],
    };
@endphp
<aside class="ih-auth-side">
    <div class="ih-auth-side-text">
        <p class="ih-auth-side-title">{{ $title }}</p>
        <p>{{ $text }}</p>
    </div>

    {{-- Elevation drawing of a cable-stayed bridge, after the bridge in the logo. --}}
    <svg class="ih-auth-drawing" viewBox="0 0 800 560" preserveAspectRatio="xMidYMax meet" fill="none" aria-hidden="true">
        <g class="ih-auth-stays">
            @for ($i = 1; $i <= 11; $i++)
                @php $anchor = 66 + (11 - $i) * 15; @endphp
                <path pathLength="1" d="M394 {{ $anchor }}L{{ 394 - $i * 34 }} 372M406 {{ $anchor }}L{{ 406 + $i * 34 }} 372" />
            @endfor
        </g>
        <g class="ih-auth-structure">
            <path d="M386 470L393 40H407L414 470M389 300H411M390 240H410" />
            <path d="M-3000 372H3800M-3000 382H3800" />
            <path d="M362 470H438V492H362ZM374 492V506M400 492V506M426 492V506" />
            <path d="M20 382V452M32 382V452M768 382V452M780 382V452M8 452H44V466H8ZM756 452H792V466H756Z" />
        </g>
        <path class="ih-auth-ground" d="M-3000 430H-60C40 436 90 462 180 470S330 486 400 486 560 484 630 470 780 436 860 430H3800" />
        <g class="ih-auth-dimension">
            <path d="M26 520H774M26 512V528M400 512V528M774 512V528" />
            <text x="26" y="546" text-anchor="middle">0+000</text>
            <text x="400" y="546" text-anchor="middle">0+180</text>
            <text x="774" y="546" text-anchor="middle">0+360</text>
        </g>
    </svg>
</aside>
