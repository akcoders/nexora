<?php

namespace App\Services;

use App\Models\EmployeeProfile;
use App\Models\User;
use Illuminate\Validation\Rule;

/**
 * Employee master fields that live inside the JSON columns of employee_profiles.
 *
 * One declarative list drives the onboarding form, validation, the profile page and the
 * completion meter, so a field from the HR master sheet is added in a single place.
 */
class EmployeeExtraFields
{
    private const STEP_LABELS = [
        1 => 'Identity', 2 => 'Contact & family', 3 => 'Employment', 4 => 'Verification',
        5 => 'Compensation', 6 => 'Benefits & wellbeing', 7 => 'Skills, safety & performance', 8 => 'Assets & exit',
    ];

    private const VERIFICATION = ['not_started' => 'Not started', 'in_progress' => 'In progress', 'verified' => 'Verified / Cleared', 'rejected' => 'Rejected / Failed', 'not_required' => 'Not required'];

    private const STATUTORY_MODES = ['auto' => 'Automatic (government rule)', 'manual' => 'Manual amount', 'none' => 'Not applicable'];

    /**
     * Field groups shown at the end of each form step.
     *
     * @return array<int, list<array{title: string, icon: string, tone: string, hint: string, fields: list<array<string, mixed>>}>>
     */
    public static function groups(): array
    {
        $f = fn (string $path, string $label, string $type = 'text', array $extra = []): array => ['path' => $path, 'label' => $label, 'type' => $type] + $extra;
        $sizes = ['XS', 'S', 'M', 'L', 'XL', 'XXL', 'XXXL'];

        return [
            1 => [
                ['title' => 'Accessibility', 'icon' => 'accessibility', 'tone' => 'tone-teal', 'hint' => 'Any special needs the company should arrange for.', 'fields' => [
                    $f('engagement_wellbeing.special_needs', 'Special needs / accessibility', 'text', ['max' => 255, 'col' => 'col-md-8', 'placeholder' => 'e.g. None, hearing aid, wheelchair access']),
                ]],
            ],
            3 => [
                ['title' => 'Offer & confirmation', 'icon' => 'file-signature', 'tone' => 'tone-sky', 'hint' => 'Offer letter and the date the employee was confirmed.', 'fields' => [
                    $f('employment_details.offer_letter_date', 'Offer letter date', 'date', ['rules' => ['before_or_equal:'.now()->addYear()->toDateString()]]),
                    $f('employment_details.offer_letter_reference', 'Offer letter reference', 'text', ['max' => 80]),
                    $f('employment_details.confirmation_date', 'Confirmation date', 'date', ['rules' => ['after_or_equal:date_of_joining'], 'client' => 'after_or_equal:date_of_joining', 'messages' => ['after_or_equal' => 'The confirmation date cannot be before the joining date.']]),
                    $f('employment_details.contract_signed', 'Work contract signed', 'yesno'),
                    $f('employment_details.data_privacy_consent', 'Data privacy consent', 'select', ['options' => ['Done', 'Not done']]),
                ]],
                ['title' => 'Work arrangement', 'icon' => 'calendar-clock', 'tone' => 'tone-emerald', 'hint' => 'Where, when and how the employee works and marks attendance.', 'fields' => [
                    $f('employment_details.cost_centre', 'Cost centre', 'text', ['max' => 80]),
                    $f('employment_details.work_mode', 'Work mode', 'select', ['options' => ['On site', 'Office', 'Field sales', 'Tele calling', 'Hybrid']]),
                    $f('employment_details.shift', 'Shift', 'select', ['options' => ['General', 'Morning', 'Evening', 'Night', 'Rotational']]),
                    $f('employment_details.attendance_method', 'Attendance method', 'select', ['options' => ['Mobile app (geo-fenced)', 'Biometric', 'Manual register']]),
                    $f('employment_details.weekly_off', 'Weekly off pattern', 'select', ['options' => ['Sunday', 'Saturday', 'Monday', 'Saturday & Sunday', 'Rotational']]),
                    $f('employment_details.site_zone', 'Geo-fence / site zone', 'text', ['max' => 120]),
                    $f('employment_details.reporting_time', 'Reporting time', 'time'),
                    $f('employment_details.leave_policy', 'Leave policy', 'select', ['options' => ['Standard', 'Field staff', 'Contract', 'Probation', 'Not applicable']]),
                    $f('employment_details.overtime_eligible', 'Overtime eligible', 'yesno'),
                    $f('employment_details.timesheet_required', 'Time sheet required', 'yesno', ['hint' => 'For service and project costing.']),
                    $f('employment_details.extension_no', 'Extension no.', 'text', ['max' => 10, 'rules' => ['regex:/^[0-9]{1,10}$/'], 'messages' => ['regex' => 'The extension number can only contain digits.']]),
                    $f('employment_details.work_mobile', 'Work mobile no.', 'mobile'),
                ]],
            ],
            4 => [
                ['title' => 'Previous employer & references', 'icon' => 'user-check', 'tone' => 'tone-indigo', 'hint' => 'Verification of the last employer and two references given by the employee.', 'fields' => [
                    $f('verification.pf_number', 'PF number', 'text', ['max' => 30, 'rules' => ['regex:/^[A-Za-z0-9\/ -]{5,30}$/'], 'messages' => ['regex' => 'PF number can contain letters, digits, slashes and dashes (e.g. MH/BAN/0012345/000/0001234).']]),
                    $f('verification.previous_employer_verification', 'Previous employer verification', 'select', ['options' => self::VERIFICATION]),
                    $f('verification.reference_1_name', 'Reference 1 - name', 'text', ['max' => 120]),
                    $f('verification.reference_1_contact', 'Reference 1 - mobile', 'mobile'),
                    $f('verification.reference_2_name', 'Reference 2 - name', 'text', ['max' => 120]),
                    $f('verification.reference_2_contact', 'Reference 2 - mobile', 'mobile'),
                ]],
            ],
            5 => [
                ['title' => 'Statutory deductions (PF, ESIC, PT, TDS)', 'icon' => 'scale', 'tone' => 'tone-amber', 'hint' => 'Automatic follows the government rule set in Settings; manual uses the monthly amount entered here.', 'fields' => [
                    $f('compensation.pf_mode', 'Provident fund (PF)', 'select', ['options' => self::STATUTORY_MODES, 'blank' => 'Default (by PF eligibility)']),
                    $f('compensation.pf_amount', 'PF amount (manual)', 'money', ['hint' => 'Used only when PF is manual.']),
                    $f('compensation.pf_restrict_ceiling', 'Limit PF wage to ceiling', 'yesno', ['hint' => 'Yes = PF on basic up to the wage ceiling (Rs 15,000).']),
                    $f('compensation.esic_mode', 'ESIC', 'select', ['options' => self::STATUTORY_MODES, 'blank' => 'Default (by ESIC eligibility)']),
                    $f('compensation.esic_amount', 'ESIC amount (manual)', 'money'),
                    $f('compensation.pt_mode', 'Professional tax (PT)', 'select', ['options' => self::STATUTORY_MODES, 'blank' => 'Default (automatic)']),
                    $f('compensation.pt_amount', 'PT amount (manual)', 'money'),
                    $f('compensation.tds_amount', 'TDS per month', 'money'),
                    $f('compensation.tax_regime', 'Tax regime', 'select', ['options' => ['new' => 'New regime', 'old' => 'Old regime']]),
                ]],
                ['title' => 'Payroll & payment', 'icon' => 'banknote', 'tone' => 'tone-sky', 'hint' => 'Controls whether payroll is generated and how salary is paid.', 'fields' => [
                    $f('compensation.payroll_status', 'Payroll status', 'select', ['options' => ['active' => 'Active', 'on_hold' => 'On hold', 'stopped' => 'Stopped'], 'hint' => 'Stopped employees are left out of payroll runs.']),
                    $f('compensation.payment_mode', 'Payment mode', 'select', ['options' => ['bank_transfer' => 'Bank transfer', 'cash' => 'Cash', 'cheque' => 'Cheque']]),
                    $f('bank_details.branch', 'Bank branch', 'text', ['max' => 120]),
                    $f('bank_details.cancelled_cheque', 'Cancelled cheque submitted', 'yesno'),
                ]],
                ['title' => 'Rates & variable pay', 'icon' => 'gauge', 'tone' => 'tone-violet', 'hint' => 'Hourly rates for overtime and job costing, and variable pay.', 'fields' => [
                    $f('compensation.overtime_rate', 'Overtime rate / hour', 'money'),
                    $f('compensation.cost_rate', 'Cost rate / hour', 'money'),
                    $f('compensation.billable_rate', 'Billable rate / hour', 'money'),
                    $f('compensation.variable_pay_percent', 'Variable pay / bonus target %', 'percent'),
                    $f('compensation.commission_plan', 'Sales commission plan', 'text', ['max' => 120]),
                ]],
                ['title' => 'Increment & review', 'icon' => 'trending-up', 'tone' => 'tone-emerald', 'hint' => 'The last salary revision and when the next review is due.', 'fields' => [
                    $f('compensation.last_increment_date', 'Last increment date', 'date', ['rules' => ['before_or_equal:today'], 'client' => 'not_future']),
                    $f('compensation.last_increment_amount', 'Last increment amount', 'money'),
                    $f('compensation.last_increment_percent', 'Last increment %', 'percent'),
                    $f('compensation.next_review_date', 'Next salary review date', 'date'),
                ]],
            ],
            6 => [
                ['title' => 'Insurance cover', 'icon' => 'shield-plus', 'tone' => 'tone-sky', 'hint' => 'Health, life and accident policies and the workmen compensation policy.', 'fields' => [
                    $f('benefits_allowances.health_insurance', 'Health insurance', 'yesno'),
                    $f('benefits_allowances.health_cover_amount', 'Health cover amount', 'money', ['max_value' => 1000000000]),
                    $f('benefits_allowances.health_cover_persons', 'Persons covered', 'int', ['min' => 0, 'max_value' => 20]),
                    $f('benefits_allowances.health_policy_no', 'Health policy no.', 'text', ['max' => 60]),
                    $f('benefits_allowances.health_insurer', 'Health insurer', 'text', ['max' => 120]),
                    $f('benefits_allowances.health_premium', 'Health premium', 'money'),
                    $f('benefits_allowances.life_insurance', 'Life insurance', 'yesno'),
                    $f('benefits_allowances.life_cover_amount', 'Life cover amount', 'money', ['max_value' => 1000000000]),
                    $f('benefits_allowances.life_policy_no', 'Life policy no.', 'text', ['max' => 60]),
                    $f('benefits_allowances.life_insurer', 'Life insurer', 'text', ['max' => 120]),
                    $f('benefits_allowances.life_premium', 'Life premium', 'money'),
                    $f('benefits_allowances.accident_policy', 'Accident policy', 'yesno'),
                    $f('benefits_allowances.accident_cover_amount', 'Accident cover amount', 'money', ['max_value' => 1000000000]),
                    $f('benefits_allowances.accident_policy_no', 'Accident policy no.', 'text', ['max' => 60]),
                    $f('benefits_allowances.accident_insurer', 'Accident insurer', 'text', ['max' => 120]),
                    $f('benefits_allowances.accident_premium', 'Accident premium', 'money'),
                    $f('benefits_allowances.workmen_compensation_policy', 'Workmen compensation policy', 'text', ['max' => 120]),
                ]],
                ['title' => 'Accommodation & travel', 'icon' => 'plane', 'tone' => 'tone-teal', 'hint' => 'Company accommodation and the annual travel ticket.', 'fields' => [
                    $f('benefits_allowances.company_accommodation', 'Company accommodation', 'yesno'),
                    $f('benefits_allowances.annual_travel_ticket', 'Annual travel ticket', 'select', ['options' => ['Air', 'Train', 'Bus', 'Not applicable']]),
                    $f('benefits_allowances.annual_ticket_eligibility', 'Annual ticket eligibility', 'select', ['options' => ['Single', 'With family (2 persons)', 'With family (3 persons)']]),
                ]],
                ['title' => 'Engagement & wellbeing', 'icon' => 'smile', 'tone' => 'tone-rose', 'hint' => 'Survey scores, recognition, one-to-ones and retention signals.', 'fields' => [
                    $f('engagement_wellbeing.engagement_score', 'Engagement score', 'percent', ['hint' => '0 to 100.']),
                    $f('engagement_wellbeing.enps', 'Employee NPS (0-10)', 'int', ['min' => 0, 'max_value' => 10]),
                    $f('engagement_wellbeing.last_survey_date', 'Last survey date', 'date', ['rules' => ['before_or_equal:today'], 'client' => 'not_future']),
                    $f('engagement_wellbeing.recognition_count', 'Recognition count (YTD)', 'int', ['min' => 0, 'max_value' => 500]),
                    $f('engagement_wellbeing.last_recognition_date', 'Last recognition date', 'date', ['rules' => ['before_or_equal:today'], 'client' => 'not_future']),
                    $f('engagement_wellbeing.last_one_on_one', 'Last 1:1 meeting', 'date', ['rules' => ['before_or_equal:today'], 'client' => 'not_future']),
                    $f('engagement_wellbeing.next_one_on_one', 'Next 1:1 meeting', 'date'),
                    $f('engagement_wellbeing.retention_risk', 'Retention risk', 'select', ['options' => ['Low', 'Medium', 'High']]),
                    $f('engagement_wellbeing.open_grievances', 'Open grievances', 'int', ['min' => 0, 'max_value' => 100]),
                    $f('engagement_wellbeing.flexible_work_preference', 'Flexible work preference', 'text', ['max' => 120]),
                    $f('engagement_wellbeing.wellness_participation', 'Wellness programme participation', 'yesno'),
                    $f('engagement_wellbeing.celebration_alerts', 'Work anniversary / birthday alerts', 'yesno'),
                    $f('engagement_wellbeing.preferred_channel', 'Preferred communication channel', 'select', ['options' => ['WhatsApp', 'Phone call', 'Email', 'SMS', 'App notification']]),
                ]],
            ],
            7 => [
                ['title' => 'Trade skills & training', 'icon' => 'wrench', 'tone' => 'tone-indigo', 'hint' => 'Trade skills, software skills and first-aid readiness.', 'fields' => [
                    $f('education_skills.highest_qualification', 'Highest qualification', 'select', ['options' => EmployeeMasterOptions::options('qualifications')]),
                    $f('education_skills.primary_trade_skill', 'Primary trade skill', 'select', ['options' => ['AC technician', 'Chiller technician', 'Engineer', 'Estimator', 'BMS engineer', 'Draftsman', 'Electrician', 'Helper', 'Other']]),
                    $f('education_skills.secondary_skill', 'Secondary skill', 'text', ['max' => 120]),
                    $f('education_skills.skill_level', 'Skill level', 'select', ['options' => ['Beginner', 'Intermediate', 'Advanced', 'Expert']]),
                    $f('education_skills.software_skills', 'Software skills', 'text', ['max' => 255, 'col' => 'col-md-6']),
                    $f('education_skills.first_aid_trained', 'First aid trained', 'yesno'),
                    $f('education_skills.first_aid_training_date', 'First aid training date', 'date', ['rules' => ['before_or_equal:today'], 'client' => 'not_future']),
                    $f('education_skills.first_aid_certified', 'First aid certified', 'yesno'),
                    $f('education_skills.required_training_hours', 'Required training per year (hours)', 'number', ['min' => 0, 'max_value' => 1000]),
                    $f('education_skills.behaviour_remarks', 'Behaviour remarks', 'textarea', ['col' => 'col-md-6']),
                ]],
                ['title' => 'Safety record', 'icon' => 'triangle-alert', 'tone' => 'tone-amber', 'hint' => 'Induction, safety skills and the incident history.', 'fields' => [
                    $f('safety.safety_skill', 'Safety skill', 'text', ['max' => 120]),
                    $f('safety.safety_training_details', 'Safety training details', 'text', ['max' => 255, 'col' => 'col-md-6']),
                    $f('safety.induction_date', 'Safety induction date', 'date', ['rules' => ['before_or_equal:today'], 'client' => 'not_future']),
                    $f('safety.incidents_ytd', 'Incidents / near misses (YTD)', 'int', ['min' => 0, 'max_value' => 500]),
                    $f('safety.last_incident_date', 'Last incident date', 'date', ['rules' => ['before_or_equal:today'], 'client' => 'not_future']),
                    $f('safety.incident_type', 'Incident type', 'select', ['options' => ['Near miss', 'First aid case', 'Medical treatment', 'Lost time injury', 'Property damage']]),
                    $f('safety.incident_reason', 'Incident reason', 'text', ['max' => 255, 'col' => 'col-md-6']),
                ]],
                ['title' => 'Performance & career', 'icon' => 'chart-no-axes-combined', 'tone' => 'tone-violet', 'hint' => 'Ratings, potential, mentoring and learning.', 'fields' => [
                    $f('performance_career.performance_rating', 'Performance rating - last cycle', 'select', ['options' => ['5' => '5 - Outstanding', '4' => '4 - Exceeds expectations', '3' => '3 - Meets expectations', '2' => '2 - Needs improvement', '1' => '1 - Unsatisfactory']]),
                    $f('performance_career.review_cycle', 'Review cycle', 'select', ['options' => ['Annual', 'Half-yearly', 'Quarterly']]),
                    $f('performance_career.feedback_360_score', '360-degree feedback score (0-5)', 'number', ['min' => 0, 'max_value' => 5, 'step' => '0.1']),
                    $f('performance_career.potential_rating', 'Potential rating', 'select', ['options' => ['Low', 'Medium', 'High']]),
                    $f('performance_career.promotion_eligible', 'Promotion eligible', 'yesno'),
                    $f('performance_career.succession_candidate_for', 'Succession candidate for', 'text', ['max' => 120]),
                    $f('performance_career.last_promotion_date', 'Last promotion date', 'date', ['rules' => ['before_or_equal:today'], 'client' => 'not_future']),
                    $f('performance_career.mentor_id', 'Mentor', 'employee'),
                    $f('performance_career.training_hours_ytd', 'Training hours (YTD)', 'number', ['min' => 0, 'max_value' => 2000]),
                    $f('performance_career.mandatory_training_percent', 'Mandatory training completion %', 'percent'),
                    $f('performance_career.learning_plan', 'Learning plan', 'textarea', ['col' => 'col-md-6']),
                ]],
            ],
            8 => [
                ['title' => 'Company vehicle, ID card & approvals', 'icon' => 'car', 'tone' => 'tone-sky', 'hint' => 'Vehicle details, the ID card and what the employee may approve.', 'fields' => [
                    $f('assets_access.company_vehicle', 'Company vehicle', 'yesno'),
                    $f('assets_access.vehicle_make', 'Vehicle make', 'text', ['max' => 60]),
                    $f('assets_access.vehicle_model', 'Vehicle model', 'text', ['max' => 60]),
                    $f('assets_access.vehicle_registration', 'Registration no.', 'text', ['max' => 20, 'upper' => true, 'rules' => ['regex:/^[A-Za-z0-9 -]{4,20}$/'], 'messages' => ['regex' => 'Registration number can contain letters, digits, spaces and dashes (e.g. MH12 AB 1234).']]),
                    $f('assets_access.vehicle_chassis', 'Chassis no.', 'text', ['max' => 30, 'upper' => true]),
                    $f('assets_access.vehicle_engine', 'Engine no.', 'text', ['max' => 30, 'upper' => true]),
                    $f('assets_access.id_card_no', 'ID card no.', 'text', ['max' => 40]),
                    $f('assets_access.id_card_issue_date', 'ID card issue date', 'date', ['rules' => ['before_or_equal:today'], 'client' => 'not_future']),
                    $f('assets_access.approval_limit', 'Approval limit', 'money', ['max_value' => 1000000000]),
                    $f('assets_access.mobile_app_access', 'Mobile app access (field service)', 'yesno'),
                ]],
                ['title' => 'Safety gear & uniform issue', 'icon' => 'shirt', 'tone' => 'tone-amber', 'hint' => 'Sizes, quantity issued and when the next allotment is due.', 'fields' => [
                    $f('assets_access.gloves_type', 'Safety gloves type', 'text', ['max' => 60]),
                    $f('assets_access.gloves_date', 'Gloves provided on', 'date'),
                    $f('assets_access.gloves_qty', 'Gloves qty given', 'int', ['min' => 0, 'max_value' => 100]),
                    $f('assets_access.gloves_next', 'Gloves next allotment', 'date', ['rules' => ['after_or_equal:assets_access.gloves_date'], 'client' => 'after_or_equal:gloves_date']),
                    $f('assets_access.helmet_size', 'Helmet size', 'select', ['options' => $sizes]),
                    $f('assets_access.helmet_date', 'Helmet provided on', 'date'),
                    $f('assets_access.shoe_size', 'Safety shoe size (UK)', 'int', ['min' => 3, 'max_value' => 14]),
                    $f('assets_access.shoe_date', 'Shoes provided on', 'date'),
                    $f('assets_access.jacket_date', 'Reflective jacket provided on', 'date'),
                    $f('assets_access.jacket_qty', 'Jacket qty given', 'int', ['min' => 0, 'max_value' => 100]),
                    $f('assets_access.jacket_next', 'Jacket next allotment', 'date', ['rules' => ['after_or_equal:assets_access.jacket_date'], 'client' => 'after_or_equal:jacket_date']),
                    $f('assets_access.shirt_size', 'Uniform shirt size', 'select', ['options' => $sizes]),
                    $f('assets_access.shirt_date', 'Shirt provided on', 'date'),
                    $f('assets_access.shirt_qty', 'Shirt qty given', 'int', ['min' => 0, 'max_value' => 100]),
                    $f('assets_access.shirt_next', 'Shirt next allotment', 'date', ['rules' => ['after_or_equal:assets_access.shirt_date'], 'client' => 'after_or_equal:shirt_date']),
                    $f('assets_access.trouser_size', 'Uniform trousers size (waist)', 'int', ['min' => 24, 'max_value' => 60]),
                    $f('assets_access.trouser_date', 'Trousers provided on', 'date'),
                    $f('assets_access.trouser_qty', 'Trousers qty given', 'int', ['min' => 0, 'max_value' => 100]),
                    $f('assets_access.trouser_next', 'Trousers next allotment', 'date', ['rules' => ['after_or_equal:assets_access.trouser_date'], 'client' => 'after_or_equal:trouser_date']),
                ]],
                ['title' => 'Exit formalities', 'icon' => 'clipboard-check', 'tone' => 'tone-slate', 'hint' => 'Fill together with the separation dates above when the employee leaves.', 'fields' => [
                    $f('exit_separation.separation_type', 'Separation type', 'select', ['options' => ['Resignation', 'Termination', 'End of contract', 'Retirement', 'Death']]),
                    $f('exit_separation.exit_interview_date', 'Exit interview date', 'date'),
                    $f('exit_separation.clearance_status', 'Clearance status', 'select', ['options' => ['Pending', 'In progress', 'Cleared']]),
                    $f('exit_separation.final_settlement_done', 'Final settlement done', 'yesno'),
                    $f('exit_separation.rehire_eligible', 'Eligible for re-hire', 'yesno'),
                    $f('exit_separation.exit_interview_summary', 'Exit interview summary', 'textarea', ['col' => 'col-md-6']),
                ]],
            ],
        ];
    }

