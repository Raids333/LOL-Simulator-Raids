@extends('layouts.app')

@section('title', 'Đăng ký - LOL Simulator 2026')

@section('content')
<div class="mx-auto max-w-md rounded-2xl border border-slate-800 bg-slate-900/80 p-6">
    <h1 class="mb-1 text-xl font-bold text-white">Đăng ký tài khoản</h1>
    <p class="mb-5 text-sm text-slate-400">Tạo tài khoản người dùng LOL Simulator 2026.</p>

    <form method="POST" action="{{ route('register.post') }}" class="space-y-4">
        @csrf
        <div>
            <label for="name" class="mb-1 block text-xs font-medium text-slate-300">Họ tên</label>
            <input id="name" type="text" name="name" value="{{ old('name') }}" required autofocus
                   class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-white">
        </div>
        <div>
            <label for="email" class="mb-1 block text-xs font-medium text-slate-300">Email</label>
            <input id="email" type="email" name="email" value="{{ old('email') }}" required
                   class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-white">
        </div>
        <div>
            <label for="password" class="mb-1 block text-xs font-medium text-slate-300">Mật khẩu (tối thiểu 8 ký tự)</label>
            <input id="password" type="password" name="password" required
                   class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-white">
        </div>
        <div>
            <label for="password_confirmation" class="mb-1 block text-xs font-medium text-slate-300">Xác nhận mật khẩu</label>
            <input id="password_confirmation" type="password" name="password_confirmation" required
                   class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-white">
        </div>
        <button type="submit" class="w-full cursor-pointer rounded-lg bg-cyan-500 px-4 py-2 text-sm font-semibold text-slate-950 hover:bg-cyan-400">
            Đăng ký
        </button>
    </form>

    <p class="mt-4 text-center text-xs text-slate-400">
        Đã có tài khoản?
        <a href="{{ route('login') }}" class="text-cyan-300 hover:underline">Đăng nhập</a>
    </p>
</div>
@endsection
