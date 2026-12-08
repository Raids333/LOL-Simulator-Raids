@extends('layouts.app')

@section('title', '60 Đội tuyển & Rating - LOL Simulator 2026')

@section('content')
<div class="mb-6">
    <h1 class="text-2xl font-bold text-white">Danh sách 60 đội tuyển &amp; Rating Elo</h1>
    <p class="text-sm text-slate-400">Chỉnh sửa rating của bất kỳ đội nào trước khi tạo lần mô phỏng mới.</p>
</div>

<div class="grid gap-6 lg:grid-cols-2">
    @foreach($regions as $region)
        <div class="rounded-2xl border border-slate-800 bg-slate-900/70 p-5">
            <div class="mb-3 flex items-center justify-between">
                <h2 class="text-lg font-bold text-cyan-300">{{ $region->name }}</h2>
                <span class="rounded-lg bg-slate-800 px-2.5 py-1 text-xs font-semibold text-slate-300">
                    Rating khu vực: {{ $region->rating }} · {{ $region->teams->count() }} đội
                </span>
            </div>

            <div class="divide-y divide-slate-800/60">
                @foreach($region->teams as $team)
                    <form action="{{ route('teams.update-rating', $team->id) }}" method="POST"
                          class="flex items-center justify-between gap-3 py-2 text-sm">
                        @csrf
                        @method('PATCH')
                        <div class="min-w-0 flex-1">
                            <x-team-badge :team="$team" size="md" :show-name="true" code-class="font-bold text-white" name-class="ml-0.5 text-xs text-slate-400" />
                        </div>
                        <div class="flex items-center gap-2">
                            <input type="number" name="rating" value="{{ $team->rating }}" min="100" max="3000"
                                   class="w-20 rounded-lg border border-slate-700 bg-slate-950 px-2.5 py-1 text-right font-mono text-xs text-cyan-300 focus:border-cyan-500 focus:outline-none">
                            <button type="submit"
                                    class="cursor-pointer rounded-lg border border-slate-700 bg-slate-800 px-2.5 py-1 text-xs font-medium text-slate-200 hover:bg-slate-700">
                                Lưu
                            </button>
                        </div>
                    </form>
                @endforeach
            </div>
        </div>
    @endforeach
</div>
@endsection
