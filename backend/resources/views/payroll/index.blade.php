<x-app-layout>
    <x-slot name="title">Payroll</x-slot>
    <x-slot name="pageTitle">Payroll</x-slot>
    <x-slot name="breadcrumb">HR & people / Payroll</x-slot>
    <div class="nx-page-header"><div><div class="nx-page-kicker">HR & people</div><h2>Payroll</h2><p>Calculate payroll from attendance and leave, correct payslips while it is a draft, then approve to release them.</p></div></div>

    <div class="row g-3">
        <div class="col-xl-3">
            @can('payroll.create')
                <section class="nx-card mb-3">
                    <div class="nx-card-header"><h3 class="nx-card-title"><i data-lucide="calculator"></i>Generate payroll</h3></div>
                    <form class="nx-card-body" method="POST" action="{{ route('payroll.generate') }}">
                        @csrf
                        <label class="form-label" for="payrollMonth">Payroll month</label>
                        <input type="month" id="payrollMonth" class="form-control mb-3" name="month" value="{{ now()->subMonth()->format('Y-m') }}" required>
                        <label class="form-label" for="payrollNotes">Run notes <span class="text-secondary fw-normal">(optional)</span></label>
                        <textarea id="payrollNotes" rows="2" class="form-control mb-3" name="notes" maxlength="2000"></textarea>
                        <button class="btn btn-primary w-100">Calculate payroll</button>
                        <div class="form-text">PF, ESIC and professional tax follow each employee's setting. Recalculating a draft month replaces manual payslip changes.</div>
                    </form>
                </section>
            @endcan
            <section class="nx-card overflow-hidden">
                <div class="nx-card-header"><h3 class="nx-card-title"><i data-lucide="history"></i>Payroll runs</h3><span class="nx-count notranslate">{{ $runs->count() }}</span></div>
                <div class="list-group list-group-flush">
                    @forelse($runs as $run)
                        <a href="{{ route('payroll.index', ['run' => $run]) }}" class="list-group-item list-group-item-action {{ $selectedRun?->id === $run->id ? 'active' : '' }}" style="padding:10px var(--nx-gutter)" @if($selectedRun?->id === $run->id) aria-current="true" @endif>
                            <div class="d-flex justify-content-between gap-2"><strong class="notranslate">{{ $run->payroll_month }}</strong><span class="small">{{ str($run->status)->headline() }}</span></div>
                            <small class="{{ $selectedRun?->id === $run->id ? '' : 'text-secondary' }}">{{ $run->entries_count }} employees · <span class="notranslate">₹{{ number_format($run->entries_sum_net_amount, 0) }}</span></small>
                        </a>
                    @empty
                        <div class="nx-empty py-4">No payroll runs yet.</div>
                    @endforelse
                </div>
            </section>
        </div>
        <div class="col-xl-9">
            @if($selectedRun)
                <section class="nx-card nx-datatable-card">
                    <div class="nx-card-header">
                        <div>
                            <h3 class="nx-card-title"><i data-lucide="wallet-cards"></i><span>Payroll · <span class="notranslate">{{ $selectedRun->payroll_month }}</span></span><span class="badge {{ $selectedRun->status === 'approved' ? 'badge-soft-success' : 'badge-soft-warning' }}">{{ str($selectedRun->status)->headline() }}</span></h3>
                            <p class="nx-card-subtitle">Generated {{ $selectedRun->generated_at->format('d M Y, h:i A') }} by {{ $selectedRun->generator->name }}</p>
                        </div>
                        @if($selectedRun->status === 'draft' && auth()->user()->can('payroll.approve'))
                            <form method="POST" action="{{ route('payroll.approve', $selectedRun) }}" onsubmit="return confirm('Approve and release payslips to employees? They cannot be edited afterwards.')">@csrf<button class="btn btn-success btn-sm"><i data-lucide="badge-check"></i>Approve & release payslips</button></form>
                        @endif
                    </div>
                    @php $canAdjust = $selectedRun->status === 'draft' && (auth()->user()->can('payroll.update') || auth()->user()->can('payroll.create')); @endphp
                    @if($selectedRun->status === 'draft')<div class="alert alert-light border-0 border-bottom rounded-0 small mb-0"><i data-lucide="info" style="width:15px"></i> Draft payroll: use <b>Edit</b> to correct any payslip (earnings, PF, PT, other deductions). Employees see their slip only after you approve.</div>@endif
                    @if($errors->any())<div class="alert alert-danger rounded-0 border-0 small mb-0">{{ $errors->first() }}</div>@endif
                    <table class="table nx-table mb-0" data-datatable data-dt-title="Payroll {{ $selectedRun->payroll_month }}" data-dt-page-length="50">
                        <thead><tr><th class="ps-4">Employee</th><th>Attendance</th><th>Payable</th><th>Gross</th><th>Deductions</th><th>Net salary</th><th>PF</th><th>PT</th><th>Status</th><th class="pe-4 no-export no-sort" data-orderable="false">Slip</th></tr></thead>
                        <tbody>
                            @foreach($selectedRun->entries as $entry)
                                <tr>
                                    <td class="ps-4"><div class="fw-semibold">{{ $entry->user->name }}</div><small class="text-secondary">{{ $entry->user->employee_code }}</small>@if($entry->manually_adjusted)<span class="badge badge-soft-warning ms-1" title="{{ $entry->adjustment_remark }}">Edited</span>@endif</td>
                                    <td><small>P {{ $entry->present_days }} · H {{ $entry->half_days }} · L {{ $entry->paid_leave_days }}</small></td>
                                    <td>{{ $entry->payable_days }} / {{ $entry->working_days }}</td>
                                    <td>₹{{ number_format($entry->gross_amount, 2) }}</td>
                                    <td>₹{{ number_format($entry->deduction_amount, 2) }}</td>
                                    <td class="fw-bold text-success">₹{{ number_format($entry->net_amount, 2) }}</td>
                                    <td>₹{{ number_format((float) ($entry->deductions['pf'] ?? 0), 2) }}</td>
                                    <td>₹{{ number_format((float) ($entry->deductions['professional_tax'] ?? 0), 2) }}</td>
                                    <td>
                                        @if($selectedRun->status === 'approved' && auth()->user()->can('payroll.update'))
                                            <form method="POST" action="{{ route('payroll.entries.update', $entry) }}">@csrf @method('PATCH')
                                                <select class="form-select form-select-sm" name="status" onchange="this.form.submit()">
                                                    <option value="approved" @selected($entry->status === 'approved')>Approved</option>
                                                    <option value="paid" @selected($entry->status === 'paid')>Paid</option>
                                                    <option value="on_hold" @selected($entry->status === 'on_hold')>On hold</option>
                                                </select>
                                            </form>
                                        @else
                                            <span class="badge badge-soft-{{ ['paid' => 'success', 'approved' => 'primary', 'on_hold' => 'warning'][$entry->status] ?? 'secondary' }}">{{ str($entry->status)->headline() }}</span>
                                        @endif
                                    </td>
                                    <td class="pe-4 text-nowrap">@if($canAdjust)<button type="button" class="btn btn-sm btn-light border" data-bs-toggle="modal" data-bs-target="#adjustModal" data-adjust-url="{{ route('payroll.entries.adjust', $entry) }}" data-adjust-name="{{ $entry->user->name }}" data-adjust-remark="{{ $entry->adjustment_remark }}" data-adjust-earnings='@json($entry->earnings)' data-adjust-deductions='@json($entry->deductions)' title="Edit payslip"><i data-lucide="square-pen" style="width:15px"></i> Edit</button>@endif <a class="btn btn-sm btn-outline-primary" href="{{ $entry->salary_slip_url }}"><i data-lucide="file-down" style="width:15px"></i> PDF</a></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </section>
            @else
                <div class="nx-card">
                    <div class="nx-empty d-flex flex-column align-items-center justify-content-center" style="min-height:280px">
                        <i data-lucide="wallet-cards"></i>
                        <strong>No payroll run selected</strong>
                        <span>@can('payroll.create')Pick a payroll month and click <b>Calculate payroll</b>. @endcan Generated runs appear in the Payroll runs list.</span>
                    </div>
                </div>
            @endif
        </div>
    </div>

    <div class="modal fade" id="adjustModal" tabindex="-1" aria-labelledby="adjustModalTitle"><div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable"><form method="POST" action="#" class="modal-content" data-adjust-form>@csrf @method('PUT')
        <div class="modal-header"><div><h5 class="modal-title" id="adjustModalTitle">Edit payslip</h5><small class="text-secondary notranslate" data-adjust-label></small></div><button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Close"></button></div>
        <div class="modal-body">
            <div class="row g-4">
                <div class="col-md-6"><div class="fw-semibold mb-2">Earnings</div><div data-adjust-lines="earnings"></div></div>
                <div class="col-md-6"><div class="fw-semibold mb-2">Deductions</div><div data-adjust-lines="deductions"></div></div>
            </div>
            <div class="fw-semibold mt-4 mb-2">Add a line <span class="text-secondary fw-normal small">(optional - e.g. incentive, arrears, advance recovery)</span></div>
            @for($i = 0; $i < 2; $i++)
            <div class="row g-2 mb-2">
                <div class="col-md-3"><select class="form-select" name="extra[{{ $i }}][kind]"><option value="earning">Earning</option><option value="deduction">Deduction</option></select></div>
                <div class="col-md-5"><input class="form-control" name="extra[{{ $i }}][label]" maxlength="60" placeholder="Line name"></div>
                <div class="col-md-4"><input type="number" step=".01" min="0" class="form-control" name="extra[{{ $i }}][amount]" placeholder="Amount" data-adjust-extra></div>
            </div>
            @endfor
            <label class="form-label mt-3" for="adjustRemark">Reason for the change <span class="text-danger">*</span></label>
            <input class="form-control" id="adjustRemark" name="adjustment_remark" maxlength="500" required>
            <div class="d-flex justify-content-between align-items-center border rounded-3 p-3 mt-3 bg-light"><span>Gross <strong class="notranslate" data-adjust-gross></strong> − Deductions <strong class="notranslate" data-adjust-deducted></strong></span><span>Net pay <strong class="text-success notranslate fs-5" data-adjust-net></strong></span></div>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-light border" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary">Save payslip</button></div>
    </form></div></div>
    @push('scripts')<script>
        (() => {
            const modal = document.getElementById('adjustModal');
            if (!modal) return;
            const labels = @json(\App\Services\PayrollStatutory::LABELS);
            const form = modal.querySelector('[data-adjust-form]');
            const money = value => '₹' + (Number(value) || 0).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            const headline = key => labels[key] || key.replace(/_/g, ' ').replace(/^./, c => c.toUpperCase());
            const total = () => {
                let gross = 0, deducted = 0;
                form.querySelectorAll('[data-adjust-kind="earnings"]').forEach(el => gross += parseFloat(el.value) || 0);
                form.querySelectorAll('[data-adjust-kind="deductions"]').forEach(el => deducted += parseFloat(el.value) || 0);
                form.querySelectorAll('[data-adjust-extra]').forEach(el => { const kind = el.closest('.row').querySelector('select').value; const amount = parseFloat(el.value) || 0; if (kind === 'earning') gross += amount; else deducted += amount; });
                form.querySelector('[data-adjust-gross]').textContent = money(gross);
                form.querySelector('[data-adjust-deducted]').textContent = money(deducted);
                form.querySelector('[data-adjust-net]').textContent = money(gross - deducted);
            };
            modal.addEventListener('show.bs.modal', event => {
                const trigger = event.relatedTarget;
                if (!trigger) return;
                form.action = trigger.dataset.adjustUrl;
                form.querySelector('[data-adjust-label]').textContent = trigger.dataset.adjustName;
                form.querySelector('#adjustRemark').value = trigger.dataset.adjustRemark || '';
                form.querySelectorAll('[data-adjust-extra]').forEach(el => { el.value = ''; el.closest('.row').querySelector('input[maxlength]').value = ''; });
                ['earnings', 'deductions'].forEach(kind => {
                    const box = form.querySelector(`[data-adjust-lines="${kind}"]`);
                    box.replaceChildren();
                    Object.entries(JSON.parse(trigger.dataset['adjust' + kind[0].toUpperCase() + kind.slice(1)] || '{}')).forEach(([key, amount]) => {
                        const row = document.createElement('div');
                        row.className = 'input-group input-group-sm mb-2';
                        const label = document.createElement('span');
                        label.className = 'input-group-text flex-grow-1 justify-content-start';
                        label.textContent = headline(key);
                        const input = document.createElement('input');
                        Object.assign(input, { type: 'number', step: '.01', min: '0', name: `${kind}[${key}]`, value: Number(amount).toFixed(2), className: 'form-control text-end' });
                        input.style.maxWidth = '130px';
                        input.dataset.adjustKind = kind;
                        row.append(label, input);
                        box.append(row);
                    });
                });
                total();
            });
            form.addEventListener('input', total);
            form.addEventListener('change', total);
        })();
    </script>@endpush
</x-app-layout>