    /**
     * Multi-entry lists that are switched on with a Yes / No question.
     *
     * @return array<int, list<array{column: string, flag: string, list: string, label: string, title: string, add: string, max: int, fields: list<array<string, mixed>>}>>
     */
    public static function repeaters(): array
    {
        return [
            2 => [[
                'column' => 'emergency_family', 'flag' => 'nominee_assigned', 'list' => 'nominees', 'label' => 'Nominee assigned?', 'title' => 'Nominees', 'add' => 'Add nominee', 'max' => 10,
                'fields' => [
                    ['key' => 'name', 'label' => 'Nominee name', 'required' => true, 'max' => 120, 'validation' => 'person_name', 'column' => 'col-md-4', 'rules' => ['regex:/^[\pL\pM][\pL\pM\s.\'’-]*$/u']],
                    ['key' => 'relation', 'label' => 'Relationship', 'required' => true, 'options' => EmployeeMasterOptions::options('relations'), 'column' => 'col-md-3'],
                    ['key' => 'id_proof', 'label' => 'ID proof (type & number)', 'max' => 80, 'column' => 'col-md-3', 'placeholder' => 'e.g. Aadhaar 1234'],
                ],
            ]],
            4 => [[
                'column' => 'verification', 'flag' => 'has_previous_employment', 'list' => 'previous_employment', 'label' => 'Any previous employment?', 'title' => 'Previous employment history', 'add' => 'Add employer', 'max' => 15,
                'fields' => [
                    ['key' => 'employer', 'label' => 'Employer', 'required' => true, 'max' => 120, 'column' => 'col-md-3'],
                    ['key' => 'role', 'label' => 'Role', 'max' => 120, 'column' => 'col-md-3'],
                    ['key' => 'reason', 'label' => 'Reason for leaving', 'max' => 160, 'column' => 'col-md-3'],
                    ['key' => 'salary', 'label' => 'Last salary', 'type' => 'number', 'max' => 12, 'column' => 'col-md-2', 'rules' => ['numeric', 'min:0', 'max:10000000']],
                ],
            ]],
            5 => [[
                'column' => 'compensation', 'flag' => 'has_loans', 'list' => 'loans', 'label' => 'Any loan or advance?', 'title' => 'Loans & advances', 'add' => 'Add loan / advance', 'max' => 10,
                'fields' => [
                    ['key' => 'type', 'label' => 'Type', 'required' => true, 'options' => ['Loan' => 'Loan', 'Salary advance' => 'Salary advance', 'Other' => 'Other'], 'column' => 'col-md-3'],
                    ['key' => 'amount', 'label' => 'Amount', 'required' => true, 'type' => 'number', 'max' => 12, 'column' => 'col-md-3', 'rules' => ['numeric', 'min:0', 'max:10000000']],
                    ['key' => 'emi', 'label' => 'EMI / month', 'type' => 'number', 'max' => 12, 'column' => 'col-md-2', 'rules' => ['numeric', 'min:0', 'max:10000000']],
                    ['key' => 'balance', 'label' => 'Balance', 'type' => 'number', 'max' => 12, 'column' => 'col-md-3', 'rules' => ['numeric', 'min:0', 'max:10000000']],
                ],
            ]],
            7 => [[
                'column' => 'education_skills', 'flag' => 'has_trainings', 'list' => 'trainings', 'label' => 'Any professional training?', 'title' => 'Professional training', 'add' => 'Add training', 'max' => 30,
                'fields' => [
                    ['key' => 'name', 'label' => 'Training details', 'required' => true, 'max' => 160, 'column' => 'col-md-4'],
                    ['key' => 'date', 'label' => 'Date', 'type' => 'date', 'column' => 'col-md-2', 'rules' => ['date']],
                    ['key' => 'location', 'label' => 'Location', 'max' => 120, 'column' => 'col-md-3'],
                    ['key' => 'score', 'label' => 'Score', 'max' => 30, 'column' => 'col-md-2'],
                ],
            ]],
        ];
    }

    /** @return list<array<string, mixed>> */
    public static function fields(): array
    {
        return collect(self::groups())->flatten(1)->flatMap(fn (array $group): array => $group['fields'])->values()->all();
    }

    /**
     * Keys each JSON column accepts from these fields and lists, for the `array:` whitelist rules.
     *
     * @return array<string, list<string>>
     */
    public static function keysByColumn(): array
    {
        $keys = [];
        foreach (self::fields() as $field) {
            [$column, $key] = explode('.', $field['path'], 2);
            $keys[$column][] = $key;
        }
        foreach (collect(self::repeaters())->flatten(1) as $repeater) {
            $keys[$repeater['column']] = [...($keys[$repeater['column']] ?? []), $repeater['flag'], $repeater['list']];
        }

        return $keys;
    }

    /**
     * Options of a select field as value => label.
     *
     * @param  array<string, mixed>  $field
     * @return array<string, string>
     */
    public static function optionsFor(array $field): array
    {
        if ($field['type'] === 'yesno') {
            return ['yes' => 'Yes', 'no' => 'No'];
        }
        $options = $field['options'] ?? [];

        return array_is_list($options) ? array_combine($options, $options) : $options;
    }

    /**
     * Validation rules, messages and attribute names for every field.
     *
     * @param  callable(string): ?string  $saved  returns the value stored for a path, so retired options stay valid
     * @param  list<mixed>  $notSelf  rules that stop an employee being linked to themselves
     * @return array{0: array<string, list<mixed>>, 1: array<string, string>, 2: array<string, string>}
     */
    public static function validation(callable $saved, array $notSelf, mixed $mobileRule): array
    {
        $rules = $messages = $attributes = [];
        foreach (self::fields() as $field) {
            $path = $field['path'];
            $max = $field['max_value'] ?? null;
            $rules[$path] = ['nullable', ...match ($field['type']) {
                'date' => ['date'],
                'time' => ['date_format:H:i'],
                'money' => ['numeric', 'min:0', 'max:'.($max ?? 10000000), 'decimal:0,2'],
                'percent' => ['numeric', 'between:0,100'],
                'number' => ['numeric', 'min:'.($field['min'] ?? 0), 'max:'.($max ?? 1000000)],
                'int' => ['integer', 'between:'.($field['min'] ?? 0).','.($max ?? 1000000)],
                'select', 'yesno' => [Rule::in(EmployeeMasterOptions::allowed(array_map('strval', array_keys(self::optionsFor($field))), $saved($path)))],
                'employee' => ['integer', 'exists:users,id', ...$notSelf],
                'mobile' => ['string', 'max:20', $mobileRule],
                'textarea' => ['string', 'max:'.($field['max'] ?? 2000)],
                default => ['string', 'max:'.($field['max'] ?? 160)],
            }, ...($field['rules'] ?? [])];
            $attributes[$path] = strtolower($field['label']);
            foreach ($field['messages'] ?? [] as $rule => $message) {
                $messages[$path.'.'.$rule] = $message;
            }
        }

        return [$rules, $messages, $attributes];
    }

    /**
     * How complete the employee master is, overall and per form step.
     *
     * @return array{percent: int, filled: int, total: int, steps: list<array{step: int, label: string, percent: int, filled: int, total: int}>}
     */
    public static function completion(User $employee): array
    {
        $profile = $employee->employeeProfile ?? new EmployeeProfile;
        $core = [
            1 => ['salutation', 'first_name', 'last_name', 'gender', 'date_of_birth', 'marital_status', 'blood_group', 'nationality', 'religion', 'languages', 'profile_picture_path'],
            2 => ['personal_email', 'current_address.line1', 'current_address.state', 'current_address.city', 'current_address.pin', 'permanent_address.line1', 'permanent_address.state', 'permanent_address.pin', 'emergency_family.emergency_name', 'emergency_family.mobile'],
            3 => ['date_of_joining', 'employment_type', 'employee_category', 'job_grade', 'reporting_manager_id', 'hr_manager_id', 'employment_details.notice_period_days'],
            4 => ['identity_documents.aadhaar', 'identity_documents.pan', 'verification.source_of_hiring', 'verification.police_verification', 'verification.background_check', 'documents'],
            5 => ['gross_monthly_salary', 'basic_salary', 'pay_group', 'bank_details.bank_name', 'bank_details.account_number', 'bank_details.ifsc'],
            6 => ['benefits_allowances.pf_eligible', 'benefits_allowances.esic_eligible', 'benefits_allowances.gratuity'],
            7 => ['education_skills.experience_years', 'safety.ppe_size', 'safety.safety_training', 'safety.medical_fitness'],
            8 => ['assets_access.erp_access'],
        ];
        // Exit, incident and manual-override fields only apply to some employees, so they do not count.
        $optional = ['exit_separation.', 'safety.last_incident_date', 'safety.incident_type', 'safety.incident_reason', 'compensation.pf_amount', 'compensation.esic_amount', 'compensation.pt_amount', 'compensation.tds_amount', 'compensation.commission_plan', 'compensation.last_increment', 'assets_access.vehicle_', 'benefits_allowances.life_', 'benefits_allowances.accident_', 'benefits_allowances.health_cover', 'benefits_allowances.health_p', 'benefits_allowances.health_insurer', 'assets_access.gloves_', 'assets_access.jacket_', 'assets_access.trouser_', 'assets_access.shirt_d', 'assets_access.shirt_q', 'assets_access.shirt_n', 'assets_access.helmet_date', 'assets_access.shoe_date'];
        $userFields = [2 => ['phone'], 3 => ['department', 'designation', 'employee_code']];
        $steps = [];
        foreach (self::STEP_LABELS as $step => $label) {
            $paths = $core[$step];
            foreach (self::groups()[$step] ?? [] as $group) {
                foreach ($group['fields'] as $field) {
                    if (! str($field['path'])->startsWith($optional)) {
                        $paths[] = $field['path'];
                    }
                }
            }
            $filled = collect($paths)->filter(function (string $path) use ($profile): bool {
                $value = data_get($profile, $path);

                return is_array($value) ? $value !== [] : (filled($value) && ! in_array($value, [0, '0', '0.00'], true));
            })->count();
            $userPaths = $userFields[$step] ?? [];
            $filled += collect($userPaths)->filter(fn (string $key): bool => filled($employee->{$key}))->count();
            $total = count($paths) + count($userPaths);
            $steps[] = ['step' => $step, 'label' => $label, 'percent' => (int) round($filled / max($total, 1) * 100), 'filled' => $filled, 'total' => $total];
        }
        $filled = array_sum(array_column($steps, 'filled'));
        $total = array_sum(array_column($steps, 'total'));

        return ['percent' => (int) round($filled / max($total, 1) * 100), 'filled' => $filled, 'total' => $total, 'steps' => $steps];
    }
}
