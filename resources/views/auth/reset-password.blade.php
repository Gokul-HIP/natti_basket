@extends('layouts.guest', ['title' => 'Set New Password'])

@section('content')
    <div class="space-y-6">
        <div class="space-y-1">
            <h1 class="font-headline-lg text-primary tracking-tight">Create new password</h1>
            <p class="font-body-md text-on-surface-variant">
                Choose a strong password for your {{ brand()->name() }} operations account.
            </p>
        </div>

        @if ($errors->any())
            <div class="rounded-control border border-danger-border bg-danger-bg px-4 py-3 text-body-sm text-danger-text flex items-start gap-2" role="alert">
                <span class="material-symbols-outlined text-[18px] shrink-0">error</span>
                <div>
                    <p class="font-semibold">Unable to reset password</p>
                    <p>{{ $errors->first() }}</p>
                </div>
            </div>
        @endif

        <form method="POST" action="{{ route('password.update') }}" class="space-y-4">
            @csrf

            <input type="hidden" name="token" value="{{ $request->route('token') }}" />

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
                        value="{{ old('email', $request->email) }}"
                        required
                        autofocus
                        autocomplete="username"
                        class="w-full rounded-control border border-input-border bg-input-bg pl-10 pr-3.5 py-2.5 text-body-md text-input-text placeholder:text-input-placeholder focus:border-input-focus focus:outline-none focus:ring-3 focus:ring-input-focus/15"
                    />
                </div>
                @error('email')
                    <p class="text-body-sm text-error">{{ $message }}</p>
                @enderror
            </div>

            <div class="space-y-1.5">
                <label for="password" class="block font-label-md text-on-surface font-semibold">
                    New password
                </label>
                <div class="relative">
                    <span class="material-symbols-outlined text-[18px] text-outline absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none">lock</span>
                    <input
                        id="password"
                        name="password"
                        type="password"
                        required
                        autocomplete="new-password"
                        placeholder="Minimum 8 characters"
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

            <div class="space-y-1.5">
                <label for="password_confirmation" class="block font-label-md text-on-surface font-semibold">
                    Confirm new password
                </label>
                <div class="relative">
                    <span class="material-symbols-outlined text-[18px] text-outline absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none">lock_reset</span>
                    <input
                        id="password_confirmation"
                        name="password_confirmation"
                        type="password"
                        required
                        autocomplete="new-password"
                        placeholder="Re-enter your new password"
                        class="w-full rounded-control border border-input-border bg-input-bg pl-10 pr-10 py-2.5 text-body-md text-input-text placeholder:text-input-placeholder focus:border-input-focus focus:outline-none focus:ring-3 focus:ring-input-focus/15"
                    />
                    <button
                        type="button"
                        data-password-toggle="password_confirmation"
                        class="absolute right-2.5 top-1/2 -translate-y-1/2 p-1 rounded text-outline hover:text-on-surface transition-colors"
                        aria-label="Toggle confirm password visibility"
                    >
                        <span data-password-icon class="material-symbols-outlined text-[18px]">visibility</span>
                    </button>
                </div>
            </div>

            <button
                type="submit"
                class="w-full inline-flex items-center justify-center gap-2 rounded-control bg-btn-primary hover:bg-btn-primary-hover text-btn-primary-text font-title-sm py-2.5 px-4 shadow-card transition-colors focus:outline-none focus:ring-2 focus:ring-accent focus:ring-offset-2 cursor-pointer"
            >
                <span class="material-symbols-outlined text-[18px]">check_circle</span>
                <span>Reset Password</span>
            </button>
        </form>
    </div>
@endsection
