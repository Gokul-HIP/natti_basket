@extends('layouts.guest', ['title' => 'Forgot Password'])

@section('content')
    <div class="space-y-6">
        <div class="space-y-1">
            <h1 class="font-headline-lg text-primary tracking-tight">Reset your password</h1>
            <p class="font-body-md text-on-surface-variant">
                Enter your staff email address and we will send a secure password reset link.
            </p>
        </div>

        @if (session('status'))
            <div class="rounded-lg border border-[#b5e3c7] bg-[#e6f7ec] px-4 py-3 text-body-sm text-[#0f6b38] flex items-start gap-2" role="status">
                <span class="material-symbols-outlined text-[18px] shrink-0">mark_email_read</span>
                <span>{{ session('status') }}</span>
            </div>
        @endif

        @if ($errors->any())
            <div class="rounded-lg border border-[#f6c5bf] bg-[#fdf0ed] px-4 py-3 text-body-sm text-[#99281c] flex items-start gap-2" role="alert">
                <span class="material-symbols-outlined text-[18px] shrink-0">error</span>
                <span>{{ $errors->first() }}</span>
            </div>
        @endif

        <form method="POST" action="{{ route('password.email') }}" class="space-y-4">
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
                        autocomplete="email"
                        placeholder="operations@naatibasket.com"
                        class="w-full rounded-lg border border-[#dde5df] bg-surface-container-lowest pl-10 pr-3.5 py-2.5 text-body-md text-on-surface placeholder:text-outline focus:border-secondary focus:outline-none focus:ring-3 focus:ring-secondary/15"
                    />
                </div>
                @error('email')
                    <p class="text-body-sm text-error">{{ $message }}</p>
                @enderror
            </div>

            <button
                type="submit"
                class="w-full inline-flex items-center justify-center gap-2 rounded-lg bg-primary-container hover:bg-secondary text-on-primary font-title-sm py-2.5 px-4 shadow-botanical transition-colors focus:outline-none focus:ring-2 focus:ring-accent focus:ring-offset-2 cursor-pointer"
            >
                <span class="material-symbols-outlined text-[18px]">send</span>
                <span>Email Password Reset Link</span>
            </button>
        </form>

        <div class="pt-2 border-t border-[#dde5df] text-center">
            <a href="{{ route('login') }}" class="inline-flex items-center gap-1.5 font-label-md text-secondary hover:text-primary transition-colors">
                <span class="material-symbols-outlined text-[16px]">arrow_back</span>
                <span>Back to sign in</span>
            </a>
        </div>
    </div>
@endsection
