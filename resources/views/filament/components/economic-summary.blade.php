@php($money = fn ($value) => $value === null ? 'Sin calcular' : number_format((float) $value, 2, ',', '.') . ' €')
<div class="space-y-3 rounded-xl border border-gray-200 bg-white p-4 text-sm dark:border-gray-700 dark:bg-gray-900">
    <div class="flex justify-between gap-3"><span class="text-gray-500">Precio ordinario</span><span>{{ $money($ordinary) }}</span></div>
    @foreach (($applied ?? []) as $item)
        @php($amount = (float) ($item['amount'] ?? 0))
        <div class="flex justify-between gap-3"><span>{{ $item['label'] ?? 'Ajuste comercial' }}</span><span class="{{ $amount > 0 ? 'text-success-600' : ($amount < 0 ? 'text-warning-600' : '') }}">{{ $amount > 0 ? '−' : ($amount < 0 ? '+' : '') }}{{ $money(abs($amount)) }}</span></div>
    @endforeach
    @if (! empty($warning))
        <div class="rounded-lg bg-warning-50 p-2 text-warning-700 dark:bg-warning-950 dark:text-warning-300">{{ $warning }}</div>
    @endif
    <div class="border-t border-gray-200 pt-3 dark:border-gray-700"><div class="flex items-baseline justify-between gap-3"><span class="font-semibold">Importe final</span><span class="text-2xl font-bold text-primary-600">{{ $money($final) }}</span></div></div>
    <div class="flex justify-between gap-3 text-gray-500"><span>Equivalente por participante</span><span>{{ $money($participants > 0 && $final !== null ? $final / $participants : null) }}</span></div>
    @if ($saving !== null && $final !== null)
        <div class="flex justify-between gap-3 {{ $saving < 0 ? 'text-warning-600' : 'text-success-600' }}"><span>{{ $saving < 0 ? 'Incremento' : 'Ahorro' }}</span><span>{{ $money(abs($saving)) }} ({{ number_format(abs($savingPercent), 2, ',', '.') }} %)</span></div>
    @endif
</div>