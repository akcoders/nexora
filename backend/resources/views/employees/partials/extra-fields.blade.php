{{-- Master-sheet fields and multi-entry lists for one form step, driven by EmployeeExtraFields. --}}
@php
    $extraGroups = \App\Services\EmployeeExtraFields::groups()[$step] ?? [];
    $extraRepeaters = \App\Services\EmployeeExtraFields::repeaters()[$step] ?? [];
@endphp
@foreach($extraRepeaters as $repeater)
    @php
        $flagPath = $repeater['column'].'.'.$repeater['flag'];
        $listPath = $repeater['column'].'.'.$repeater['list'];
        $repeaterRows = old($listPath, data_get($profile, $listPath, []));
        $repeaterOn = old($flagPath, data_get($profile, $flagPath, is_array($repeaterRows) && count($repeaterRows) > 0));
    @endphp
    <div class="col-12"><div class="nx-field-group tone-slate">
        <div class="nx-field-group-head"><span class="nx-field-group-icon"><i data-lucide="list-plus"></i></span><div><strong>{{ $repeater['title'] }}</strong><small>Answer Yes to add one or more entries.</small></div></div>
        <x-employee-detail-section :flag="$repeater['column'].'['.$repeater['flag'].']'" :label="$repeater['label']" :enabled="$repeaterOn">
            <x-employee-detail-list :name="$repeater['column'].'['.$repeater['list'].']'" :rows="$repeaterRows" :fields="$repeater['fields']" :title="$repeater['title']" :add-label="$repeater['add']" :maximum="$repeater['max']" />
        </x-employee-detail-section>
    </div></div>
@endforeach
@foreach($extraGroups as $group)
    <div class="col-12"><div class="nx-field-group {{ $group['tone'] }}">
        <div class="nx-field-group-head"><span class="nx-field-group-icon"><i data-lucide="{{ $group['icon'] }}"></i></span><div><strong>{{ $group['title'] }}</strong><small>{{ $group['hint'] }}</small></div></div>
        <div class="row g-3">
            @foreach($group['fields'] as $field)
                @php
                    [$column, $key] = explode('.', $field['path'], 2);
                    $name = $column.'['.$key.']';
                    $value = old($field['path'], data_get($profile, $field['path']));
                    $value = is_scalar($value) ? (string) $value : '';
                    $type = $field['type'];
                    $client = $field['client'] ?? '';
                @endphp
                <div class="{{ $field['col'] ?? 'col-md-3' }}">
                    <label class="form-label">{{ $field['label'] }}</label>
                    @if(in_array($type, ['select', 'yesno'], true))
                        <select class="form-select" name="{{ $name }}">{!! $opt(\App\Services\EmployeeExtraFields::optionsFor($field), $value, $field['blank'] ?? ($type === 'yesno' ? 'Not set' : 'Select')) !!}</select>
                    @elseif($type === 'employee')
                        <select class="form-select" name="{{ $name }}" data-searchable data-placeholder="None">{!! $opt($managerChoices, $value, 'None') !!}</select>
                    @elseif($type === 'textarea')
                        <textarea class="form-control" name="{{ $name }}" rows="2" maxlength="{{ $field['max'] ?? 2000 }}">{{ $value }}</textarea>
                    @elseif($type === 'date')
                        <input type="date" class="form-control" name="{{ $name }}" value="{{ $value }}" data-v="{{ $client }}">
                    @elseif($type === 'time')
                        <input type="time" class="form-control" name="{{ $name }}" value="{{ $value }}">
                    @elseif($type === 'money')
                        <input type="number" step=".01" min="0" max="{{ $field['max_value'] ?? 10000000 }}" class="form-control" name="{{ $name }}" value="{{ $value }}" data-v="decimals:2" placeholder="0.00">
                    @elseif($type === 'percent')
                        <input type="number" step=".01" min="0" max="100" class="form-control" name="{{ $name }}" value="{{ $value }}" data-v="between:0,100">
                    @elseif(in_array($type, ['int', 'number'], true))
                        <input type="number" step="{{ $type === 'int' ? '1' : ($field['step'] ?? '.5') }}" min="{{ $field['min'] ?? 0 }}" max="{{ $field['max_value'] ?? 1000000 }}" class="form-control" name="{{ $name }}" value="{{ $value }}" data-v="{{ $type === 'int' ? 'integer|' : '' }}between:{{ $field['min'] ?? 0 }},{{ $field['max_value'] ?? 1000000 }}" inputmode="{{ $type === 'int' ? 'numeric' : 'decimal' }}">
                    @elseif($type === 'mobile')
                        <input class="form-control notranslate" name="{{ $name }}" value="{{ $value }}" data-v="mobile" inputmode="tel" maxlength="20">
                    @else
                        <input class="form-control" name="{{ $name }}" value="{{ $value }}" maxlength="{{ $field['max'] ?? 160 }}" placeholder="{{ $field['placeholder'] ?? '' }}" @if($field['upper'] ?? false) data-upper @endif>
                    @endif
                    @isset($field['hint'])<div class="form-text">{{ $field['hint'] }}</div>@endisset
                </div>
            @endforeach
        </div>
    </div></div>
@endforeach
