<?php

namespace App\Http\Controllers;

use Carbon\Carbon;
use Carbon\WeekDay;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AdminDashboardController extends Controller
{
    public function index(Request $request)
    {
        $today = today();
        $filters = $request->validate([
            'range' => ['nullable', Rule::in(['day', 'week', 'month', 'year'])],
            'reference_date' => ['nullable', 'date'],
            'payroll_range' => ['nullable', Rule::in(['day', 'week', 'month', 'year'])],
            'payroll_reference_date' => ['nullable', 'date'],
        ]);
        $range = $filters['range'] ?? 'week';
        $referenceDate = Carbon::parse($filters['reference_date'] ?? $today)->startOfDay();

        switch ($range) {
            case 'day':
                $periodStart = $referenceDate->copy()->startOfDay();
                $periodEnd = $referenceDate->copy()->endOfDay();
                break;
            case 'month':
                $periodStart = $referenceDate->copy()->startOfMonth();
                $periodEnd = $referenceDate->copy()->endOfMonth();
                break;
            case 'year':
                $periodStart = $referenceDate->copy()->startOfYear();
                $periodEnd = $referenceDate->copy()->endOfYear();
                break;
            default:
                $range = 'week';
                $periodStart = $referenceDate->copy()->startOfWeek(WeekDay::Monday);
                $periodEnd = $referenceDate->copy()->endOfWeek(WeekDay::Sunday);
                break;
        }

        $referenceDate = $periodStart->copy();
        $prevDate = match ($range) {
            'week' => $periodStart->copy()->subWeek()->toDateString(),
            'month' => $periodStart->copy()->subMonth()->toDateString(),
            'year' => $periodStart->copy()->subYear()->toDateString(),
            default => $periodStart->copy()->subDay()->toDateString(),
        };
        $nextDate = match ($range) {
            'week' => $periodStart->copy()->addWeek()->toDateString(),
            'month' => $periodStart->copy()->addMonth()->toDateString(),
            'year' => $periodStart->copy()->addYear()->toDateString(),
            default => $periodStart->copy()->addDay()->toDateString(),
        };
        $rangeLabel = match ($range) {
            'week' => $this->dateRangeLabel($periodStart, $periodEnd),
            'month' => $periodStart->format('F Y'),
            'year' => $periodStart->format('Y'),
            default => $periodStart->format('F j, Y'),
        };

        $payrollRange = $filters['payroll_range'] ?? 'year';
        $payrollReferenceDate = Carbon::parse($filters['payroll_reference_date'] ?? $today)->startOfDay();
        switch ($payrollRange) {
            case 'day':
                $payrollPeriodStart = $payrollReferenceDate->copy()->startOfDay();
                $payrollPeriodEnd = $payrollReferenceDate->copy()->endOfDay();
                break;
            case 'month':
                $payrollPeriodStart = $payrollReferenceDate->copy()->startOfMonth();
                $payrollPeriodEnd = $payrollReferenceDate->copy()->endOfMonth();
                break;
            case 'year':
                $payrollPeriodStart = $payrollReferenceDate->copy()->startOfYear();
                $payrollPeriodEnd = $payrollReferenceDate->copy()->endOfYear();
                break;
            default:
                $payrollRange = 'week';
                $payrollPeriodStart = $payrollReferenceDate->copy()->startOfWeek(WeekDay::Monday);
                $payrollPeriodEnd = $payrollReferenceDate->copy()->endOfWeek(WeekDay::Sunday);
                break;
        }

        $payrollReferenceDate = $payrollPeriodStart->copy();
        $payrollPrevDate = match ($payrollRange) {
            'week' => $payrollPeriodStart->copy()->subWeek()->toDateString(),
            'month' => $payrollPeriodStart->copy()->subMonth()->toDateString(),
            'year' => $payrollPeriodStart->copy()->subYear()->toDateString(),
            default => $payrollPeriodStart->copy()->subDay()->toDateString(),
        };
        $payrollNextDate = match ($payrollRange) {
            'week' => $payrollPeriodStart->copy()->addWeek()->toDateString(),
            'month' => $payrollPeriodStart->copy()->addMonth()->toDateString(),
            'year' => $payrollPeriodStart->copy()->addYear()->toDateString(),
            default => $payrollPeriodStart->copy()->addDay()->toDateString(),
        };
        $payrollRangeLabel = match ($payrollRange) {
            'week' => $this->dateRangeLabel($payrollPeriodStart, $payrollPeriodEnd),
            'month' => $payrollPeriodStart->format('F Y'),
            'year' => $payrollPeriodStart->format('Y'),
            default => $payrollPeriodStart->format('F j, Y'),
        };

        $employeeCount = DB::table('employees')->where('role', 'employee')->count();
        $present = DB::table('time_logs')
            ->join('employees', 'employees.emp_id', '=', 'time_logs.emp_id')
            ->where('employees.role', 'employee')
            ->whereDate('clock_in', $today)
            ->distinct()
            ->count('time_logs.emp_id');
        $absent = max(0, $employeeCount - $present);

        $attendanceByDate = DB::table('time_logs')
            ->join('employees', 'employees.emp_id', '=', 'time_logs.emp_id')
            ->where('employees.role', 'employee')
            ->whereBetween('time_logs.clock_in', [$periodStart, $periodEnd])
            ->selectRaw('DATE(time_logs.clock_in) as attendance_date')
            ->addSelect('time_logs.emp_id')
            ->distinct()
            ->get()
            ->groupBy(fn ($log) => Carbon::parse($log->attendance_date)->format($range === 'year' ? 'Y-m' : 'Y-m-d'))
            ->map(fn ($logs) => $logs->count());

        $attendanceTrend = collect();
        $cursor = $periodStart->copy()->startOfDay();
        while ($cursor->lte($periodEnd)) {
            $bucketKey = $cursor->format($range === 'year' ? 'Y-m' : 'Y-m-d');
            $attendanceTrend->push([
                'label' => $cursor->format($range === 'year' ? 'M' : 'D, M j'),
                'value' => (int) $attendanceByDate->get($bucketKey, 0),
            ]);

            if ($range === 'year') {
                $cursor->addMonth();
            } else {
                $cursor->addDay();
            }
        }

        $payrollByDate = DB::table('payrolls')
            ->where('payment_status', 'paid')
            ->whereBetween('paid_at', [$payrollPeriodStart, $payrollPeriodEnd])
            ->get(['paid_at', 'net_salary'])
            ->groupBy(fn ($payroll) => Carbon::parse($payroll->paid_at)->format($payrollRange === 'year' ? 'Y-m' : 'Y-m-d'))
            ->map(fn ($payments) => (float) $payments->sum('net_salary'));

        $payrollTrend = collect();
        $payrollCursor = $payrollPeriodStart->copy()->startOfDay();
        while ($payrollCursor->lte($payrollPeriodEnd)) {
            $bucketKey = $payrollCursor->format($payrollRange === 'year' ? 'Y-m' : 'Y-m-d');
            $payrollTrend->push([
                'label' => match ($payrollRange) {
                    'year' => $payrollCursor->format('M'),
                    'month' => $payrollCursor->format('j'),
                    'week' => $payrollCursor->format('D, M j'),
                    default => $payrollCursor->format('M j'),
                },
                'value' => (float) $payrollByDate->get($bucketKey, 0),
            ]);

            if ($payrollRange === 'year') {
                $payrollCursor->addMonth();
            } else {
                $payrollCursor->addDay();
            }
        }

        return view('dashboard', [
            'employeeCount' => $employeeCount,
            'present' => $present,
            'absent' => $absent,
            'pendingLeaves' => DB::table('leave_forms')->where('status', 'pending')->count(),
            'attendanceTrend' => $attendanceTrend,
            'range' => $range,
            'referenceDate' => $referenceDate->toDateString(),
            'prevDate' => $prevDate,
            'nextDate' => $nextDate,
            'todayDate' => $today->toDateString(),
            'rangeLabel' => $rangeLabel,
            'payrollRange' => $payrollRange,
            'payrollReferenceDate' => $payrollReferenceDate->toDateString(),
            'payrollPrevDate' => $payrollPrevDate,
            'payrollNextDate' => $payrollNextDate,
            'payrollTodayDate' => $today->toDateString(),
            'payrollRangeLabel' => $payrollRangeLabel,
            'departments' => DB::table('employees')
                ->leftJoin('departments', 'employees.department_id', '=', 'departments.department_id')
                ->where('employees.role', 'employee')
                ->selectRaw("COALESCE(NULLIF(departments.department_name, ''), 'Unassigned') as label, COUNT(*) as value")
                ->groupBy('label')
                ->orderByDesc('value')
                ->get(),
            'payrollTrend' => $payrollTrend,
            'recentLeaves' => DB::table('leave_forms')
                ->join('employees', 'employees.emp_id', '=', 'leave_forms.emp_id')
                ->select('leave_forms.*', 'employees.name')
                ->orderByDesc('leave_forms.created_at')
                ->limit(6)
                ->get(),
        ]);
    }

    private function dateRangeLabel(Carbon $start, Carbon $end): string
    {
        if ($start->format('Y') !== $end->format('Y')) {
            return $start->format('M j, Y').' – '.$end->format('M j, Y');
        }

        return $start->format('M j').' – '.$end->format('M j, Y');
    }
}
