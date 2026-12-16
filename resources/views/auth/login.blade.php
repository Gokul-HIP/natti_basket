@extends('layouts.guest', ['title' => 'Admin Sign In'])

@section('content')
    <div class="space-y-6">
        <div class="space-y-1">
            <h1 class="font-headline-lg text-primary tracking-tight">Sign in to Operations</h1>
            <p class="font-body-md text-on-surface-variant">
                Access the {{ brand()->name() }} order, inventory, and dispatch console.
            </p>
        </div>

        @if (session('status'))
            <div class="rounded-control border border-success-border bg-success-bg px-4 py-3 text-body-sm text-success-text flex items-start gap-2" role="status">
                <span class="material-symbols-outlined text-[18px] shrink-0">check_circle</span>
                <span>{{ session('status') }}</span>
            </div>
        @endif

        @if ($errors->any())
            <div class="rounded-control border border-danger-border bg-danger-bg px-4 py-3 text-body-sm text-danger-text flex items-start gap-2" role="alert">
                <span class="material-symbols-outlined text-[18px] shrink-0">error</span>
                <div>
                    <p class="font-semibold">Unable to sign in</p>
                    <p>{{ $errors->first() }}</p>
                </div>
            </div>
        @endif

        <form method="POST" action="{{ route('login.store') }}" class="space-y-4">
            @csrf

            <div class="space-y-1.5">
                <label for="email" class="block font-label-md text-on-surface font-semibold">
                    Email address
                </label>
                <div class="relative">
                    <span class="material-symbols-outlined text-[18px] text-outline absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none">mail</span>
                    <input
                        id="email"
                        name="email"
                        type="email"
                        value="{{ old('email') }}"
                        required
                        autofocus
                        autocomplete="username"
                        placeholder="operations@naatifresh.com"
                        class="w-full rounded-control border border-input-border bg-input-bg pl-10 pr-3.5 py-2.5 text-body-md text-input-text placeholder:text-input-placeholder focus:border-input-focus focus:outline-none focus:ring-3 focus:ring-input-focus/15"
                    />
                </div>
                @error('email')
                    <p class="text-body-sm text-error">{{ $message }}</p>
                @enderror
            </div>

            <div class="space-y-1.5">
                <div class="flex items-center justify-between gap-2">
                    <label for="password" class="block font-label-md text-on-surface font-semibold">
                        Password
                    </label>
                    @if (Route::has('password.request'))
                        <a href="{{ route('password.request') }}" class="font-label-md text-secondary hover:text-primary transition-colors">
                            Forgot password?
                        </a>
                    @endif
                </div>
                <div class="relative">
                    <span class="material-symbols-outlined text-[18px] text-outline absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none">lock</span>
                    <input
                        id="password"
                        name="password"
                        type="password"
                        required
                        autocomplete="current-password"
                        placeholder="Enter your password"
                        class="w-full rounded-control border border-input-border bg-input-bg pl-10 pr-10 py-2.5 text-body-md text-input-text placeholder:text-input-placeholder focus:border-input-focus focus:outline-none focus:ring-3 focus:ring-input-focus/15"
                    />
                    <button
                        type="button"
                        data-password-toggle="password"
                        class="absolute right-2.5 top-1/2 -translate-y-1/2 p-1 rounded text-outline hover:text-on-surface transition-colors"
                        aria-label="Toggle password visibility"
                    >
                        <span data-password-icon class="material-symbols-outlined text-[18px]">visibility</span>
                    </button>
                </div>
                @error('password')
                    <p class="text-body-sm text-error">{{ $message }}</p>
                @enderror
            </div>

            <div class="flex items-center justify-between pt-1">
                <label class="inline-flex items-center gap-2 cursor-pointer select-none">
                    <input
                        id="remember"
                        name="remember"
                        type="checkbox"
                        {{ old('remember') ? 'checked' : '' }}
                        class="h-4 w-4 rounded border-outline-variant text-secondary focus:ring-secondary/30"
                    />
                    <span class="text-body-md text-on-surface-variant">Keep me signed in</span>
                </label>
            </div>

            <button
                type="submit"
                class="w-full inline-flex items-center justify-center gap-2 rounded-control bg-btn-primary hover:bg-btn-primary-hover text-btn-primary-text font-title-sm py-2.5 px-4 shadow-card transition-colors focus:outline-none focus:ring-2 focus:ring-accent focus:ring-offset-2 cursor-pointer"
            >
                <span class="material-symbols-outlined text-[18px]">login</span>
                <span>Sign In to Admin Panel</span>
            </button>
        </form>
    </div>
@endsection
