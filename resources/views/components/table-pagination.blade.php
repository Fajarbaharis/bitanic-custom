@props([
    'paginator',
    'options' => [10, 25, 50, 100],
    'pageName' => null,
    'perPageName' => 'per_page',
])

@php
    $resolvedPageName = $pageName ?: (method_exists($paginator, 'getPageName') ? $paginator->getPageName() : 'page');
    $total = method_exists($paginator, 'total') ? $paginator->total() : $paginator->count();
    $firstItem = method_exists($paginator, 'firstItem') ? $paginator->firstItem() : ($total > 0 ? 1 : 0);
    $lastItem = method_exists($paginator, 'lastItem') ? $paginator->lastItem() : $total;
    $currentPerPage = method_exists($paginator, 'perPage') ? (int) $paginator->perPage() : (int) request($perPageName, 10);
    if (!in_array($currentPerPage, $options, true)) {
        $currentPerPage = in_array(10, $options, true) ? 10 : $options[0];
    }
    $selectId = 'per_page_select_' . ($attributes->get('id') ?? str_replace('.', '_', uniqid($resolvedPageName . '_', true)));
@endphp

<div {{ $attributes->merge(['class' => 'flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 p-3.5 border-t border-slate-100 bg-slate-50/60 text-xs text-slate-600']) }}>
    <!-- Left: Data count info & Per-page selector -->
    <div class="flex flex-wrap items-center gap-3">
        <div class="text-slate-600 font-medium">
            @if($total > 0)
                Menampilkan <span class="font-semibold text-slate-900 font-tabular">{{ $firstItem }}–{{ $lastItem }}</span> dari <span class="font-semibold text-slate-900 font-tabular">{{ number_format($total, 0, ',', '.') }}</span> data
            @else
                <span class="text-slate-500">Tidak ada data untuk ditampilkan</span>
            @endif
        </div>

        <div class="flex items-center gap-1.5 text-slate-500 text-xs">
            <span class="text-slate-300">|</span>
            <label for="{{ $selectId }}" class="text-slate-600 font-medium">Tampilkan:</label>
            <select
                id="{{ $selectId }}"
                aria-label="Pilih jumlah baris per halaman"
                onchange="if (window.navigateTablePagination) { window.navigateTablePagination(this); } else { window.location.href = this.value; }"
            >
                @foreach($options as $option)
                    <option
                        value="{{ request()->fullUrlWithQuery([$perPageName => $option, $resolvedPageName => 1]) }}"
                        @selected($currentPerPage === $option)
                    >
                        {{ $option }} baris
                    </option>
                @endforeach
            </select>
        </div>
    </div>

    <!-- Right: Page Navigation Links -->
    @if($paginator->hasPages())
        <div class="flex items-center justify-end">
            {{ $paginator->onEachSide(1)->links() }}
        </div>
    @endif
</div>
