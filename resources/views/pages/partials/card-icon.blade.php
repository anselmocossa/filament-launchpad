{{-- Icon of a card. Either a Blade icon name (heroicon-o-truck) or
     "img:<path or URL>" for a picture, such as the logo of the product a card
     opens ("img:images/logo/zkbio.png" is served through asset()).
     Expects: $icon, $size (px), and optionally $style and $class. --}}
@php
    $lpIcon = (string) ($icon ?? '');
    $lpSize = (int) ($size ?? 20);
    $lpStyle = (string) ($style ?? '');
    $lpClass = (string) ($class ?? '');
@endphp
@if (str_starts_with($lpIcon, 'img:'))
    @php
        $lpSrc = trim(substr($lpIcon, 4));
        $lpSrc = preg_match('#^(https?:)?//#i', $lpSrc) ? $lpSrc : asset(ltrim($lpSrc, '/'));
    @endphp
    <img src="{{ $lpSrc }}" alt="" @if ($lpClass !== '') class="{{ $lpClass }}" @endif style="height:{{ $lpSize }}px;width:auto;max-width:100%;object-fit:contain;{{ $lpStyle }}">
@elseif ($lpIcon !== '')
    @svg($lpIcon, $lpClass, ['style' => 'width:'.$lpSize.'px;height:'.$lpSize.'px;'.$lpStyle])
@endif
