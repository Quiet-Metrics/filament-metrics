{{-- Styles en ligne : la feuille d'un panel ne compile pas les classes d'un
     paquet, et rien n'est à publier. Les couleurs viennent de celles du panel. --}}
@php($max = max([1, ...array_column($rows, 'value')]))

<x-filament-widgets::widget>
    <x-filament::section :heading="$heading">
        @if ($tabs !== [])
            <x-filament::tabs :label="$heading" style="margin-bottom: 1rem;">
                @foreach ($tabs as $key => $label)
                    <x-filament::tabs.item :active="$key === $active" wire:click="$set('dimension', '{{ $key }}')">{{ $label }}</x-filament::tabs.item>
                @endforeach
            </x-filament::tabs>
        @endif

        @if ($status !== 'ok')
            <p role="status">{{ __('quiet-metrics-filament::messages.status.'.$status) }}</p>
        @elseif ($rows === [])
            <p role="status">{{ $empty ?? __('quiet-metrics-filament::messages.empty') }}</p>
        @else
            <div role="region" tabindex="0" aria-label="{{ $heading }}" style="overflow-x: auto;">
            <table style="width: 100%; border-collapse: collapse; font-size: 0.875rem; font-variant-numeric: tabular-nums;">
                <caption style="position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%);">{{ $heading }}</caption>
                <thead>
                    <tr>
                        @foreach ($columns as $column)
                            <th scope="col" style="padding: 0 0.5rem 0.5rem {{ $loop->first ? '0.5rem' : '0.25rem' }}; font-weight: 500; white-space: nowrap; text-align: {{ $loop->first ? 'start' : 'end' }};">{{ $column }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rows as $row)
                        <tr>
                            <th scope="row" style="position: relative; width: 99%; min-width: 5.5rem; padding: 0.375rem 0.5rem; font-weight: 400; text-align: start; overflow-wrap: anywhere;">
                                <span aria-hidden="true" style="position: absolute; inset-block: 2px; inset-inline-start: 0; width: {{ round($row['value'] / $max * 100, 1) }}%; border-radius: 0.375rem; background: color-mix(in oklab, var(--primary-500) 16%, transparent);"></span>
                                @if ($row['filter'] ?? null)
                                    <button type="button" wire:click="$dispatch('quiet-metrics-filter', @js($row['filter']))" title="{{ __('quiet-metrics-filament::messages.filter_by') }}" style="position: relative; text-align: start; text-decoration: underline dotted; text-underline-offset: 0.25rem; cursor: pointer;">{{ $row['label'] }}</button>
                                @else
                                    <span style="position: relative;">{{ $row['label'] }}</span>
                                @endif
                            </th>
                            @foreach ($row['cells'] as $cell)
                                <td style="padding: 0.375rem 0.5rem 0.375rem 0.25rem; text-align: end; white-space: nowrap;">{{ $cell }}</td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
            </div>

            @if ($note !== null)
                <p style="margin-top: 0.75rem; font-size: 0.75rem;">{{ $note }}</p>
            @endif
        @endif
    </x-filament::section>
</x-filament-widgets::widget>
