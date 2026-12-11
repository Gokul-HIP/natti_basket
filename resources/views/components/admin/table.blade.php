@props([
    'headers' => [],
])

<div {{ $attributes->merge(['class' => 'overflow-x-auto']) }}>
    <table class="min-w-[720px] w-full text-left border-collapse">
        @if ($headers !== [] || isset($head))
            <thead>
                <tr class="bg-table-head text-table-head-text font-label-sm uppercase tracking-wider border-b border-border-subtle">
                    @isset($head)
                        {{ $head }}
                    @else
                        @foreach ($headers as $header)
                            @if (is_array($header))
                                <th class="whitespace-nowrap py-2.5 px-3 {{ $header['class'] ?? '' }}">{{ $header['label'] }}</th>
                            @else
                                <th class="whitespace-nowrap py-2.5 px-3">{{ $header }}</th>
                            @endif
                        @endforeach
                    @endisset
                </tr>
            </thead>
        @endif

        <tbody class="divide-y divide-surface-container-low font-body-sm text-on-surface">
            {{ $slot }}
        </tbody>
    </table>
</div>
