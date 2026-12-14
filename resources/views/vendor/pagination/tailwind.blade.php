@if ($paginator->hasPages())
    <nav role="navigation" aria-label="Navigasi Halaman" class="flex items-center justify-between sm:justify-end gap-1">
        {{-- Previous Page Link --}}
        @if ($paginator->onFirstPage())
            <span aria-disabled="true" aria-label="{{ __('pagination.previous') }}" class="inline-flex items-center justify-center min-w-7 h-7 px-1.5 text-xs font-medium text-slate-300 bg-white border border-slate-200 rounded-lg cursor-not-allowed select-none">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
            </span>
        @else
            <a href="{{ $paginator->previousPageUrl() }}" rel="prev" data-turbo-frame="_self" data-turbo-action="advance" aria-label="{{ __('pagination.previous') }}" class="inline-flex items-center justify-center min-w-7 h-7 px-1.5 text-xs font-medium text-slate-600 bg-white border border-slate-200 rounded-lg hover:bg-slate-50 hover:text-slate-900 transition-colors shadow-2xs">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
            </a>
        @endif

        {{-- Pagination Elements (Compact Window) --}}
        @php
            $compactItems = [];
            if (method_exists($paginator, 'lastPage')) {
                $current = $paginator->currentPage();
                $last = $paginator->lastPage();

                if ($last <= 5) {
                    $compactItems = range(1, $last);
                } else {
                    $start = max(2, $current - 1);
                    $end = min($last - 1, $current + 1);

                    if ($current <= 3) {
                        $start = 2;
                        $end = max(3, min($last - 1, $current + 1));
                    } elseif ($current >= $last - 2) {
                        $end = $last - 1;
                        $start = min($last - 2, max(2, $current - 1));
                    }

                    $compactItems[] = 1;
                    if ($start > 2) {
                        $compactItems[] = '...';
                    }
                    for ($i = $start; $i <= $end; $i++) {
                        $compactItems[] = $i;
                    }
                    if ($end < $last - 1) {
                        $compactItems[] = '...';
                    }
                    $compactItems[] = $last;
                }
            }
        @endphp

        <div class="flex items-center gap-1">
            @if (!empty($compactItems))
                @foreach ($compactItems as $item)
                    @if ($item === '...')
                        <span aria-disabled="true" class="inline-flex items-center justify-center min-w-7 h-7 px-1 text-xs font-medium text-slate-400 select-none">...</span>
                    @elseif ($item === $paginator->currentPage())
                        <span aria-current="page" class="inline-flex items-center justify-center min-w-7 h-7 px-2 text-xs font-bold text-white bg-emerald-600 rounded-lg shadow-2xs font-tabular select-none">{{ $item }}</span>
                    @else
                        <a href="{{ $paginator->url($item) }}" data-turbo-frame="_self" data-turbo-action="advance" class="inline-flex items-center justify-center min-w-7 h-7 px-2 text-xs font-medium text-slate-600 bg-white border border-slate-200 rounded-lg hover:bg-slate-50 hover:text-slate-900 transition-colors shadow-2xs font-tabular">{{ $item }}</a>
                    @endif
                @endforeach
            @else
                @foreach ($elements as $element)
                    @if (is_string($element))
                        <span aria-disabled="true" class="inline-flex items-center justify-center min-w-7 h-7 px-1 text-xs font-medium text-slate-400 select-none">{{ $element }}</span>
                    @endif
                    @if (is_array($element))
                        @foreach ($element as $page => $url)
                            @if ($page == $paginator->currentPage())
                                <span aria-current="page" class="inline-flex items-center justify-center min-w-7 h-7 px-2 text-xs font-bold text-white bg-emerald-600 rounded-lg shadow-2xs font-tabular select-none">{{ $page }}</span>
                            @else
                                <a href="{{ $url }}" data-turbo-frame="_self" data-turbo-action="advance" class="inline-flex items-center justify-center min-w-7 h-7 px-2 text-xs font-medium text-slate-600 bg-white border border-slate-200 rounded-lg hover:bg-slate-50 hover:text-slate-900 transition-colors shadow-2xs font-tabular">{{ $page }}</a>
                            @endif
                        @endforeach
                    @endif
                @endforeach
            @endif
        </div>

        {{-- Next Page Link --}}
        @if ($paginator->hasMorePages())
            <a href="{{ $paginator->nextPageUrl() }}" rel="next" data-turbo-frame="_self" data-turbo-action="advance" aria-label="{{ __('pagination.next') }}" class="inline-flex items-center justify-center min-w-7 h-7 px-1.5 text-xs font-medium text-slate-600 bg-white border border-slate-200 rounded-lg hover:bg-slate-50 hover:text-slate-900 transition-colors shadow-2xs">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
            </a>
        @else
            <span aria-disabled="true" aria-label="{{ __('pagination.next') }}" class="inline-flex items-center justify-center min-w-7 h-7 px-1.5 text-xs font-medium text-slate-300 bg-white border border-slate-200 rounded-lg cursor-not-allowed select-none">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
            </span>
        @endif
    </nav>
@endif
