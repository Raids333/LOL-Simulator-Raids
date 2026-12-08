<!DOCTYPE html>
<html lang="vi" class="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'LOL Simulator 2026')</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-slate-950 text-slate-100 antialiased selection:bg-cyan-500/30 selection:text-cyan-200">
    <nav class="sticky top-0 z-40 border-b border-slate-800/80 bg-slate-900/90 backdrop-blur">
        <div class="mx-auto flex max-w-7xl flex-wrap items-center justify-between gap-4 px-4 py-3 sm:px-6 lg:px-8">
            <a href="{{ route('home') }}" class="flex items-center gap-2.5 text-lg font-bold tracking-tight text-cyan-400">
                <img src="{{ asset('images/logo.png') }}" alt="LOL Simulator 2026" class="h-8 w-8 rounded-lg shadow">
                <span>LOL Simulator 2026</span>
            </a>

            <div class="flex flex-wrap items-center gap-1.5 text-sm font-medium">
                @php
                    $navSimId = $currentSim->id ?? $simulation->id ?? request()->route('simulation')?->id ?? \App\Models\Simulation::orderByDesc('id')->value('id');
                @endphp
                <a href="{{ route('home', $navSimId ? ['sim_id' => $navSimId] : []) }}"
                   class="rounded-lg px-3 py-1.5 transition {{ request()->routeIs('home') ? 'bg-cyan-500/15 text-cyan-300' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}">
                    Tổng quan
                </a>
                @if($navSimId)
                    <a href="{{ route('simulations.regional', $navSimId) }}"
                       class="rounded-lg px-3 py-1.5 transition {{ request()->routeIs('simulations.regional') ? 'bg-cyan-500/15 text-cyan-300' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}">
                        Giải khu vực
                    </a>
                    <a href="{{ route('simulations.international', $navSimId) }}"
                       class="rounded-lg px-3 py-1.5 transition {{ request()->routeIs('simulations.international') ? 'bg-cyan-500/15 text-cyan-300' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}">
                        Giải quốc tế
                    </a>
                    <a href="{{ route('simulations.matches', $navSimId) }}"
                       class="rounded-lg px-3 py-1.5 transition {{ request()->routeIs('simulations.matches') ? 'bg-cyan-500/15 text-cyan-300' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}">
                        Lịch sử trận
                    </a>
                @endif
                <a href="{{ route('teams.index') }}"
                   class="rounded-lg px-3 py-1.5 transition {{ request()->routeIs('teams.index') ? 'bg-cyan-500/15 text-cyan-300' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}">
                    60 Đội &amp; Rating
                </a>
                <a href="{{ route('teams.compare') }}"
                   class="rounded-lg px-3 py-1.5 transition {{ request()->routeIs('teams.compare') ? 'bg-cyan-500/15 text-cyan-300' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}">
                    So sánh 2 đội
                </a>
                <a href="{{ route('players.index') }}"
                   class="rounded-lg px-3 py-1.5 transition {{ request()->routeIs('players.*') ? 'bg-cyan-500/15 text-cyan-300' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}">
                    Tuyển thủ
                </a>
                <a href="{{ route('statistics.index') }}"
                   class="rounded-lg px-3 py-1.5 transition {{ request()->routeIs('statistics.*') ? 'bg-cyan-500/15 text-cyan-300' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}">
                    Thống kê Monte Carlo
                </a>

                @auth
                    <span class="ml-2 rounded-lg border border-slate-700 bg-slate-950 px-2.5 py-1 text-xs text-slate-300">
                        {{ auth()->user()->name }}
                        @if(auth()->user()->isAdmin())
                            <span class="ml-1 rounded bg-cyan-500/20 px-1.5 py-0.5 text-[10px] font-bold text-cyan-300">ADMIN</span>
                        @endif
                    </span>
                    <form method="POST" action="{{ route('logout') }}" class="inline">
                        @csrf
                        <button type="submit" class="cursor-pointer rounded-lg px-2.5 py-1.5 text-xs text-slate-400 hover:bg-slate-800 hover:text-white">
                            Đăng xuất
                        </button>
                    </form>
                @else
                    <a href="{{ route('login') }}"
                       class="ml-2 rounded-lg border border-slate-700 px-3 py-1.5 text-xs text-slate-300 hover:bg-slate-800 hover:text-white">
                        Đăng nhập
                    </a>
                @endauth
            </div>
        </div>
    </nav>

    <main class="mx-auto max-w-7xl px-4 py-6 sm:px-6 lg:px-8">
        @if(session('success'))
            <div class="mb-5 rounded-xl border border-emerald-500/40 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-200">
                {{ session('success') }}
            </div>
        @endif
        @if(session('info'))
            <div class="mb-5 rounded-xl border border-sky-500/40 bg-sky-500/10 px-4 py-3 text-sm text-sky-200">
                {{ session('info') }}
            </div>
        @endif
        @if($errors->any())
            <div class="mb-5 rounded-xl border border-rose-500/40 bg-rose-500/10 px-4 py-3 text-sm text-rose-200">
                <ul class="list-disc pl-5">
                    @foreach($errors->all() as $err)
                        <li>{{ $err }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @yield('content')
    </main>
</body>
</html>
