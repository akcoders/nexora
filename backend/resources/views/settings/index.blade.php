<x-app-layout>
    <x-slot name="title">Settings</x-slot>
    <x-slot name="pageTitle">System settings</x-slot>
    <x-slot name="breadcrumb">Administration / Settings</x-slot>

    <div class="nx-form-theme-sky">
        <div class="nx-page-header">
            <div><div class="nx-page-kicker">Administration</div><h2>Workspace configuration</h2><p>Company identity, attendance rules, user passwords, payroll rules and push notification credentials.</p></div>
            <div class="nx-page-actions"><button class="btn btn-primary" form="settingsForm"><i data-lucide="save"></i>Save settings</button></div>
        </div>

        <div class="row g-4">
            <div class="col-xl-8 d-flex flex-column gap-4">
                <form id="settingsForm" method="POST" action="{{ route('settings.update') }}" class="d-flex flex-column gap-4">
                    @csrf
                    @method('PUT')
                    <section class="nx-card p-4">
                        <div class="d-flex align-items-center gap-3 mb-4">
                            <span class="nx-metric-icon"><i data-lucide="building-2"></i></span>
                            <div><h2 class="h6 fw-bold mb-1">Company profile</h2><div class="small text-secondary">General identity displayed across the platform.</div></div>
                        </div>
                        <div class="row g-3">
                            <div class="col-md-6"><label class="form-label">Company name <span class="text-danger">*</span></label><input class="form-control" name="company_name" value="{{ old('company_name', $settings['company_name'] ?? 'Classic Cooling Systems Pvt. Ltd.') }}" required maxlength="255"></div><div class="col-md-6"><label class="form-label">App short name <span class="text-danger">*</span></label><input class="form-control" name="company_short_name" value="{{ old('company_short_name',$settings['company_short_name']??'Classic Field Service') }}" required maxlength="80"></div>
                            <div class="col-md-6"><label class="form-label">Company email</label><input type="email" class="form-control" name="company_email" value="{{ old('company_email', $settings['company_email'] ?? '') }}"></div>
                            <div class="col-md-6"><label class="form-label">Company phone</label><input class="form-control" name="company_phone" value="{{ old('company_phone', $settings['company_phone'] ?? '') }}" maxlength="30"></div>
                        </div>
                    </section>

                    <section class="nx-card p-4">
                        <div class="d-flex align-items-center gap-3 mb-4">
                            <span class="nx-metric-icon"><i data-lucide="calendar-clock"></i></span>
                            <div><h2 class="h6 fw-bold mb-1">Attendance rules</h2><div class="small text-secondary">Control full-day, half-day and checkout classification.</div></div>
                        </div>
                        <div class="alert alert-light border small mb-4">Check-in after start time + grace is a half day. Checkout before end time − grace is also a half day.</div>
                        <div class="row g-3">
                            <div class="col-md-6"><label class="form-label">Full-day check-in time</label><input type="time" class="form-control" name="attendance_check_in_time" value="{{ old('attendance_check_in_time', $settings['attendance_check_in_time'] ?? '09:00') }}" required></div>
                            <div class="col-md-6"><label class="form-label">Check-in grace (minutes)</label><input type="number" class="form-control" name="attendance_check_in_grace_minutes" value="{{ old('attendance_check_in_grace_minutes', $settings['attendance_check_in_grace_minutes'] ?? 15) }}" min="0" max="180" required></div>
                            <div class="col-md-6"><label class="form-label">Full-day checkout time</label><input type="time" class="form-control" name="attendance_checkout_time" value="{{ old('attendance_checkout_time', $settings['attendance_checkout_time'] ?? '18:00') }}" required data-v="after:attendance_check_in_time"></div>
                            <div class="col-md-6"><label class="form-label">Checkout grace (minutes)</label><input type="number" class="form-control" name="attendance_checkout_grace_minutes" value="{{ old('attendance_checkout_grace_minutes', $settings['attendance_checkout_grace_minutes'] ?? 15) }}" min="0" max="180" required></div>
                            <div class="col-md-6"><label class="form-label">Auto checkout time</label><input type="time" class="form-control" name="auto_checkout_time" value="{{ old('auto_checkout_time', $settings['auto_checkout_time'] ?? '23:59') }}" required data-v="after_or_equal:attendance_checkout_time"></div>
                            <div class="col-md-6"><label class="form-label">Default geofence radius (meters)</label><input type="number" class="form-control" name="default_geofence_radius" value="{{ old('default_geofence_radius', $settings['default_geofence_radius'] ?? 5) }}" min="5" max="5000" required></div>
                            <div class="col-12"><label class="form-check form-switch"><input type="checkbox" class="form-check-input" name="require_attendance_for_tasks" value="1" @checked(old('require_attendance_for_tasks', $settings['require_attendance_for_tasks'] ?? '1') == '1')><span class="form-check-label fw-semibold">Require attendance before technician task actions</span></label></div>
                        </div>
                    </section>
                    <section class="nx-card p-4">
                        <div class="d-flex align-items-center gap-3 mb-4"><span class="nx-metric-icon"><i data-lucide="clipboard-list"></i></span><div><h2 class="h6 fw-bold mb-1">Complaint numbering</h2><div class="small text-secondary">Complaint numbers look like PREFIX/BRANCH/26-27/001 and restart every financial year (April).</div></div></div>
                        @php $complaintExample = collect([strtoupper(old('complaint_prefix', $settings['complaint_prefix'] ?? 'CCSPL')), strtoupper(old('complaint_branch_code', $settings['complaint_branch_code'] ?? 'MUM')), \App\Services\ComplaintOptions::financialYear(), '001'])->filter()->join('/'); @endphp
                        <div class="row g-3">
                            <div class="col-md-4"><label class="form-label">Company prefix</label><input class="form-control text-uppercase notranslate" name="complaint_prefix" value="{{ old('complaint_prefix', $settings['complaint_prefix'] ?? 'CCSPL') }}" maxlength="12" data-v="pattern:[A-Za-z0-9-]+"></div>
                            <div class="col-md-4"><label class="form-label">Branch code</label><input class="form-control text-uppercase notranslate" name="complaint_branch_code" value="{{ old('complaint_branch_code', $settings['complaint_branch_code'] ?? 'MUM') }}" maxlength="12" data-v="pattern:[A-Za-z0-9-]+"></div>
                            <div class="col-md-4"><label class="form-label">Next number looks like</label><input class="form-control notranslate" value="{{ $complaintExample }}" readonly></div>
                        </div>
                    </section>
                    <section class="nx-card p-4">
                        <div class="d-flex align-items-center gap-3 mb-4"><span class="nx-metric-icon"><i data-lucide="key-round"></i></span><div><h2 class="h6 fw-bold mb-1">User accounts & passwords</h2><div class="small text-secondary">New employees and users get this default password and must choose their own at first sign-in. HR can reset anyone back to it.</div></div></div>
                        <div class="row g-3">
                            <div class="col-md-6"><label class="form-label">Default password</label><input type="password" class="form-control" name="default_user_password" placeholder="{{ $hasDefaultPassword ? 'Stored securely - leave blank to keep' : 'Built-in default: '.config('nexora.default_user_password') }}" minlength="8" maxlength="72" autocomplete="new-password"><div class="form-text">At least 8 characters. Stored encrypted.</div></div>
                        </div>
                    </section>
                    <section class="nx-card p-4">
                        <div class="d-flex align-items-center gap-3 mb-4"><span class="nx-metric-icon"><i data-lucide="scale"></i></span><div><h2 class="h6 fw-bold mb-1">Payroll statutory rules</h2><div class="small text-secondary">Used when an employee's PF, ESIC or professional tax is set to Automatic. Change a value here when the government revises it.</div></div></div>
                        <div class="row g-3">
                            <div class="col-md-4"><label class="form-label">Professional tax state</label><select class="form-select" name="payroll_pt_state">@foreach($ptStates as $state)<option @selected(old('payroll_pt_state', $settings['payroll_pt_state'] ?? 'Maharashtra') === $state)>{{ $state }}</option>@endforeach</select><div class="form-text">Monthly slab of this state is applied.</div></div>
                            <div class="col-md-4"><label class="form-label">PF rate (% of basic)</label><input type="number" step=".01" min="0" max="50" class="form-control" name="payroll_pf_percent" value="{{ old('payroll_pf_percent', $settings['payroll_pf_percent'] ?? 12) }}"></div>
                            <div class="col-md-4"><label class="form-label">PF wage ceiling (₹)</label><input type="number" step="1" min="0" class="form-control" name="payroll_pf_wage_ceiling" value="{{ old('payroll_pf_wage_ceiling', $settings['payroll_pf_wage_ceiling'] ?? 15000) }}"></div>
                            <div class="col-md-4"><label class="form-label">ESIC employee rate (%)</label><input type="number" step=".01" min="0" max="20" class="form-control" name="payroll_esic_percent" value="{{ old('payroll_esic_percent', $settings['payroll_esic_percent'] ?? 0.75) }}"></div>
                            <div class="col-md-4"><label class="form-label">ESIC employer rate (%)</label><input type="number" step=".01" min="0" max="20" class="form-control" name="payroll_esic_employer_percent" value="{{ old('payroll_esic_employer_percent', $settings['payroll_esic_employer_percent'] ?? 3.25) }}"></div>
                            <div class="col-md-4"><label class="form-label">ESIC gross ceiling (₹)</label><input type="number" step="1" min="0" class="form-control" name="payroll_esic_wage_ceiling" value="{{ old('payroll_esic_wage_ceiling', $settings['payroll_esic_wage_ceiling'] ?? 21000) }}"></div>
                        </div>
                    </section>
                    <section class="nx-card p-4" id="push-notifications">
                        <div class="d-flex align-items-center gap-3 mb-4"><span class="nx-metric-icon"><i data-lucide="bell-ring"></i></span><div><h2 class="h6 fw-bold mb-1">OneSignal push notifications</h2><div class="small text-secondary">Credentials for mobile push: workflow, complaint visits, service jobs, attendance, leave, expenses and payslips.</div></div><span class="badge ms-auto {{ filled($settings['onesignal_app_id'] ?? null) && $hasOneSignalKey ? 'badge-soft-success' : 'badge-soft-warning' }}">{{ filled($settings['onesignal_app_id'] ?? null) && $hasOneSignalKey ? 'Configured' : 'Not configured' }}</span></div>
                        <div class="row g-3">
                            <div class="col-md-6"><label class="form-label">OneSignal App ID</label><input class="form-control notranslate" name="onesignal_app_id" value="{{ old('onesignal_app_id',$settings['onesignal_app_id']??'') }}" placeholder="00000000-0000-0000-0000-000000000000" data-v="uuid"><div class="form-text">OneSignal → Settings → Keys & IDs.</div></div>
                            <div class="col-md-6"><label class="form-label">REST API key</label><input type="password" class="form-control" name="onesignal_rest_api_key" placeholder="{{ $hasOneSignalKey?'Stored securely - leave blank to keep':'Enter the App API key' }}" maxlength="500" autocomplete="off"><div class="form-text">App API key (starts with os_v2_app_). Encrypted before storage.</div></div>
                            <div class="col-md-6"><label class="form-label">Android notification channel ID <span class="text-secondary fw-normal">(optional)</span></label><input class="form-control notranslate" name="onesignal_android_channel_id" value="{{ old('onesignal_android_channel_id',$settings['onesignal_android_channel_id']??'') }}" placeholder="Leave blank for the default channel" data-v="uuid"><div class="form-text">Only if you created a custom channel (sound / importance) in OneSignal.</div></div>
                            <div class="col-md-6"><label class="form-label">Phones registered</label><div class="form-control bg-light notranslate">{{ $pushDevices }} phone{{ $pushDevices === 1 ? '' : 's' }} · {{ $pushUsers }} user{{ $pushUsers === 1 ? '' : 's' }}</div><div class="form-text">A phone registers itself when the user signs in to the mobile app (v1.6.0+) and allows notifications.</div></div>
                        </div>
                        <div class="alert alert-light border small mt-3 mb-0">Android delivery also needs the Firebase service account JSON uploaded in OneSignal → Settings → Push & In-App → Google Android (FCM) for app package <span class="notranslate">in.webignitors.nexora_technician</span>. Save the settings, then use <b>Send test notification</b> below.</div>
                    </section>
                </form>

                @can('settings.update')
                    <section class="nx-card p-4" id="app-release">
                        <div class="d-flex align-items-center gap-3 mb-3"><span class="nx-metric-icon"><i data-lucide="smartphone"></i></span><div class="min-w-0"><h2 class="h6 fw-bold mb-1">Mobile app update</h2><div class="small text-secondary">Upload a new Android build. Phones on an older build see an update prompt when the app opens, download it with a progress bar and install it.</div></div><span class="badge ms-auto {{ $appRelease ? 'badge-soft-success' : 'badge-soft-warning' }} notranslate">{{ $appRelease ? 'v'.$appRelease['version'].' · build '.$appRelease['build'] : 'Nothing published' }}</span></div>
                        @if($errors->appRelease->any())<div class="alert alert-danger small">{{ $errors->appRelease->first() }}</div>@endif
                        @if($appRelease)<div class="alert alert-light border small">Published {{ $appRelease['published_at'] ? \Illuminate\Support\Carbon::parse($appRelease['published_at'])->format('d M Y, h:i A') : '' }} · {{ number_format($appRelease['size'] / 1048576, 1) }} MB · {{ $appRelease['mandatory'] ? 'required update' : 'optional update' }} · <a href="{{ $appRelease['url'] }}">Download APK</a></div>@endif
                        <form class="row g-3" method="POST" action="{{ route('settings.app-release') }}" enctype="multipart/form-data">@csrf
                            <div class="col-md-3"><label class="form-label">Version <span class="text-danger">*</span></label><input class="form-control notranslate" name="version" value="{{ old('version', $appRelease['version'] ?? '') }}" placeholder="1.6.1" required maxlength="20" data-v="pattern:\d+\.\d+\.\d+"><div class="form-text">versionName in pubspec.yaml.</div></div>
                            <div class="col-md-3"><label class="form-label">Build number <span class="text-danger">*</span></label><input type="number" class="form-control notranslate" name="build" value="{{ old('build', $appRelease['build'] ?? '') }}" placeholder="8" required min="{{ $appRelease['build'] ?? 1 }}" step="1"><div class="form-text">The number after + in pubspec.yaml. Must go up with every release.</div></div>
                            <div class="col-md-6"><label class="form-label">APK file @if(!$appRelease)<span class="text-danger">*</span>@endif</label><input type="file" class="form-control" name="apk" accept=".apk,application/vnd.android.package-archive" data-max-size="204800" @required(!$appRelease)><div class="form-text">Up to 200 MB. Must be signed with the same key as the installed app.</div></div>
                            <div class="col-md-9"><label class="form-label">What is new <span class="text-secondary fw-normal">(shown in the update prompt)</span></label><textarea class="form-control" name="notes" rows="2" maxlength="1000">{{ old('notes', $appRelease['notes'] ?? '') }}</textarea></div>
                            <div class="col-md-3 d-flex flex-column justify-content-between"><label class="form-check form-switch mt-md-4"><input type="hidden" name="mandatory" value="0"><input type="checkbox" class="form-check-input" name="mandatory" value="1" @checked(old('mandatory', $appRelease['mandatory'] ?? false))><span class="form-check-label fw-semibold">Required update</span></label><button class="btn btn-primary"><i data-lucide="upload" style="width:17px"></i>Publish update</button></div>
                        </form>
                    </section>
                    <section class="nx-card p-4">
                        <div class="d-flex align-items-center gap-3"><span class="nx-metric-icon"><i data-lucide="send"></i></span><div class="min-w-0"><h2 class="h6 fw-bold mb-1">Send test notification</h2><div class="small text-secondary">Sends a push with the saved credentials to one user's phone and shows OneSignal's answer if it fails.</div></div></div>
                        <form class="row g-2 mt-3" method="POST" action="{{ route('settings.push-test') }}">@csrf
                            <div class="col-sm-8"><select class="form-select" name="user_id" required data-searchable data-placeholder="Select a user with a registered phone">@forelse($pushRecipients as $recipient)<option value="{{ $recipient->id }}" @selected($recipient->id === auth()->id())>{{ $recipient->name }}@if($recipient->employee_code) · {{ $recipient->employee_code }}@endif</option>@empty<option value="{{ auth()->id() }}">{{ auth()->user()->name }} (no phone registered yet)</option>@endforelse</select></div>
                            <div class="col-sm-4"><button class="btn btn-outline-primary w-100"><i data-lucide="send" style="width:17px"></i>Send test notification</button></div>
                        </form>
                    </section>
                    <section class="nx-card p-4">
                        <div class="d-flex align-items-center gap-3">
                            <span class="nx-metric-icon"><i data-lucide="flask-conical"></i></span>
                            <div class="min-w-0"><h2 class="h6 fw-bold mb-1">Demo data control</h2><div class="small text-secondary">Generate 10 linked scenarios covering customers, groups, contacts, branches, AC units, technicians, attendance, workflow tasks and service-job stages.</div></div>
                        </div>
                        <div class="d-flex flex-wrap gap-2 mt-4"><span class="badge rounded-pill badge-soft-primary">{{ $demoStats['scenarios'] }} scenarios</span><span class="badge rounded-pill badge-soft-success">{{ $demoStats['customers'] }} customers</span><span class="badge rounded-pill badge-soft-warning">{{ $demoStats['service_jobs'] }} service jobs</span><span class="badge rounded-pill bg-light text-secondary">{{ $demoStats['tasks'] }} tasks</span></div>
                        <div class="row g-2 mt-2"><form class="col-12 col-sm-auto" method="POST" action="{{ route('settings.demo-data.store') }}" onsubmit="return confirm('Existing generated demo scenarios will be reset. Continue?')">@csrf<button class="btn btn-outline-primary w-100"><i data-lucide="refresh-cw" style="width:17px"></i>Create / reset 10 demos</button></form><form class="col-12 col-sm-auto" method="POST" action="{{ route('settings.demo-data.destroy') }}" onsubmit="return confirm('Clear all generated demo records? Real records will not be touched.')">@csrf @method('DELETE')<button class="btn btn-outline-danger w-100" @disabled($demoStats['scenarios'] === 0)><i data-lucide="trash-2" style="width:17px"></i>Clear demo data</button></form></div>
                    </section>
                    <section class="nx-card p-4" id="system-maintenance">
                        <div class="d-flex align-items-center gap-3">
                            <span class="nx-metric-icon"><i data-lucide="server-cog"></i></span>
                            <div class="min-w-0"><h2 class="h6 fw-bold mb-1">System maintenance</h2><div class="small text-secondary">Run pending database migrations, seed master data (states, districts, roles, settings) and clear + rebuild the config, route, view and PHP caches. Use after every deployment.</div></div>
                        </div>
                        <div class="row g-2 mt-3">
                            @foreach(['migrate' => ['database', 'Run migrations', 'Run all pending database migrations now?'], 'seed' => ['sprout', 'Seed data', 'Run the database seeders now? Existing records are kept.'], 'optimize' => ['zap', 'Clear & rebuild cache', 'Clear and rebuild the application caches now?'], 'all' => ['rocket', 'Run all', 'Run migrations, seed data and rebuild caches now?']] as $task => [$icon, $label, $question])
                                <form class="{{ in_array($task, ['migrate', 'seed'], true) ? 'col-6' : 'col-12' }} col-sm-auto" method="POST" action="{{ route('settings.maintenance', $task) }}" onsubmit="return confirm(@js($question))">@csrf<button class="btn {{ $task === 'all' ? 'btn-primary' : 'btn-outline-secondary' }} w-100"><i data-lucide="{{ $icon }}" style="width:17px"></i>{{ $label }}</button></form>
                            @endforeach
                        </div>
                        @if(session('maintenance_error'))<div class="alert alert-danger border-0 mt-3 mb-0">{{ session('maintenance_error') }}</div>@endif
                        @if(session('maintenance_output'))<pre class="small bg-light border rounded-3 p-3 mt-3 mb-0" style="max-height:320px;white-space:pre-wrap">{{ session('maintenance_output') }}</pre>@endif
                    </section>
                @endcan
            </div>

            <div class="col-xl-4">
                <aside class="nx-card p-4 nx-summary">
                    <h3 class="h6 fw-bold mb-3">Environment</h3>
                    <div class="small border-bottom py-2 d-flex justify-content-between"><span class="text-secondary">Application</span><strong>{{ app()->environment() }}</strong></div>
                    <div class="small border-bottom py-2 d-flex justify-content-between"><span class="text-secondary">Timezone</span><strong>{{ config('app.timezone') }}</strong></div>
                    <div class="small border-bottom py-2"><span class="text-secondary d-block">Production API</span><strong class="text-break">https://nexora.webignitors.in/api/v1/</strong></div>
                    <button class="btn btn-primary w-100 mt-4" form="settingsForm"><i data-lucide="save"></i>Save settings</button>
                </aside>
            </div>
        </div>
    </div>
</x-app-layout>
