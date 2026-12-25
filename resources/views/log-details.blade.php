@php
    /** @var \AmjadIqbal\FilamentMergeDuplicates\Models\MergeLog $log */
    $display = fn ($value) => $value === null || $value === '' ? null : (is_scalar($value) ? (string) $value : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
@endphp
<style>
    .fimd-log { display: grid; gap: 1.5rem; font-size: .875rem; color: var(--gray-950); }
    .dark .fimd-log { color: #fff; }
    .fimd-log h3 { font-weight: 600; margin-bottom: .5rem; }
    .fimd-log table { width: 100%; border-collapse: collapse; }
    .fimd-log th, .fimd-log td { text-align: start; padding: .5rem .625rem; border-bottom: 1px solid var(--gray-200); vertical-align: top; overflow-wrap: anywhere; }
    .dark .fimd-log th, .dark .fimd-log td { border-color: color-mix(in oklab, #fff 10%, transparent); }
    .fimd-log thead th { color: var(--gray-500); font-weight: 500; font-size: .8125rem; }
    .fimd-log .muted { color: var(--gray-500); }
    .dark .fimd-log .muted, .dark .fimd-log thead th { color: var(--gray-400); }
    .fimd-log ul { display: grid; gap: .25rem; font-variant-numeric: tabular-nums; }
</style>
<div class="fimd-log">
    <section>
        <h3>{{ __('merge-duplicates::merge-duplicates.log.details.changes') }}</h3>
        @if (empty($log->survivor_changes))
            <p class="muted">{{ __('merge-duplicates::merge-duplicates.log.details.no_changes') }}</p>
        @else
            <table>
                <thead>
                    <tr>
                        <th scope="col">{{ __('merge-duplicates::merge-duplicates.modal.field') }}</th>
                        <th scope="col">{{ __('merge-duplicates::merge-duplicates.log.details.from') }}</th>
                        <th scope="col">{{ __('merge-duplicates::merge-duplicates.log.details.to') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($log->survivor_changes as $attribute => $change)
                        <tr>
                            <th scope="row">{{ \Illuminate\Support\Str::headline($attribute) }}</th>
                            <td>{!! e($display($change['from'])) ?: '<span class="muted">'.e(__('merge-duplicates::merge-duplicates.modal.empty')).'</span>' !!}</td>
                            <td>{!! e($display($change['to'])) ?: '<span class="muted">'.e(__('merge-duplicates::merge-duplicates.modal.empty')).'</span>' !!} <span class="muted">(#{{ $change['source'] }})</span></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </section>

    <section>
        <h3>{{ __('merge-duplicates::merge-duplicates.log.details.moves') }}</h3>
        @if (empty($log->relation_moves))
            <p class="muted">{{ __('merge-duplicates::merge-duplicates.modal.related_none') }}</p>
        @else
            <ul>
                @foreach (collect($log->relation_moves)->groupBy('relation') as $relation => $moves)
                    <li>
                        <strong>{{ \Illuminate\Support\Str::headline($relation) }}</strong>:
                        {{ $moves->sum(fn (array $move): int => $move['kind'] === 'has' ? count($move['keys']) : count($move['moved'])) }}
                        <span class="muted">(#{{ $moves->pluck('loser')->unique()->implode(', #') }} → #{{ $log->survivor_id }})</span>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    <section>
        <h3>{{ __('merge-duplicates::merge-duplicates.log.details.removed') }}</h3>
        <ul>
            @foreach ($log->losers as $key => $attributes)
                <li>#{{ $key }} <span class="muted">{{ $attributes['name'] ?? $attributes['email'] ?? $attributes['title'] ?? '' }}</span></li>
            @endforeach
        </ul>
    </section>
</div>
