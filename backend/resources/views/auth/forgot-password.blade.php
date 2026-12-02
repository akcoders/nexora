<x-guest-layout>
    <main class="nx-login">
        <section class="nx-login-form" style="margin:auto">
            <div class="nx-login-panel">
                <div class="d-flex align-items-center gap-3 mb-4"><span class="nx-brand-mark p-0 overflow-hidden"><img src="{{ asset('images/brand/classic-app-icon.png') }}" class="w-100 h-100 object-fit-cover" alt="Classic Cooling"></span><div><strong class="h5 mb-0 d-block notranslate" style="letter-spacing:.12em">CLASSIC</strong><small class="text-secondary">Service ERP</small></div></div>
                <div class="nx-login-welcome"><h2>Forgot password</h2><p>Enter your work email. We will send a 6-digit code to it so you can set a new password.</p></div>
                @if($errors->any())<div class="alert alert-danger d-flex align-items-start gap-2"><i data-lucide="circle-alert" style="width:18px;flex-shrink:0"></i><span>{{ $errors->first() }}</span></div>@endif
                <form method="POST" action="{{ route('password.email') }}" novalidate>
                    @csrf
                    <div class="mb-4">
                        <label for="email" class="form-label">Work email</label>
                        <div class="input-group nx-login-input"><span class="input-group-text"><i data-lucide="mail"></i></span><input id="email" class="form-control" type="email" name="email" value="{{ old('email') }}" placeholder="name@company.com" required autofocus autocomplete="username"></div>
                    </div>
                    <button class="btn btn-primary nx-login-submit w-100" type="submit"><span>Email me the code</span><i data-lucide="arrow-right"></i></button>
                </form>
                <div class="nx-login-help"><i data-lucide="arrow-left"></i><a href="{{ route('login') }}">Back to sign in</a></div>
            </div>
        </section>
    </main>
</x-guest-layout>
