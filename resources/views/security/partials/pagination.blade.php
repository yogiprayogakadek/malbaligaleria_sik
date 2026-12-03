<div class="security-permit-pagination">
  <span>Menampilkan {{ $paginator->firstItem() }}–{{ $paginator->lastItem() }} dari {{ $paginator->total() }} {{ $itemLabel }}</span>
  @if($paginator->hasPages())
    <nav class="dt-pagination-nav" aria-label="Navigasi halaman {{ $itemLabel }}">
      @if($paginator->previousPageUrl())<a href="{{ $paginator->previousPageUrl() }}" class="dt-page-btn" rel="prev">Sebelumnya</a>@endif
      <span class="dt-page-btn active" aria-current="page">{{ $paginator->currentPage() }} / {{ $paginator->lastPage() }}</span>
      @if($paginator->nextPageUrl())<a href="{{ $paginator->nextPageUrl() }}" class="dt-page-btn" rel="next">Berikutnya</a>@endif
    </nav>
  @endif
</div>
