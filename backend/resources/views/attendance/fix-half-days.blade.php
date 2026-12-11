<x-app-layout>
    <x-slot name="title">Fix attendance half days</x-slot>
    <x-slot name="pageTitle">Attendance corrections</x-slot>
    <x-slot name="breadcrumb">HR & people / Attendance / Half-day correction</x-slot>

    <div class="nx-page-header">
        <div>
            <div class="nx-page-kicker">HR & people</div>
            <h2>Correct qualifying half days</h2>
            <p>Records without checkout are checked against the premises check-in shift and grace. Records with checkout are checked against both shift times.</p>
        </div>
    </div>

    @if(session('repairResult'))
        <div class="alert alert-success"><pre class="mb-0 text-wrap">{{ session('repairResult') }}</pre></div>
    @endif

    <section class="nx-card p-4 mb-3">
        <form method="GET" action="{{ route('attendance.half-day-fix') }}" class="row g-3 align-items-end">
            <div class="col-md-3">
                <label class="form-label" for="from">From</label>
                <input class="form-control" type="date" id="from" name="from" value="{{ $filters['from'] }}" required>
            </div>
            <div class="col-md-3">
                <label class="form-label" for="to">To</label>
                <input class="form-control" type="date" id="to" name="to" value="{{ $filters['to'] }}" required>
            </div>
            <div class="col-md-3">
                <label class="form-label" for="employee_code">Employee code (optional)</label>
                <input class="form-control" id="employee_code" name="employee_code" value="{{ $filters['employee_code'] ?? '' }}" maxlength="100">
            </div>
            <div class="col-md-3"><button class="btn btn-primary w-100" type="submit">Preview records</button></div>
        </form>
    </section>

    <section class="nx-card p-4">
        <h3 class="h6 fw-bold">Preview</h3>
        <pre class="bg-light border rounded p-3 text-wrap mb-3">{{ $preview }}</pre>
        @if($hasMatches)
            <form method="POST" action="{{ route('attendance.half-day-fix.apply') }}">
                @csrf
                <input type="hidden" name="from" value="{{ $filters['from'] }}">
                <input type="hidden" name="to" value="{{ $filters['to'] }}">
                <input type="hidden" name="employee_code" value="{{ $filters['employee_code'] ?? '' }}">
                <button class="btn btn-warning" type="submit">Apply these corrections</button>
            </form>
        @endif
    </section>
</x-app-layout>
