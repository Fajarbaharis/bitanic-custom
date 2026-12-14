@props(['items' => []])

@if(count($items) > 0)
    @if(! request()->attributes->get('__bitanic_breadcrumb_pushed'))
        @php
            request()->attributes->set('__bitanic_breadcrumb_pushed', true);
        @endphp
        @push('header_breadcrumb')
            <nav aria-label="Breadcrumb" class="flex items-center gap-2 text-xs text-slate-500 font-medium truncate">
                @foreach($items as $index => $item)
                    @if($index > 0)
                        <span aria-hidden="true" class="text-slate-300">/</span>
                    @endif

                    @php
                        $isLast = $index === count($items) - 1;
                    @endphp

                    @if(!$isLast && !empty($item['url']))
                        <a href="{{ $item['url'] }}" class="hover:text-slate-800 transition-colors truncate">
                            {{ $item['label'] }}
                        </a>
                    @else
                        <span @class(['text-slate-800 font-semibold truncate' => $isLast, 'truncate' => !$isLast]) @if($isLast) aria-current="page" @endif>
                            {{ $item['label'] }}
                        </span>
                    @endif
                @endforeach
            </nav>
        @endpush
    @endif

    <nav aria-label="Breadcrumb" {{ $attributes->merge(['class' => 'flex flex-wrap items-center gap-2 text-xs text-slate-500 font-medium mb-1 lg:hidden']) }}>
        @foreach($items as $index => $item)
            @if($index > 0)
                <span aria-hidden="true">/</span>
            @endif

            @php
                $isLast = $index === count($items) - 1;
            @endphp

            @if(!$isLast && !empty($item['url']))
                <a href="{{ $item['url'] }}" class="hover:text-slate-800 transition-colors">
                    {{ $item['label'] }}
                </a>
            @else
                <span @class(['text-slate-800 font-semibold' => $isLast]) @if($isLast) aria-current="page" @endif>
                    {{ $item['label'] }}
                </span>
            @endif
        @endforeach
    </nav>
@endif
