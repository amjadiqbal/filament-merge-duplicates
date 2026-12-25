<x-filament-panels::page>
    @php($this->groups())

    @if ($this->scanWasTruncated)
        <style>
            /* No warm 700+ shades (no-brown rule): neutral text, a solid warning line marks it. */
            .fimd-truncated { font-size: .875rem; color: var(--gray-950); border-inline-start: 3px solid var(--warning-500); padding: .25rem 0 .25rem .75rem; }
            .dark .fimd-truncated { color: #fff; }
        </style>
        <p class="fimd-truncated" role="status">{{ __('merge-duplicates::merge-duplicates.page.truncated') }}</p>
    @endif

    {{ $this->table }}
</x-filament-panels::page>
