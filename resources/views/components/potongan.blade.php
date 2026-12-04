@props(['value', 'prefix' => 'TK '])
{{-- $value = potongan (%). Ditampilkan sebagai persentase TK yang diterima: potongan 2% → 98%, tanpa potongan → 100%. --}}
@php
    $cls = $value <= 0 ? 'bg-bps-green-50 text-bps-green-700 ring-bps-green/40' : ($value < 2 ? 'bg-amber-50 text-amber-700 ring-amber-600/25' : 'bg-rose-50 text-rose-700 ring-rose-600/20');
    $tk = rtrim(rtrim(number_format(100 - max(0, $value), 2, ',', '.'), '0'), ',');
@endphp
<span {{ $attributes->merge(['class' => 'chip tabular-nums '.$cls]) }} title="{{ $value <= 0 ? 'Tidak ada potongan' : 'Potongan '.rtrim(rtrim(number_format($value, 2, ',', '.'), '0'), ',').'%' }}">{{ $prefix }}{{ $tk }}%</span>
