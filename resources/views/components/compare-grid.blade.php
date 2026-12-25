@php
    /** @var \Filament\Forms\Components\ViewField $field */
    $statePath = $getStatePath();
    $grid = $getViewData()['grid'] ?? ['records' => [], 'rows' => [], 'identical' => 0, 'relations' => [], 'blank' => []];
    $records = $grid['records'];
    $rows = $grid['rows'];
@endphp

<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    <style>
        .fimd { --fimd-line: var(--gray-200); --fimd-muted: var(--gray-500); --fimd-text: var(--gray-950); --fimd-bg: #fff; --fimd-head: var(--gray-50); }
        .dark .fimd { --fimd-line: color-mix(in oklab, #fff 10%, transparent); --fimd-muted: var(--gray-400); --fimd-text: #fff; --fimd-bg: var(--gray-900); --fimd-head: var(--gray-950); }
        .fimd-scroll { overflow-x: auto; scroll-padding-inline-start: 9.5rem; overscroll-behavior-x: contain; border: 1px solid var(--fimd-line); border-radius: .75rem; background: var(--fimd-bg); }
        .fimd-table { width: 100%; table-layout: fixed; border-collapse: separate; border-spacing: 0; font-size: .875rem; line-height: 1.25rem; color: var(--fimd-text); }
        .fimd-table th, .fimd-table td { border-bottom: 1px solid var(--fimd-line); vertical-align: top; text-align: start; }
        .fimd-table tr:last-child td { border-bottom: 0; }
        .fimd-table thead th { background: var(--fimd-head); font-weight: 600; }
        .fimd-field { position: sticky; inset-inline-start: 0; z-index: 1; background: var(--fimd-head); padding: .625rem .75rem; color: var(--fimd-muted); font-weight: 500; border-inline-end: 1px solid var(--fimd-line); }
        .fimd-col { padding: 0; border-inline-start: 1px solid transparent; border-inline-end: 1px solid transparent; }
        .fimd-col.is-kept { border-inline-color: var(--primary-600); }
        .dark .fimd-col.is-kept { border-inline-color: var(--primary-400); }
        .fimd-head-label { display: flex; gap: .625rem; align-items: flex-start; padding: .625rem .75rem; cursor: pointer; }
        .fimd-title { display: block; font-weight: 600; overflow-wrap: anywhere; }
        .fimd-sub { display: block; font-size: .75rem; font-weight: 500; color: var(--fimd-muted); font-variant-numeric: tabular-nums; }
        .fimd-sub.is-kept { color: var(--fimd-text); font-weight: 600; }
        .dark .fimd-sub.is-kept { color: var(--primary-400); }
        .fimd-cell { display: flex; gap: .625rem; align-items: flex-start; padding: .625rem .75rem; cursor: pointer; border-radius: .5rem; margin: .125rem; outline: 1px solid transparent; transition: outline-color 150ms cubic-bezier(.16,1,.3,1), background-color 150ms cubic-bezier(.16,1,.3,1); }
        .fimd-cell:hover { background: var(--fimd-head); }
        .fimd-cell.is-picked { outline-color: var(--primary-600); }
        .dark .fimd-cell.is-picked { outline-color: var(--primary-400); }
        .fimd-cell:has(input:focus-visible), .fimd-head-label:has(input:focus-visible) { outline: 2px solid var(--primary-600); outline-offset: -2px; }
        .fimd input[type=radio] { accent-color: var(--primary-600); margin-top: .1875rem; flex: none; width: 1rem; height: 1rem; }
        .fimd-value { overflow-wrap: anywhere; display: -webkit-box; -webkit-line-clamp: 3; -webkit-box-orient: vertical; overflow: hidden; }
        .fimd-empty { color: var(--fimd-muted); font-style: italic; }
        .fimd-note { margin-top: .75rem; font-size: .8125rem; color: var(--fimd-muted); }
        .fimd-related { margin-top: 1rem; }
        .fimd-related h4 { font-size: .875rem; font-weight: 600; color: var(--fimd-text); margin-bottom: .375rem; }
        .fimd-related ul { display: grid; gap: .25rem; font-size: .8125rem; color: var(--fimd-muted); font-variant-numeric: tabular-nums; }
        .fimd-rel-part { margin-inline-start: .5rem; }
        .fimd-rel-part::before { content: "·"; margin-inline-end: .5rem; color: var(--fimd-muted); }
        .fimd-related strong { color: var(--fimd-text); font-weight: 600; }
        @media (prefers-reduced-motion: reduce) { .fimd-cell { transition: none; } }
    </style>

    <div
        class="fimd"
        wire:key="fimd-{{ md5($statePath.'|'.implode(',', array_column($records, 'key'))) }}"
        x-data="{
            state: $wire.{{ $applyStateBindingModifiers("\$entangle('{$statePath}')") }},
            blank: @js($grid['blank']),
            order: @js(array_column($records, 'key')),
            keep(key) {
                if (! this.state) this.state = { survivor: key, sources: {} };
                this.state.survivor = key;
                const sources = {};
                for (const attribute of Object.keys(this.blank)) {
                    const candidates = [key, ...this.order.filter((other) => other !== key)];
                    sources[attribute] = candidates.find((candidate) => ! this.blank[attribute][candidate]) ?? key;
                }
                this.state.sources = sources;
            },
        }"
    >
        <div class="fimd-scroll">
            <table class="fimd-table" style="min-width: calc(9.5rem + {{ max(count($records), 1) }} * 13rem)">
                <colgroup>
                    <col style="width: 9.5rem">
                    @foreach ($records as $record)
                        <col>
                    @endforeach
                </colgroup>
                <thead>
                    <tr>
                        <th class="fimd-field" scope="col">{{ __('merge-duplicates::merge-duplicates.modal.field') }}</th>
                        @foreach ($records as $record)
                            <th
                                class="fimd-col"
                                scope="col"
                                x-bind:class="{ 'is-kept': state?.survivor === @js($record['key']) }"
                            >
                                <label class="fimd-head-label">
                                    <input
                                        type="radio"
                                        name="{{ $statePath }}-survivor"
                                        value="{{ $record['key'] }}"
                                        x-bind:checked="state?.survivor === @js($record['key'])"
                                        x-on:change="keep(@js($record['key']))"
                                    />
                                    <span>
                                        <span class="fimd-title" translate="no">{{ $record['title'] }}</span>
                                        <span
                                            class="fimd-sub"
                                            x-bind:class="{ 'is-kept': state?.survivor === @js($record['key']) }"
                                            x-text="state?.survivor === @js($record['key']) ? @js(__('merge-duplicates::merge-duplicates.modal.kept')) : @js(__('merge-duplicates::merge-duplicates.modal.merged_away'))"
                                        >{{ $record['is_default_survivor'] ? __('merge-duplicates::merge-duplicates.modal.kept') : __('merge-duplicates::merge-duplicates.modal.merged_away') }}</span>
                                        @if (filled($record['meta']))
                                            <span class="fimd-sub">{{ $record['meta'] }}</span>
                                        @endif
                                    </span>
                                </label>
                            </th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @forelse ($rows as $row)
                        <tr>
                            <th class="fimd-field" scope="row">{{ $row['label'] }}</th>
                            @foreach ($records as $record)
                                @php($value = $row['values'][$record['key']] ?? null)
                                <td class="fimd-col" x-bind:class="{ 'is-kept': state?.survivor === @js($record['key']) }">
                                    <label
                                        class="fimd-cell"
                                        x-bind:class="{ 'is-picked': state?.sources?.[@js($row['attribute'])] === @js($record['key']) }"
                                    >
                                        <input
                                            type="radio"
                                            name="{{ $statePath }}-{{ $row['attribute'] }}"
                                            value="{{ $record['key'] }}"
                                            x-bind:checked="state?.sources?.[@js($row['attribute'])] === @js($record['key'])"
                                            x-on:change="state.sources[@js($row['attribute'])] = @js($record['key'])"
                                            aria-label="{{ $row['label'] }}: {{ $value ?? __('merge-duplicates::merge-duplicates.modal.empty') }} ({{ $record['title'] }})"
                                        />
                                        @if ($value === null)
                                            <span class="fimd-empty">{{ __('merge-duplicates::merge-duplicates.modal.empty') }}</span>
                                        @else
                                            <span class="fimd-value" title="{{ $value }}" translate="no">{{ $value }}</span>
                                        @endif
                                    </label>
                                </td>
                            @endforeach
                        </tr>
                    @empty
                        <tr>
                            <td class="fimd-note" colspan="{{ count($records) + 1 }}" style="padding: .75rem;">
                                {{ __('merge-duplicates::merge-duplicates.modal.no_differences') }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($grid['identical'] > 0)
            <p class="fimd-note">{{ trans_choice('merge-duplicates::merge-duplicates.modal.identical_hidden', $grid['identical'], ['count' => $grid['identical']]) }}</p>
        @endif

        <div class="fimd-related" x-data="{ sources: @js(collect($grid['relations'])->map(fn (array $relation): array => array_map('strval', array_keys($relation['counts'])))->values()->all()) }">
            <h4>{{ __('merge-duplicates::merge-duplicates.modal.related') }}</h4>
            <p
                class="fimd-note"
                style="margin-top: 0;"
                x-show="! sources.some((keys) => keys.some((key) => key !== String(state?.survivor)))"
            >{{ __('merge-duplicates::merge-duplicates.modal.related_none') }}</p>
            @if ($grid['relations'] !== [])
                <ul>
                    @foreach (array_values($grid['relations']) as $index => $relation)
                        <li x-show="sources[{{ $index }}].some((key) => key !== String(state?.survivor))">
                            <strong>{{ $relation['label'] }}</strong>
                            @foreach ($relation['counts'] as $key => $count)
                                <span class="fimd-rel-part" x-show="String(state?.survivor) !== @js((string) $key)">{{ __('merge-duplicates::merge-duplicates.modal.related_from', ['count' => $count, 'title' => $relation['titles'][$key]]) }}</span>
                            @endforeach
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    </div>
</x-dynamic-component>
