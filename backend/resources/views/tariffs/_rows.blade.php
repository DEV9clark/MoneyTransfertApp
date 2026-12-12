{{-- Tranches d'un corridor (ou de la grille générale) --}}
@php
    $kindLabels = ['' => __('All modes'), 'cash_pickup' => __('Agency cash'), 'mobile_money' => __('Mobile money')];
@endphp
<div class="overflow-x-auto">
    <table class="rt w-full whitespace-nowrap">
        <thead>
            <tr class="bg-gray-50 text-left text-xs font-semibold text-gray-500 uppercase tracking-wider">
                <th class="px-4 py-2">{{ __('Type') }}</th>
                <th class="px-4 py-2">{{ __('Receiving mode') }}</th>
                <th class="px-4 py-2">{{ __('Range') }}</th>
                <th class="px-4 py-2">{{ __('Fee') }}</th>
                <th class="px-4 py-2 text-right">{{ __('Actions') }}</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-gray-100">
            @forelse($rows as $t)
            @php $payload = $t->only(['id', 'origin_country_id', 'destination_country_id', 'type', 'payout_kind', 'min_amount', 'max_amount', 'fee_type', 'fee_amount', 'fee_percent']); @endphp
            <tr>
                <td class="px-4 py-2 text-sm">
                    @if($t->type === 'send')
                        <span class="px-2 py-0.5 rounded-full text-xs font-semibold bg-navy-100 text-navy-700">{{ __('Sending') }}</span>
                    @else
                        <span class="px-2 py-0.5 rounded-full text-xs font-semibold bg-purple-100 text-purple-700">{{ __('Withdrawal') }}</span>
                    @endif
                </td>
                <td class="px-4 py-2 text-sm text-gray-700">{{ $kindLabels[$t->payout_kind ?? ''] ?? $t->payout_kind }}</td>
                <td class="px-4 py-2 text-sm text-gray-700">
                    {{ number_format($t->min_amount, 0, ',', ' ') }} – {{ $t->max_amount !== null ? number_format($t->max_amount, 0, ',', ' ') : '∞' }}
                </td>
                <td class="px-4 py-2 text-sm font-bold text-gray-900">{{ $t->feeLabel() }}</td>
                <td class="px-4 py-2 text-right text-sm font-medium">
                    <button onclick='editTariff(@json($payload))' class="text-indigo-600 hover:text-indigo-900 mr-3">{{ __('Edit') }}</button>
                    <button onclick="deleteTariff({{ $t->id }})" class="text-red-600 hover:text-red-900">{{ __('Delete') }}</button>
                </td>
            </tr>
            @empty
            <tr><td colspan="5" class="px-6 py-4 text-center text-sm text-gray-500">{{ __('No range.') }}</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
