@if ($paginator->hasPages())
<div class="paginacion">
    <span>Mostrando {{ $paginator->firstItem() }}–{{ $paginator->lastItem() }} de {{ $paginator->total() }}</span>
    <nav aria-label="Paginación">
        @if ($paginator->onFirstPage())<span class="inactivo">‹ Anterior</span>@else<a href="{{ $paginator->previousPageUrl() }}">‹ Anterior</a>@endif
        <span class="actual">{{ $paginator->currentPage() }}</span>
        @if ($paginator->hasMorePages())<a href="{{ $paginator->nextPageUrl() }}">Siguiente ›</a>@else<span class="inactivo">Siguiente ›</span>@endif
    </nav>
</div>
@endif