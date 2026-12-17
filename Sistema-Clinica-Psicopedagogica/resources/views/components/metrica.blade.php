@props(['rotulo', 'valor', 'detalle' => null, 'href' => null, 'tono' => null])
@if ($href)
<a href="{{ $href }}" class="metrica {{ $tono }}">
@else
<div class="metrica {{ $tono }}">
@endif
    <span class="rotulo">{{ $rotulo }}</span>
    <span class="valor">{{ $valor }}</span>
    @if ($detalle)<span class="detalle">{{ $detalle }} @if($href)↗@endif</span>@endif
@if ($href)
</a>
@else
</div>
@endif