@props([
    'team' => null,
    'size' => 'sm',
    'showName' => false,
    'codeClass' => '',
    'nameClass' => 'text-xs font-normal text-slate-400',
    'fallback' => 'TBD',
    'reverse' => false,
])

@php
    $sizeClasses = match ($size) {
        'xs' => 'h-3.5 w-3.5',
        'sm' => 'h-4 w-4',
        'md' => 'h-5 w-5',
        'lg' => 'h-7 w-7',
        default => 'h-4 w-4',
    };
    $logoUrl = $team?->logo_url ?? null;
    $code = $team?->code ?? $fallback;
    $name = $team?->name ?? null;
@endphp

<span {{ $attributes->merge(['class' => 'inline-flex items-center gap-1.5']) }}>
    @if($reverse)
        {{ $slot }}
        @if($showName && $name)
            <span class="{{ $nameClass }}">{{ $name }}</span>
        @endif
        <span class="{{ $codeClass }}">{{ $code }}</span>
        @if($logoUrl)
            <img src="{{ $logoUrl }}" alt="{{ $code }} logo" loading="lazy"
                 style="height:1em;width:1em;object-fit:contain;flex-shrink:0;vertical-align:middle;" />
        @endif
    @else
        @if($logoUrl)
            <img src="{{ $logoUrl }}" alt="{{ $code }} logo" loading="lazy"
                 style="height:1em;width:1em;object-fit:contain;flex-shrink:0;vertical-align:middle;" />
        @endif
        <span class="{{ $codeClass }}">{{ $code }}</span>
        @if($showName && $name)
            <span class="{{ $nameClass }}">{{ $name }}</span>
        @endif
        {{ $slot }}
    @endif
</span>
