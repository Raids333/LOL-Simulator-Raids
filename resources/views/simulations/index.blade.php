@extends('layouts.app')

@section('title', 'LOL Simulator 2026 - Trang chủ')

@section('content')
<div class="grid gap-6 lg:grid-cols-3">
    {{-- Tạo mô phỏng mới --}}
    <div class="rounded-2xl border border-slate-800 bg-slate-900/70 p-5 shadow-lg">
        <h2 class="mb-3 text-base font-semibold text-cyan-300">Khởi tạo mùa giải 2026</h2>
        <form action="{{ route('simulations.store') }}" method="POST" class="space-y-4">
            @csrf
            <div>
                <label for="seed" class="mb-1 block text-xs font-medium text-slate-400">
                    Seed ngẫu nhiên (để trống = tự sinh)
                </label>
                <input type="number" name="seed" id="seed" placeholder="VD: 2026"
                       class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-100 placeholder-slate-500 focus:border-cyan-500 focus:outline-none">
            </div>

            <div class="grid grid-cols-2 gap-2.5">
                <button type="submit" name="mode" value="full"
                        class="cursor-pointer rounded-lg bg-cyan-500 px-3 py-2 text-sm font-semibold text-slate-950 transition hover:bg-cyan-400">
                    Chạy toàn bộ
                </button>
                <button type="submit" name="mode" value="step"
                        class="cursor-pointer rounded-lg border border-slate-700 bg-slate-800 px-3 py-2 text-sm font-semibold text-slate-200 transition hover:bg-slate-700">
                    Chạy từng bước
                </button>
            </div>
        </form>

        <div class="mt-6 border-t border-slate-800 pt-4">
            <h3 class="mb-2 text-xs font-semibold uppercase tracking-wider text-slate-400">Lịch sử mô phỏng</h3>
            <div class="max-h-72 space-y-1.5 overflow-y-auto pr-1">
                @forelse($simulations as $sim)
                    <div class="flex items-center justify-between rounded-lg border px-3 py-2 text-xs {{ $currentSim && $currentSim->id === $sim->id ? 'border-cyan-500/60 bg-cyan-500/10 text-cyan-200' : 'border-slate-800 bg-slate-950/60 text-slate-300 hover:border-slate-700' }}">
                        <a href="{{ route('home', ['sim_id' => $sim->id]) }}" class="flex-1">
                            <span class="font-semibold">#{{ $sim->id }}</span>
                            <span class="ml-1.5 text-slate-400">Seed: {{ $sim->seed }}</span>
                            <span class="ml-1.5 rounded px-1.5 py-0.5 text-[10px] font-medium {{ $sim->status === 'finished' ? 'bg-emerald-500/20 text-emerald-300' : 'bg-sky-500/20 text-sky-300' }}">
                                {{ $sim->status }}
                            </span>
                        </a>
                        <form action="{{ route('simulations.destroy', $sim->id) }}" method="POST" onsubmit="return confirm('Xóa mô phỏng #{{ $sim->id }}?')">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="ml-2 cursor-pointer text-slate-500 hover:text-rose-400">✕</button>
                        </form>
                    </div>
                @empty
                    <p class="text-xs text-slate-500">Chưa có lần mô phỏng nào.</p>
                @endforelse
            </div>
        </div>
    </div>

    {{-- Chi tiết mùa giải hiện tại --}}
    <div class="lg:col-span-2 space-y-6">
        @if($currentSim && $summary)
            <div class="rounded-2xl border border-slate-800 bg-slate-900/70 p-6 shadow-lg">
                <div class="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <div class="flex items-center gap-2.5">
                            <h1 class="text-xl font-bold text-white">Mùa giải #{{ $currentSim->id }}</h1>
                            <span class="rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $currentSim->status === 'finished' ? 'bg-emerald-500/20 text-emerald-300' : 'bg-cyan-500/20 text-cyan-300' }}">
                                {{ strtoupper($currentSim->status) }}
                            </span>
                        </div>
                        <p class="mt-1 text-sm text-slate-400">
                            Seed: <code class="rounded bg-slate-800 px-1.5 py-0.5 text-cyan-300">{{ $currentSim->seed }}</code>
                            · {{ $summary['stages_count'] }} giai đoạn · {{ number_format($summary['total_matches']) }} trận đấu
                        </p>
                    </div>

                    @if($summary['next_step'])
                        <form action="{{ route('simulations.step', $currentSim->id) }}" method="POST">
                            @csrf
                            <button type="submit"
                                    class="cursor-pointer rounded-xl bg-sky-500 px-4 py-2 text-sm font-semibold text-slate-950 transition hover:bg-sky-400">
                                Chạy bước tiếp theo: {{ $summary['next_step'] }} →
                            </button>
                        </form>
                    @endif
                </div>

                {{-- Thanh tiến trình 6 giải --}}
                @php
                    $timeline = [
                        'LI' => 'Lock-in',
                        'SPLIT1' => 'Split 1 (Khu vực)',
                        'FIRST_STAND' => 'First Stand 2026',
                        'SPLIT2' => 'Split 2 (Khu vực)',
                        'MSI' => 'MSI 2026',
                        'EWC' => 'EWC 2026',
                        'SPLIT3' => 'Split 3 (Khu vực)',
                        'WORLDS' => 'Worlds 2026',
                        'DCGI' => 'DCGI 2026',
                    ];
                @endphp
                <div class="mt-6 grid grid-cols-2 gap-2.5 sm:grid-cols-3 lg:grid-cols-9">
                    @foreach($timeline as $code => $label)
                        @php $done = in_array($code, $summary['completed_tournaments'], true); @endphp
                        <div class="rounded-xl border p-3 text-center {{ $done ? 'border-emerald-500/40 bg-emerald-500/10' : ($summary['next_step'] === $code ? 'border-sky-500/50 bg-sky-500/10' : 'border-slate-800 bg-slate-950/50') }}">
                            <div class="text-[11px] font-semibold uppercase tracking-wider {{ $done ? 'text-emerald-300' : ($summary['next_step'] === $code ? 'text-sky-300' : 'text-slate-500') }}">
                                {{ $done ? '✓ Hoàn tất' : ($summary['next_step'] === $code ? '● Tiếp theo' : 'Chờ') }}
                            </div>
                            <div class="mt-1 text-xs font-medium text-slate-200">{{ $label }}</div>
                        </div>
                    @endforeach
                </div>
            </div>

            {{-- Nhà vô địch các giải quốc tế --}}
            <div class="grid grid-cols-2 gap-3 sm:grid-cols-3">
                @foreach(['LI' => 'Lock-in 2026', 'FIRST_STAND' => 'First Stand 2026', 'MSI' => 'MSI 2026', 'EWC' => 'EWC 2026', 'WORLDS' => 'Worlds 2026', 'DCGI' => 'DCGI 2026'] as $tCode => $tName)
                    @php $champ = $summary['champions'][$tCode] ?? null; @endphp
                    <a href="{{ route('simulations.international', ['simulation' => $currentSim->id, 'tournament' => $tCode]) }}"
                       class="group rounded-2xl border border-slate-800 bg-slate-900/70 p-5 transition hover:border-cyan-500/50">
                        <div class="text-center text-xs font-semibold uppercase tracking-wider text-slate-400">{{ $tName }}</div>
                        @if($champ)
                            <div class="mt-3 flex flex-col items-center gap-1.5 text-center">
                                <x-team-badge :team="$champ" size="md" code-class="text-base font-bold text-cyan-300 group-hover:text-cyan-200 truncate" />
                                <div class="text-xs text-slate-300 truncate" title="{{ $champ->name }}">{{ $champ->name }}</div>
                                <span class="self-center rounded-lg bg-cyan-500/15 px-2 py-0.5 text-xs font-semibold text-cyan-300">
                                    {{ $champ->rating }}
                                </span>
                            </div>
                        @else
                            <div class="mt-3 text-sm text-slate-500">Chưa thi đấu</div>
                        @endif
                    </a>
                @endforeach
            </div>

            {{-- Liên kết nhanh --}}
            <div class="grid gap-4 sm:grid-cols-3">
                <a href="{{ route('simulations.regional', $currentSim->id) }}"
                   class="rounded-xl border border-slate-800 bg-slate-900/50 p-4 transition hover:border-slate-700 hover:bg-slate-900">
                    <div class="text-sm font-semibold text-white">Xem 6 giải khu vực →</div>
                    <p class="mt-1 text-xs text-slate-400">Bảng xếp hạng, Playoffs, Championship Points (LPL &amp; LCP).</p>
                </a>
                <a href="{{ route('simulations.international', $currentSim->id) }}"
                   class="rounded-xl border border-slate-800 bg-slate-900/50 p-4 transition hover:border-slate-700 hover:bg-slate-900">
                    <div class="text-sm font-semibold text-white">Xem giải quốc tế →</div>
                    <p class="mt-1 text-xs text-slate-400">Lock-in, First Stand, MSI 2026, EWC, Worlds và DCGI.</p>
                </a>
                <a href="{{ route('simulations.matches', $currentSim->id) }}"
                   class="rounded-xl border border-slate-800 bg-slate-900/50 p-4 transition hover:border-slate-700 hover:bg-slate-900">
                    <div class="text-sm font-semibold text-white">Lịch sử trận đấu →</div>
                    <p class="mt-1 text-xs text-slate-400">Lọc theo giải, khu vực, đội và xem chi tiết tỷ số Bo1/Bo3/Bo5.</p>
                </a>
            </div>
        @else
            <div class="rounded-2xl border border-dashed border-slate-800 bg-slate-900/40 p-10 text-center">
                <h2 class="text-lg font-semibold text-slate-200">Chưa có mô phỏng nào được chọn</h2>
                <p class="mt-1 text-sm text-slate-400">Hãy nhấn "Chạy toàn bộ" hoặc "Chạy từng bước" ở cột bên trái để bắt đầu mùa giải LMHT 2026.</p>
            </div>
        @endif
    </div>
</div>
@endsection
