<?php

namespace App\Services;

use App\Models\EmployeeProfile;
use App\Models\Setting;

/**
 * Statutory deductions (PF, ESIC, professional tax) for one employee and month.
 *
 * Each deduction is "auto" (government rule), "manual" (amount from the employee master)
 * or "none". Rates and ceilings come from Settings so a rule change needs no code change.
 */
class PayrollStatutory
{
    /** Readable names for earning and deduction keys on payslips and screens. */
    public const LABELS = [
        'basic' => 'Basic salary',
        'hra' => 'House rent allowance (HRA)',
        'transport_allowance' => 'Conveyance allowance',
        'fuel_allowance' => 'Fuel allowance',
        'other_allowance' => 'Other allowance',
        'pf' => 'Provident fund (PF)',
        'esic' => 'ESIC',
        'professional_tax' => 'Professional tax (PT)',
        'tds' => 'Income tax (TDS)',
        'loan_emi' => 'Loan / advance EMI',
    ];

    /**
     * Monthly professional tax slabs: [gross up to, tax]. The last slab applies above every limit.
     * "february" is the amount for February where the state collects the annual balance then.
     *
     * @var array<string, array{slabs: list<array{0: ?int, 1: int}>, women?: list<array{0: ?int, 1: int}>, february?: int}>
     */
    private const PT_SLABS = [
        'Maharashtra' => ['slabs' => [[7500, 0], [10000, 175], [null, 200]], 'women' => [[25000, 0], [null, 200]], 'february' => 300],
        'Gujarat' => ['slabs' => [[11999, 0], [null, 200]]],
        'Karnataka' => ['slabs' => [[24999, 0], [null, 200]], 'february' => 300],
        'Andhra Pradesh' => ['slabs' => [[15000, 0], [20000, 150], [null, 200]]],
        'Telangana' => ['slabs' => [[15000, 0], [20000, 150], [null, 200]]],
        'West Bengal' => ['slabs' => [[10000, 0], [15000, 110], [25000, 130], [40000, 150], [null, 200]]],
    ];

    public const NO_PT = 'No professional tax';

    /** @return list<string> */
    public static function ptStates(): array
    {
        return [...array_keys(self::PT_SLABS), self::NO_PT];
    }

    public static function label(string $key): string
    {
        return self::LABELS[$key] ?? str($key)->headline()->toString();
    }

    /** @return array{pf_percent: float, pf_wage_ceiling: float, esic_percent: float, esic_employer_percent: float, esic_wage_ceiling: float, pt_state: string} */
    public function rules(): array
    {
        return [
            'pf_percent' => (float) Setting::valueFor('payroll_pf_percent', 12),
            'pf_wage_ceiling' => (float) Setting::valueFor('payroll_pf_wage_ceiling', 15000),
            'esic_percent' => (float) Setting::valueFor('payroll_esic_percent', 0.75),
            'esic_employer_percent' => (float) Setting::valueFor('payroll_esic_employer_percent', 3.25),
            'esic_wage_ceiling' => (float) Setting::valueFor('payroll_esic_wage_ceiling', 21000),
            'pt_state' => (string) Setting::valueFor('payroll_pt_state', 'Maharashtra'),
        ];
    }

    /**
     * @param  array<string, float>  $earnings  earnings for the month after attendance pro-rating
     * @return array{deductions: array{pf: float, esic: float, professional_tax: float}, statutory: array<string, mixed>}
     */
    public function calculate(EmployeeProfile $profile, array $earnings, string $month): array
    {
        $rules = $this->rules();
        $compensation = $profile->compensation ?? [];
        $benefits = $profile->benefits_allowances ?? [];
        $gross = round(array_sum($earnings), 2);
        $basic = (float) ($earnings['basic'] ?? 0);

        $pfMode = $this->mode($compensation['pf_mode'] ?? null, $this->isYes($benefits['pf_eligible'] ?? null) ? 'auto' : 'none');
        $esicMode = $this->mode($compensation['esic_mode'] ?? null, $this->isYes($benefits['esic_eligible'] ?? null) ? 'auto' : 'none');
        $ptMode = $this->mode($compensation['pt_mode'] ?? null, 'auto');

        // PF: employee and employer each pay the PF rate on basic, limited to the wage ceiling unless opted out.
        $restrict = ($compensation['pf_restrict_ceiling'] ?? 'yes') !== 'no';
        $pfWage = $pfMode === 'auto' ? ($restrict ? min($basic, $rules['pf_wage_ceiling']) : $basic) : 0.0;
        $pf = match ($pfMode) {
            'auto' => (float) round($pfWage * $rules['pf_percent'] / 100),
            'manual' => round((float) ($compensation['pf_amount'] ?? 0), 2),
            default => 0.0,
        };

        // ESIC applies only while the full monthly gross is within the wage ceiling; contributions round up to the next rupee.
        $monthlyGross = (float) $profile->gross_monthly_salary;
        $esicCovered = $esicMode === 'auto' && $monthlyGross > 0 && $monthlyGross <= $rules['esic_wage_ceiling'];
        $esic = match (true) {
            $esicCovered => (float) ceil(round($gross * $rules['esic_percent'] / 100, 4)),
            $esicMode === 'manual' => round((float) ($compensation['esic_amount'] ?? 0), 2),
            default => 0.0,
        };

        $pt = match ($ptMode) {
            'auto' => $gross > 0 ? self::professionalTax($rules['pt_state'], $gross, (string) $profile->gender, (int) substr($month, 5, 2)) : 0.0,
            'manual' => round((float) ($compensation['pt_amount'] ?? 0), 2),
            default => 0.0,
        };

        return [
            'deductions' => ['pf' => $pf, 'esic' => $esic, 'professional_tax' => $pt],
            'statutory' => [
                'pf_mode' => $pfMode, 'esic_mode' => $esicMode, 'pt_mode' => $ptMode,
                'pf_wage' => round($pfWage, 2),
                'employer_pf' => $pfMode === 'auto' ? $pf : 0.0,
                'employer_esic' => $esicCovered ? (float) ceil(round($gross * $rules['esic_employer_percent'] / 100, 4)) : 0.0,
                'pt_state' => $ptMode === 'auto' ? $rules['pt_state'] : null,
            ],
        ];
    }

    public static function professionalTax(string $state, float $gross, string $gender, int $month): float
    {
        $rule = self::PT_SLABS[$state] ?? null;
        if (! $rule) {
            return 0.0;
        }
        $slabs = $gender === 'female' && isset($rule['women']) ? $rule['women'] : $rule['slabs'];
        foreach ($slabs as $index => [$limit, $tax]) {
            if ($limit === null || $gross <= $limit) {
                $top = $index === count($slabs) - 1;

                return (float) ($top && $month === 2 && isset($rule['february']) ? $rule['february'] : $tax);
            }
        }

        return 0.0;
    }

    private function mode(mixed $value, string $default): string
    {
        return in_array($value, ['auto', 'manual', 'none'], true) ? $value : $default;
    }

    private function isYes(mixed $value): bool
    {
        return in_array(strtolower((string) $value), ['yes', '1', 'true'], true);
    }
}
