<div role="group" aria-label="{{ __('quiet-metrics-filament::messages.filters') }}" style="display: flex; flex-wrap: wrap; align-items: center; gap: 0.5rem;">
    @foreach ($filters as $dimension => $value)
        <x-filament::button
            wire:key="quiet-metrics-filter-{{ $dimension }}"
            wire:click="removeFilter('{{ $dimension }}')"
            color="gray"
            size="sm"
            icon="heroicon-m-x-mark"
            icon-position="after"
            :title="__('quiet-metrics-filament::messages.remove_filter')"
        >
            {{ __('quiet-metrics-filament::messages.filter', [
                'dimension' => __('quiet-metrics-filament::messages.dimensions.'.$dimension),
                'value' => \QuietMetrics\Filament\Labels::dimension($dimension, $value),
            ]) }}
        </x-filament::button>
    @endforeach
    <span style="font-size: 0.875rem;">{{ __('quiet-metrics-filament::messages.filter_note') }}</span>
</div>
