@if ($paginator->hasPages())
    <nav class="is-pagination" role="navigation" aria-label="Pagination Navigation">
        <div class="is-pagination-info">
            @if ($paginator->firstItem())
                Showing <strong>{{ number_format($paginator->firstItem()) }}</strong>&ndash;<strong>{{ number_format($paginator->lastItem()) }}</strong> of <strong>{{ number_format($paginator->total()) }}</strong>
            @endif
        </div>

        <ul class="pagination is-pagination-list">
            {{-- Previous Page Link --}}
            @if ($paginator->onFirstPage())
                <li class="is-page-item is-disabled" aria-disabled="true" aria-label="Previous">
                    <span class="is-page-link" aria-hidden="true">&lsaquo; Prev</span>
                </li>
            @else
                <li class="is-page-item">
                    <a class="is-page-link" href="{{ $paginator->previousPageUrl() }}" rel="prev" aria-label="Previous">&lsaquo; Prev</a>
                </li>
            @endif

            {{-- Pagination Elements --}}
            @foreach ($elements as $element)
                @if (is_string($element))
                    <li class="is-page-item is-disabled" aria-disabled="true"><span class="is-page-link is-dots">{{ $element }}</span></li>
                @endif

                @if (is_array($element))
                    @foreach ($element as $page => $url)
                        @if ($page == $paginator->currentPage())
                            <li class="is-page-item is-active" aria-current="page"><span class="is-page-link">{{ $page }}</span></li>
                        @else
                            <li class="is-page-item"><a class="is-page-link" href="{{ $url }}">{{ $page }}</a></li>
                        @endif
                    @endforeach
                @endif
            @endforeach

            {{-- Next Page Link --}}
            @if ($paginator->hasMorePages())
                <li class="is-page-item">
                    <a class="is-page-link" href="{{ $paginator->nextPageUrl() }}" rel="next" aria-label="Next">Next &rsaquo;</a>
                </li>
            @else
                <li class="is-page-item is-disabled" aria-disabled="true" aria-label="Next">
                    <span class="is-page-link" aria-hidden="true">Next &rsaquo;</span>
                </li>
            @endif
        </ul>
    </nav>
@endif
