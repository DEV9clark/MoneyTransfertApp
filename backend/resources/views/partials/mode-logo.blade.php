{{-- Logo d'un mode de transfert : NISI'S, ou logo officiel de l'opérateur (public/images/operators/<code>.png), sinon pastille --}}
@php
    $file = $mode->provider === 'nisis' ? 'images/logo.png' : 'images/operators/' . $mode->code . '.png';
    $hasLogo = is_file(public_path($file));
@endphp
@if($hasLogo)
    <img src="{{ asset($file) }}" alt="{{ $mode->label }}" class="w-9 h-9 rounded-lg object-contain bg-white border border-gray-200 flex-shrink-0">
@else
    <span class="w-9 h-9 rounded-lg flex items-center justify-center flex-shrink-0 text-xs font-bold {{ $mode->kind === 'card' ? 'bg-gray-100 text-gray-600' : 'bg-orange-100 text-orange-700' }}">
        {{ mb_strtoupper(mb_substr($mode->label, 0, 2)) }}
    </span>
@endif
