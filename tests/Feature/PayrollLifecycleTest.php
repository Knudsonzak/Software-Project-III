<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Payroll;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PayrollLifecycleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_weekly_command_generates_completed_week_payroll_with_overtime_and_tax_once(): void
    {
        $employee = $this->employee('employee@example.com', 'employee', 52000);
        $createdAt = Carbon::parse('2026-12-01 15:00:00');

        foreach (range(0, 5) as $daysAfterMonday) {
            $clockIn = $createdAt->copy()->startOfWeek(Carbon::MONDAY)->addDays($daysAfterMonday)->setTime(8, 0);
            DB::table('time_logs')->insert([
                'emp_id' => $employee->emp_id,
                'clock_in' => $clockIn,
                'clock_out' => $clockIn->copy()->addHours(7),
                'break_minutes' => 0,
                'hours' => 7,
                'status' => 'pending',
                'created_at' => $createdAt,
                'updated_at' => $createdAt,
            ]);
        }
        DB::table('time_logs')->insert([
            'emp_id' => $employee->emp_id,
            'clock_in' => '2026-11-30 16:00:00',
            'clock_out' => '2026-11-30 23:00:00',
            'break_minutes' => 0,
            'hours' => 7,
            'status' => 'rejected',
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);

        $this->travelTo(Carbon::parse('2026-12-07 00:10:00'));

        $this->artisan('payroll:generate-weekly')->assertSuccessful();

        $payroll = Payroll::firstOrFail();
        $this->assertSame('2026-11-30', $payroll->week_start->toDateString());
        $this->assertSame('1000.00', $payroll->base_salary);
        $this->assertSame('2.00', $payroll->overtime_hours);
        $this->assertSame('75.00', $payroll->overtime_pay);
        $this->assertSame('64.50', $payroll->deductions);
        $this->assertSame('1010.50', $payroll->net_salary);
        $this->assertSame('pending', $payroll->payment_status);

        $this->artisan('payroll:generate-weekly')->assertSuccessful();
        $this->assertDatabaseCount('payrolls', 1);
    }

    public function test_payroll_processing_is_admin_only_and_paid_total_is_shown_on_payroll_page(): void
    {
        $employee = $this->employee('employee@example.com');
        $admin = $this->employee('admin@example.com', 'admin');
        $payroll = Payroll::create([
            'emp_id' => $employee->emp_id,
            'week_start' => '2026-11-30',
            'base_salary' => 1000,
            'overtime_hours' => 0,
            'overtime_pay' => 0,
            'deductions' => 60,
            'net_salary' => 940,
            'payment_status' => 'pending',
        ]);

        $this->actingAs($employee)
            ->get(route('payrolls.index'))
            ->assertForbidden();
        $this->get('/employees')->assertForbidden();
        $this->get('/employees/create')->assertForbidden();
        $this->post(route('payrolls.generate-weekly'))->assertForbidden();
        $this->patch(route('payrolls.pay', $payroll))->assertForbidden();

        $this->actingAs($admin)
            ->get(route('payrolls.index'))
            ->assertOk()
            ->assertSee('href="'.route('payrolls.index').'"', false)
            ->assertSee('Paid payroll')
            ->assertSee('$0.00');

        $this->actingAs($admin)
            ->patch(route('payrolls.pay', $payroll))
            ->assertRedirect();

        $this->assertDatabaseHas('payrolls', [
            'payroll_id' => $payroll->payroll_id,
            'payment_status' => 'paid',
        ]);
        $this->assertNotNull($payroll->fresh()->paid_at);

        $this->get(route('payrolls.index'))
            ->assertOk()
            ->assertSee('Paid payroll')
            ->assertSee('$940.00');

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee('Paid payroll');
    }

    public function test_admin_and_employee_can_download_pdf_without_exposing_other_employees_payrolls(): void
    {
        $employee = $this->employee('employee@example.com');
        $otherEmployee = $this->employee('other@example.com');
        $admin = $this->employee('admin@example.com', 'admin');
        $payroll = $this->paidPayroll($employee);
        $otherPayroll = $this->paidPayroll($otherEmployee);

        $this->actingAs($employee)
            ->get(route('my-payslips.index'))
            ->assertOk()
            ->assertSee('My Payslips')
            ->assertSee(route('my-payslips.download', $payroll))
            ->assertDontSee(route('my-payslips.download', $otherPayroll));

        $employeePdf = $this->get(route('my-payslips.download', $payroll))
            ->assertOk()
            ->assertDownload('payslip-2026-11-30.pdf');
        $this->assertStringStartsWith('%PDF-', $employeePdf->getContent());

        $this->get(route('my-payslips.download', $otherPayroll))->assertNotFound();

        $adminPdf = $this->actingAs($admin)
            ->get(route('payrolls.payslip', $payroll))
            ->assertOk()
            ->assertDownload('payslip-2026-11-30.pdf');
        $this->assertStringStartsWith('%PDF-', $adminPdf->getContent());
    }

    private function employee(string $email, string $role = 'employee', float $salary = 50000): Employee
    {
        return Employee::create([
            'name' => ucfirst(strstr($email, '@', true)),
            'email' => $email,
            'password' => 'password123',
            'salary' => $salary,
            'role' => $role,
        ]);
    }

    private function paidPayroll(Employee $employee): Payroll
    {
        return Payroll::create([
            'emp_id' => $employee->emp_id,
            'week_start' => '2026-11-30',
            'base_salary' => 1000,
            'overtime_hours' => 0,
            'overtime_pay' => 0,
            'deductions' => 60,
            'net_salary' => 940,
            'payment_status' => 'paid',
            'paid_at' => now(),
        ]);
    }
}
