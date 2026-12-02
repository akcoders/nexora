{{-- Every filled master-sheet field, grouped the way the form groups them. --}}
@php
    $extraFields = \App\Services\EmployeeExtraFields::class;
    $show = function (array $field, mixed $value) use ($extraFields, $mentor): string {
        return match ($field['type']) {
            'date' => \Illuminate\Support\Carbon::parse($value)->format('d M Y'),
            'time' => \Illuminate\Support\Carbon::parse($value)->format('h:i A'),
            'money' => '₹'.number_format((float) $value, 2),
            'percent' => rtrim(rtrim(number_format((float) $value, 2), '0'), '.').'%',
            'select', 'yesno' => $extraFields::optionsFor($field)[(string) $value] ?? (string) $value,
            'employee' => $mentor?->name ?? '#'.$value,
            default => (string) $value,
        };
    };
    $sections = collect($extraFields::groups())->flatten(1)->map(function (array $group) use ($profile, $show): array {
        $rows = collect($group['fields'])
            ->map(fn (array $field): array => [$field['label'], data_get($profile, $field['path']), $field])
            ->filter(fn (array $row): bool => is_scalar($row[1]) && filled($row[1]))
            ->map(fn (array $row): array => [$row[0], $show($row[2], $row[1])]);

        return ['title' => $group['title'], 'icon' => $group['icon'], 'rows' => $rows];
    })->filter(fn (array $group): bool => $group['rows']->isNotEmpty());
    $lists = collect($extraFields::repeaters())->flatten(1)->map(fn (array $repeater): array => [
        'title' => $repeater['title'], 'fields' => $repeater['fields'],
        'rows' => collect(data_get($profile, $repeater['column'].'.'.$repeater['list'], []))->filter(fn ($row) => is_array($row)),
    ])->filter(fn (array $list): bool => $list['rows']->isNotEmpty());
@endphp
@if($sections->isNotEmpty() || $lists->isNotEmpty())
<section class="nx-card mb-3">
    <div class="nx-card-header"><h3 class="nx-card-title"><i data-lucide="folder-kanban"></i>Master record details</h3></div>
    <div class="nx-card-body">
        @foreach($sections as $group)
            <div class="nx-subhead {{ $loop->first ? 'mt-0' : '' }}"><i data-lucide="{{ $group['icon'] }}" style="width:15px"></i> {{ $group['title'] }}</div>
            <dl class="nx-dl">@foreach($group['rows'] as [$label, $value])<div><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>@endforeach</dl>
        @endforeach
        @foreach($lists as $list)
            <div class="nx-subhead">{{ $list['title'] }}</div>
            <div class="table-responsive"><table class="table table-sm nx-table mb-0"><thead><tr>@foreach($list['fields'] as $field)<th>{{ $field['label'] }}</th>@endforeach</tr></thead><tbody>
                @foreach($list['rows'] as $row)<tr>@foreach($list['fields'] as $field)<td>{{ ($field['type'] ?? '') === 'date' && filled($row[$field['key']] ?? null) ? \Illuminate\Support\Carbon::parse($row[$field['key']])->format('d M Y') : ($row[$field['key']] ?? '—') }}</td>@endforeach</tr>@endforeach
            </tbody></table></div>
        @endforeach
    </div>
</section>
@endif
