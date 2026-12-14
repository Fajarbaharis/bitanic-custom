@props([
    'title' => 'Terdapat kesalahan pada isian form:',
    'exclude' => [],
])

@php
    $displayErrors = [];
    if (isset($errors) && $errors->any()) {
        $excluded = array_flip((array) $exclude);
        foreach ($errors->getMessages() as $key => $messages) {
            if (! isset($excluded[$key])) {
                foreach ($messages as $msg) {
                    $displayErrors[] = $msg;
                }
            }
        }
    }
@endphp

@if(! empty($displayErrors))
    <div {{ $attributes->merge(['class' => 'p-3.5 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs space-y-1']) }} role="alert">
        <div class="flex items-center gap-2 font-semibold">
            <svg class="w-4 h-4 text-rose-600 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <circle cx="12" cy="12" r="10"></circle>
                <line x1="12" x2="12" y1="8" y2="12"></line>
                <line x1="12" x2="12.01" y1="16" y2="16"></line>
            </svg>
            <span>{{ $title }}</span>
        </div>
        <ul class="list-disc list-inside space-y-0.5 text-rose-700 pl-1">
            @foreach($displayErrors as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif
