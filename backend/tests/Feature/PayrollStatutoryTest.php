<?php

namespace Tests\Feature;

use App\Models\EmployeeProfile;
use App\Models\PayrollEntry;
use App\Models\PayrollRun;
use App\Models\User;
use App\Services\PayrollStatutory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class PayrollStatutoryTest extends TestCase
{
    use RefreshDatabase;

    private function profile(array $attributes = []): EmployeeProfile
    {
        return EmployeeProfile::factory()->create(array_merge([
            'gender' => 'male', 'basic_salary' => 20000, 'hra' => 8000, 'gross_monthly_salary' => 28000,
            'compensation' => [], 'benefits_allowances' => ['pf_eligible' => 'yes'],
        ], $attributes));
    }

    #[TestWith(['Maharashtra', 7000, 'male', 6, 0])]
    #[TestWith(['Maharashtra', 9000, 'male', 6, 175])]
    #[TestWith(['Maharashtra', 28000, 'male', 6, 200])]
    #[TestWith(['Maharashtra', 28000, 'male', 2, 300])]
    #[TestWith(['Maharashtra', 24000, 'female', 6, 0])]
    #[TestWith(['Maharashtra', 26000, 'female', 2, 300])]
    #[TestWith(['Gujarat', 11000, 'male', 6, 0])]
    #[TestWith(['Gujarat', 12000, 'male', 2, 200])]
    #[TestWith(['No professional tax', 90000, 'male', 6, 0])]
    public function test_professional_tax_follows_the_state_slab(string $state, int $gross, string $gender, int $month, int $expected): void
    {
        $this->assertSame((float) $expected, PayrollStatutory::professionalTax($state, $gross, $gender, $month));
    }

    public function test_automatic_pf_is_limited_to_the_wage_ceiling_and_pt_is_added(): void
    {
        $result = app(PayrollStatutory::class)->calculate($this->profile(), ['basic' => 20000.0, 'hra' => 8000.0], '2026-06');

        $this->assertSame(['pf' => 1800.0, 'esic' => 0.0, 'professional_tax' => 200.0], $result['deductions']);
        $this->assertSame(15000.0, $result['statutory']['pf_wage']);
        $this->assertSame(1800.0, $result['statutory']['employer_pf']);
    }

    public function test_manual_amounts_and_not_applicable_override_the_rules(): void
    {
        $profile = $this->profile(['compensation' => ['pf_mode' => 'manual', 'pf_amount' => '2400', 'pt_mode' => 'none', 'esic_mode' => 'manual', 'esic_amount' => '150']]);

        $result = app(PayrollStatutory::class)->calculate($profile, ['basic' => 20000.0, 'hra' => 8000.0], '2026-06');

        $this->assertSame(['pf' => 2400.0, 'esic' => 150.0, 'professional_tax' => 0.0], $result['deductions']);
    }

    public function test_esic_applies_only_within_the_gross_ceiling_and_rounds_up(): void
    {
        $profile = $this->profile(['basic_salary' => 12000, 'hra' => 6001, 'gross_monthly_salary' => 18001, 'benefits_allowances' => ['esic_eligible' => 'yes']]);

        $result = app(PayrollStatutory::class)->calculate($profile, ['basic' => 12000.0, 'hra' => 6001.0], '2026-06');

        $this->assertSame(136.0, $result['deductions']['esic']);
        $this->assertSame(586.0, $result['statutory']['employer_esic']);
        $this->assertSame(0.0, $result['deductions']['pf']);
    }

    public function test_a_draft_payslip_can_be_corrected_and_is_locked_after_release(): void
    {
        $this->seed();
        $admin = User::where('email', 'admin@nexora.test')->firstOrFail();
        $run = PayrollRun::factory()->create(['status' => 'draft']);
        $entry = PayrollEntry::factory()->create(['payroll_run_id' => $run->id]);
        $change = [
            'earnings' => ['basic' => 25000, 'hra' => 10000, 'transport_allowance' => 1600],
            'deductions' => ['professional_tax' => 200, 'pf' => 1800],
            'extra' => [['kind' => 'earning', 'label' => 'Incentive', 'amount' => 2500], ['kind' => 'deduction', 'label' => '', 'amount' => '']],
            'adjustment_remark' => 'Added conveyance and June incentive.',
        ];

        $this->actingAs($admin)->put(route('payroll.entries.adjust', $entry), array_merge($change, ['adjustment_remark' => '']))->assertSessionHasErrors('adjustment_remark');
        $this->actingAs($admin)->put(route('payroll.entries.adjust', $entry), $change)->assertSessionHasNoErrors()->assertRedirect();

        $entry->refresh();
        $this->assertSame(2500.0, (float) $entry->earnings['incentive']);
        $this->assertSame(['39100.00', '2000.00', '37100.00'], [$entry->gross_amount, $entry->deduction_amount, $entry->net_amount]);
        $this->assertTrue($entry->manually_adjusted);

        $this->actingAs($admin)->post(route('payroll.approve', $run))->assertRedirect();
        $this->assertDatabaseHas('notifications', ['notifiable_id' => $entry->user_id]);
        $this->actingAs($admin)->from(route('payroll.index'))->put(route('payroll.entries.adjust', $entry), $change)->assertRedirect(route('payroll.index'))->assertSessionHas('error');
        $this->assertSame('37100.00', $entry->fresh()->net_amount);
    }

    public function test_the_payslip_names_conveyance_pf_and_professional_tax(): void
    {
        $entry = PayrollEntry::factory()->create(['earnings' => ['basic' => 20000, 'transport_allowance' => 1600], 'deductions' => ['pf' => 1800, 'professional_tax' => 200]]);

        $this->view('payroll.salary-slip', ['entry' => $entry->load(['payrollRun', 'user.employeeProfile']), 'company' => null, 'logo' => null])
            ->assertSee('Conveyance allowance')->assertSee('Provident fund (PF)')->assertSee('Professional tax (PT)')->assertDontSee('Transport');
    }
}
