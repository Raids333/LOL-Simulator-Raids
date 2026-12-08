@extends('layouts.app')

@section('title', 'Quản lý Tuyển thủ - LOL Simulator 2026')

@section('content')
<div class="mb-6 flex flex-wrap items-center justify-between gap-4">
    <div>
        <h1 class="text-2xl font-bold text-white">Quản lý Đội hình &amp; Tuyển thủ</h1>
        <p class="text-sm text-slate-400">Xem, thêm, sửa, xóa tuyển thủ của từng đội. Tuyển thủ chỉ để hiển thị và không ảnh hưởng tới rating Elo của đội.</p>
    </div>

    @if($selectedTeam)
        <form action="{{ route('players.index') }}" method="GET" class="flex items-center gap-2">
            <select name="team_id" onchange="this.form.submit()"
                    class="rounded-xl border border-slate-700 bg-slate-900 px-3 py-2 text-sm text-white focus:border-cyan-500 focus:outline-none">
                @foreach($regions as $region)
                    <optgroup label="{{ $region->name }}">
                        @foreach($region->teams as $t)
                            <option value="{{ $t->id }}" @selected($selectedTeam->id === $t->id)>
                                {{ $t->code }} — {{ $t->name }} ({{ $t->players_count }} tuyển thủ)
                            </option>
                        @endforeach
                    </optgroup>
                @endforeach
            </select>
        </form>
    @endif
</div>

@if($selectedTeam)
    <div class="grid gap-6 lg:grid-cols-3">
        {{-- Roster table --}}
        <div class="lg:col-span-2 rounded-2xl border border-slate-800 bg-slate-900/70 p-5">
            <div class="mb-4 flex items-center justify-between">
                <div class="flex items-center gap-3">
                    <x-team-badge :team="$selectedTeam" size="lg" :show-name="true" code-class="text-lg font-bold text-cyan-300" name-class="text-sm text-slate-400" />
                </div>
                <span class="rounded-lg bg-slate-800 px-2.5 py-1 text-xs font-mono text-slate-300">
                    Rating: {{ $selectedTeam->rating }} · {{ $players->count() }} tuyển thủ
                </span>
            </div>

            @if($players->isEmpty())
                <div class="rounded-xl border border-dashed border-slate-800 p-8 text-center text-sm text-slate-400">
                    Chưa có tuyển thủ nào cho đội <strong>{{ $selectedTeam->code }}</strong>. Hãy thêm ở biểu mẫu bên cạnh.
                </div>
            @else
                <div class="space-y-3">
                    @foreach($players as $player)
                        <div class="rounded-xl border border-slate-800 bg-slate-950/70 p-3.5">
                            <form action="{{ route('players.update', $player->id) }}" method="POST" class="grid gap-2.5 sm:grid-cols-12 sm:items-center">
                                @csrf
                                @method('PATCH')

                                <div class="sm:col-span-3">
                                    <label class="block text-[10px] uppercase text-slate-500">Nickname</label>
                                    <input type="text" name="nickname" value="{{ $player->nickname }}" required maxlength="40"
                                           class="w-full rounded-lg border border-slate-700 bg-slate-900 px-2.5 py-1.5 text-sm font-semibold text-white focus:border-cyan-500 focus:outline-none">
                                </div>

                                <div class="sm:col-span-4">
                                    <label class="block text-[10px] uppercase text-slate-500">Họ tên</label>
                                    <input type="text" name="full_name" value="{{ $player->full_name }}" maxlength="80" placeholder="(Tùy chọn)"
                                           class="w-full rounded-lg border border-slate-700 bg-slate-900 px-2.5 py-1.5 text-sm text-slate-200 focus:border-cyan-500 focus:outline-none">
                                </div>

                                <div class="sm:col-span-2">
                                    <label class="block text-[10px] uppercase text-slate-500">Vị trí</label>
                                    <select name="role" class="w-full rounded-lg border border-slate-700 bg-slate-900 px-2 py-1.5 text-xs font-semibold text-sky-300">
                                        @foreach($roles as $r)
                                            <option value="{{ $r }}" @selected($player->role === $r)>{{ $r }}</option>
                                        @endforeach
                                    </select>
                                </div>

                                <div class="sm:col-span-1 flex items-center gap-1.5 pt-3 sm:justify-center">
                                    <input type="checkbox" name="is_starter" value="1" @checked($player->is_starter) title="Đội hình chính"
                                           class="h-4 w-4 rounded border-slate-600 bg-slate-900 text-cyan-500">
                                    <span class="text-[11px] text-slate-400 sm:hidden">Chính</span>
                                </div>

                                <div class="sm:col-span-2 flex items-center justify-end gap-1.5 pt-3">
                                    <button type="submit" class="cursor-pointer rounded-lg bg-slate-800 px-2.5 py-1.5 text-xs font-semibold text-cyan-300 hover:bg-slate-700">
                                        Lưu
                                    </button>
                                </div>
                            </form>
                            <div class="mt-2 flex items-center justify-between border-t border-slate-800/70 pt-2 text-[11px] text-slate-500">
                                <span>{{ $player->is_starter ? 'Đội hình chính (Starter)' : 'Dự bị (Sub)' }}</span>
                                <form action="{{ route('players.destroy', $player->id) }}" method="POST" onsubmit="return confirm('Xóa tuyển thủ {{ $player->nickname }}?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="cursor-pointer text-rose-400 hover:text-rose-300">Xóa</button>
                                </form>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>

        {{-- Add player form --}}
        <div class="rounded-2xl border border-slate-800 bg-slate-900/70 p-5 h-fit">
            <h2 class="mb-4 text-lg font-bold text-cyan-300">Thêm tuyển thủ mới</h2>
            <form action="{{ route('players.store') }}" method="POST" class="space-y-3.5">
                @csrf
                <input type="hidden" name="team_id" value="{{ $selectedTeam->id }}">

                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-300">Nickname *</label>
                    <input type="text" name="nickname" required maxlength="40" placeholder="VD: Faker"
                           class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-white focus:border-cyan-500 focus:outline-none">
                </div>

                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-300">Họ tên</label>
                    <input type="text" name="full_name" maxlength="80" placeholder="VD: Lee Sang-hyeok"
                           class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-white focus:border-cyan-500 focus:outline-none">
                </div>

                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-300">Vị trí *</label>
                    <select name="role" class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-white focus:border-cyan-500 focus:outline-none">
                        @foreach($roles as $r)
                            <option value="{{ $r }}">{{ $r }}</option>
                        @endforeach
                    </select>
                </div>

                <label class="flex items-center gap-2 text-sm text-slate-300">
                    <input type="checkbox" name="is_starter" value="1" checked class="h-4 w-4 rounded border-slate-600 bg-slate-950 text-cyan-500">
                    <span>Đội hình chính (Starter)</span>
                </label>

                <button type="submit" class="w-full cursor-pointer rounded-xl bg-cyan-500 px-4 py-2 text-sm font-semibold text-slate-950 hover:bg-cyan-400">
                    Thêm vào {{ $selectedTeam->code }}
                </button>
            </form>
        </div>
    </div>
@endif
@endsection
