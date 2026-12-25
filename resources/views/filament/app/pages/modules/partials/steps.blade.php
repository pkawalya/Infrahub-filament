{{-- Where the records stand: one small count per status. $steps: [['label' =>, 'count' =>, 'tone' =>], ...] --}}
<div class="ih-steps" role="list" aria-label="Records by status">
    @foreach($steps as $step)
        <span role="listitem" class="ih-chip {{ $step['count'] ? 'ih-chip--'.($step['tone'] ?? 'gray') : '' }}"><b>{{ $step['count'] }}</b> {{ $step['label'] }}</span>
    @endforeach
</div>
