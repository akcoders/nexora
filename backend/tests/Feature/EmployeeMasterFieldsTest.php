<?php

namespace Tests\Feature;

use App\Models\Premises;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EmployeeMasterFieldsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->admin = User::where('email', 'admin@nexora.test')->firstOrFail();
    }

    /** @return array<string, mixed> */
    private function payload(array $overrides = []): array
    {
        return array_replace_recursive([
            'first_name' => 'Neha', 'last_name' => 'Patil', 'work_email' => 'neha.patil@classic.test', 'phone' => '9876500011',
            'personal_email' => 'neha.home@example.test',
            'emergency_family' => ['emergency_name' => 'Ravi Patil', 'relation' => 'Father', 'mobile' => '9876500022', 'dependents_count' => 0],
            'department' => 'HR', 'designation' => 'HR Executive', 'role' => 'Manager', 'user_status' => 'active',
            'premises' => [Premises::firstOrFail()->id], 'salary_currency' => 'INR', 'pay_frequency' => 'monthly',
        ], $overrides);
    }

    private function createEmployee(array $overrides = []): User
    {
        $this->actingAs($this->admin)->post(route('employees.store'), $this->payload($overrides))->assertSessionHasNoErrors()->assertRedirect();

        return User::where('email', 'neha.patil@classic.test')->firstOrFail();
    }

    public function test_saved_dates_are_prefilled_on_the_edit_form(): void
    {
        $employee = $this->createEmployee([
            'date_of_birth' => '1992-04-18', 'marital_status' => 'married', 'anniversary_date' => '2018-02-11', 'date_of_joining' => '2024-06-03',
            'identity_documents' => ['passport' => 'K1234567', 'passport_expiry' => '2031-05-20'],
        ]);

        $this->actingAs($this->admin)->get(route('employees.edit', $employee))->assertOk()
            ->assertSee('name="date_of_birth" value="1992-04-18"', false)
            ->assertSee('name="anniversary_date" id="anniversaryDate" value="2018-02-11"', false)
            ->assertSee('name="date_of_joining" id="dateOfJoining" value="2024-06-03"', false)
            ->assertSee('id="passportExpiry" value="2031-05-20"', false);
    }

    public function test_master_sheet_fields_and_lists_are_saved_and_shown_on_the_profile(): void
    {
        $employee = $this->createEmployee([
            'marital_status' => 'married',
            'current_address' => ['line1' => '12 MG Road', 'line2' => 'Near City Mall'],
            'emergency_family' => [
                'spouse_name' => 'Amit Patil', 'dependents_count' => 1,
                'dependents' => [['name' => 'Isha Patil', 'gender' => 'female', 'age' => 6, 'relation' => 'Daughter', 'status' => 'Student']],
                'nominee_assigned' => 1, 'nominees' => [['name' => 'Amit Patil', 'relation' => 'Spouse', 'id_proof' => 'Aadhaar 4321']],
            ],
            'employment_details' => ['work_mode' => 'Office', 'weekly_off' => 'Sunday', 'reporting_time' => '09:30', 'overtime_eligible' => 'yes', 'work_mobile' => '+91 98765 00033'],
            'verification' => ['has_previous_employment' => 1, 'previous_employment' => [['employer' => 'Cool Air Ltd', 'role' => 'HR Assistant', 'reason' => 'Growth', 'salary' => '22000']]],
            'compensation' => ['pf_mode' => 'auto', 'pt_mode' => 'manual', 'pt_amount' => '200', 'payment_mode' => 'bank_transfer', 'has_loans' => 1, 'loans' => [['type' => 'Loan', 'amount' => '50000', 'emi' => '5000', 'balance' => '40000']]],
            'assets_access' => ['company_vehicle' => 'yes', 'vehicle_registration' => 'mh12 ab 1234', 'shirt_size' => 'L'],
            'exit_separation' => ['separation_type' => 'Resignation', 'rehire_eligible' => 'yes'],
        ]);

        $profile = $employee->employeeProfile;
        $this->assertSame('Near City Mall', $profile->current_address['line2']);
        $this->assertSame('Amit Patil', $profile->emergency_family['spouse_name']);
        $this->assertSame('Daughter', $profile->emergency_family['dependents'][0]['relation']);
        $this->assertSame('Amit Patil', $profile->emergency_family['nominees'][0]['name']);
        $this->assertSame('9876500033', $profile->employment_details['work_mobile']);
        $this->assertSame('Cool Air Ltd', $profile->verification['previous_employment'][0]['employer']);
        $this->assertSame('manual', $profile->compensation['pt_mode']);
        $this->assertSame('5000', $profile->compensation['loans'][0]['emi']);
        $this->assertSame('MH12 AB 1234', $profile->assets_access['vehicle_registration']);

        $this->actingAs($this->admin)->get(route('employees.show', $employee))->assertOk()
            ->assertSee('Profile completeness')->assertSee('Amit Patil')->assertSee('Cool Air Ltd')->assertSee('MH12 AB 1234');
    }

    public function test_invalid_master_sheet_values_are_rejected(): void
    {
        $this->actingAs($this->admin)->from(route('employees.create'))->post(route('employees.store'), $this->payload([
            'date_of_birth' => '1992-04-18',
            'identity_documents' => ['passport_expiry' => '1990-01-01'],
            'employment_details' => ['work_mode' => 'Moon base', 'reporting_time' => '25:99', 'work_mobile' => '12345', 'unknown_key' => 'x'],
            'compensation' => ['variable_pay_percent' => 140, 'pf_mode' => 'sometimes'],
            'emergency_family' => ['nominee_assigned' => 1, 'nominees' => [['name' => '', 'relation' => 'Spouse']]],
            'assets_access' => ['shoe_size' => 40, 'gloves_date' => '2026-05-01', 'gloves_next' => '2026-04-01'],
        ]))->assertRedirect(route('employees.create'))->assertSessionHasErrors([
            'identity_documents.passport_expiry', 'employment_details', 'employment_details.work_mode', 'employment_details.reporting_time',
            'employment_details.work_mobile', 'compensation.variable_pay_percent', 'compensation.pf_mode',
            'emergency_family.nominees.0.name', 'assets_access.shoe_size', 'assets_access.gloves_next',
        ]);
    }

    public function test_editing_keeps_the_probation_review_note_and_spouse_only_applies_when_married(): void
    {
        $employee = $this->createEmployee(['marital_status' => 'unmarried', 'emergency_family' => ['spouse_name' => 'Should Not Save']]);
        $this->assertArrayNotHasKey('spouse_name', $employee->employeeProfile->emergency_family);

        $employee->employeeProfile->update(['performance_career' => ['probation_review' => 'Strong start']]);
        $this->actingAs($this->admin)->put(route('employees.update', $employee), $this->payload(['performance_career' => ['kpi' => 'Close 20 hires']]))->assertSessionHasNoErrors();

        $this->assertSame(['kpi' => 'Close 20 hires', 'probation_review' => 'Strong start'], $employee->employeeProfile->fresh()->performance_career);
    }
}
