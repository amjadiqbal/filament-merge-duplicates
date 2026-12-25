<x-filament-panels::page>
    @php($this->groups())

    @if ($this->scanWasTruncated)
        <style>
            .fimd-truncated { font-size: .875rem; color: var(--warning-700); }
            .dark .fimd-truncated { color: var(--warning-400); }
        </style>
        <p class="fimd-truncated" role="status">{{ __('merge-duplicates::merge-duplicates.page.truncated') }}</p>
    @endif

    {{ $this->table }}
</x-filament-panels::page>
