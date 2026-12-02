<x-guest-layout>
    <main class="nx-login">
        <section class="nx-login-form" style="margin:auto">
            <div class="nx-login-panel">
                <div class="d-flex align-items-center gap-3 mb-4"><span class="nx-brand-mark p-0 overflow-hidden"><img src="{{ asset('images/brand/classic-app-icon.png') }}" class="w-100 h-100 object-fit-cover" alt="Classic Cooling"></span><div><strong class="h5 mb-0 d-block notranslate" style="letter-spacing:.12em">CLASSIC</strong><small class="text-secondary">Service ERP</small></div></div>
                <div class="nx-login-welcome"><h2>Set a new password</h2><p>Enter the 6-digit code from the email and choose a new password.</p></div>
                @if(session('status'))<div class="alert alert-success d-flex align-items-start gap-2"><i data-lucide="mail-check" style="width:18px;flex-shrink:0"></i><span>{{ session('status') }}</span></div>@endif
                @if($errors->any())<div class="alert alert-danger d-flex align-items-start gap-2"><i data-lucide="circle-alert" style="width:18px;flex-shrink:0"></i><span>{{ $errors->first() }}</span></div>@endif
                <form method="POST" action="{{ route('password.store') }}" novalidate>
                    @csrf
                    <div class="mb-3">
                        <label for="email" class="form-label">Work email</label>
                        <div class="input-group nx-login-input"><span class="input-group-text"><i data-lucide="mail"></i></span><input id="email" class="form-control" type="email" name="email" value="{{ old('email', $email) }}" required autocomplete="username"></div>
                    </div>
                    <div class="mb-3">
                        <label for="otp" class="form-label">6-digit code</label>
                        <div class="input-group nx-login-input"><span class="input-group-text"><i data-lucide="key-round"></i></span><input id="otp" class="form-control notranslate" name="otp" value="{{ old('otp') }}" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" placeholder="123456" required autofocus autocomplete="one-time-code"></div>
                    </div>
                    <div class="mb-3">
                        <label for="password" class="form-label">New password</label>
                        <div class="input-group nx-login-input"><span class="input-group-text"><i data-lucide="lock-keyhole"></i></span><input id="password" class="form-control" type="password" name="password" required minlength="8" autocomplete="new-password"></div>
                    </div>
                    <div class="mb-4">
                        <label for="password_confirmation" class="form-label">Confirm new password</label>
                        <div class="input-group nx-login-input"><span class="input-group-text"><i data-lucide="lock-keyhole"></i></span><input id="password_confirmation" class="form-control" type="password" name="password_confirmation" required minlength="8" autocomplete="new-password"></div>
                    </div>
                    <button class="btn btn-primary nx-login-submit w-100" type="submit"><span>Change password</span><i data-lucide="arrow-right"></i></button>
                </form>
                <div class="nx-login-help"><i data-lucide="rotate-ccw"></i><a href="{{ route('password.request') }}">Did not get the code? Send again</a></div>
            </div>
        </section>
    </main>
</x-guest-layout>
