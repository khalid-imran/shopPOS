@extends('admin.layout')

@section('title', 'Sign in')

@section('content')
    <div class="mx-auto mt-16 max-w-sm">
        <div class="mb-6 text-center">
            <img src="/icons/icon-192.png" alt="" class="mx-auto mb-3 h-14 w-14 rounded-xl">
            <h1 class="text-xl font-semibold">ShopKeeper POS Admin</h1>
            <p class="text-sm text-slate-500">Operator sign in</p>
        </div>
        <form method="POST" action="{{ url('/admin/login') }}" class="space-y-4 rounded-xl bg-white p-6 shadow-sm">
            @csrf
            <label class="block">
                <span class="mb-1 block text-sm font-medium">Email</span>
                <input type="email" name="email" value="{{ old('email') }}" required autofocus
                       class="w-full rounded-lg border border-slate-300 px-3 py-2.5 focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/20">
            </label>
            <label class="block">
                <span class="mb-1 block text-sm font-medium">Password</span>
                <input type="password" name="password" required
                       class="w-full rounded-lg border border-slate-300 px-3 py-2.5 focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/20">
            </label>
            <label class="flex items-center gap-2 text-sm">
                <input type="checkbox" name="remember" value="1" class="rounded border-slate-300"> Remember me
            </label>
            <button class="w-full rounded-lg bg-teal-700 px-4 py-2.5 font-medium text-white hover:bg-teal-800">Sign in</button>
        </form>
    </div>
@endsection
