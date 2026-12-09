<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\Shift;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ShiftController extends Controller
{
    private const WEEKDAYS = [
        1 => 'Monday',
        2 => 'Tuesday',
        3 => 'Wednesday',
        4 => 'Thursday',
        5 => 'Friday',
        6 => 'Saturday',
        7 => 'Sunday',
    ];

    public function index(): View
    {
        return view('admin.shifts.index', [
            'shifts' => Shift::query()
                ->with(['employees', 'days'])
                ->orderBy('name')
                ->orderBy('shift_id')
                ->paginate(25),
            'weekdays' => self::WEEKDAYS,
        ]);
    }

    public function create(): View
    {
        return view('admin.shifts.create', [
            'employees' => $this->employees(),
            'shift' => new Shift,
            'days' => collect(),
            'selectedEmployeeIds' => [],
            'timeOptions' => $this->timeOptions(),
            'weekdays' => self::WEEKDAYS,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        [$data, $employeeIds, $days] = $this->validatedSchedule($request);

        DB::transaction(function () use ($data, $employeeIds, $days): void {
            $shift = Shift::create($data);
            $shift->employees()->sync($employeeIds);
            $shift->days()->createMany($days);
        });

        return redirect()->route('admin.shifts.index')->with('success', 'Shift created successfully.');
    }

    public function edit(Shift $shift): View
    {
        return view('admin.shifts.edit', [
            'employees' => $this->employees(),
            'shift' => $shift,
            'days' => $shift->days()->get()->keyBy('day_of_week'),
            'selectedEmployeeIds' => $shift->employees()->pluck('employees.emp_id')->all(),
            'timeOptions' => $this->timeOptions(),
            'weekdays' => self::WEEKDAYS,
        ]);
    }

    public function update(Request $request, Shift $shift): RedirectResponse
    {
        [$data, $employeeIds, $days] = $this->validatedSchedule($request);

        DB::transaction(function () use ($shift, $data, $employeeIds, $days): void {
            $shift->update($data);
            $shift->employees()->sync($employeeIds);
            $shift->days()->delete();
            $shift->days()->createMany($days);
        });

        return redirect()->route('admin.shifts.index')->with('success', 'Shift updated successfully.');
    }

    public function confirmDelete(Shift $shift): View
    {
        return view('admin.shifts.delete', [
            'shift' => $shift->load(['employees', 'days']),
            'weekdays' => self::WEEKDAYS,
        ]);
    }

    public function destroy(Shift $shift): RedirectResponse
    {
        $shift->delete();

        return redirect()->route('admin.shifts.index')->with('success', 'Shift deleted successfully.');
    }

    private function employees()
    {
        return Employee::query()
            ->where('role', 'employee')
            ->orderBy('name')
            ->get(['emp_id', 'name']);
    }

    private function timeOptions(): array
    {
        $options = [];
        $midnight = Carbon::createFromTime(0, 0, 0);

        foreach (range(0, 95) as $interval) {
            $options[] = $midnight->copy()->addMinutes($interval * 15)->format('h:i A');
        }

        return $options;
    }

    private function validatedSchedule(Request $request): array
    {
        $timeOptions = $this->timeOptions();
        $rules = [
            'name' => ['required', 'string', 'max:100'],
            'employee_ids' => ['required', 'array', 'min:1'],
            'employee_ids.*' => [
                'required',
                'integer',
                'distinct',
                Rule::exists('employees', 'emp_id')->where('role', 'employee'),
            ],
            'effective_from' => ['nullable', 'date'],
            'effective_until' => ['nullable', 'date', 'after_or_equal:effective_from'],
            'days' => ['required', 'array:1,2,3,4,5,6,7'],
        ];

        foreach (self::WEEKDAYS as $day => $label) {
            $rules["days.{$day}"] = ['sometimes', 'array'];
            $rules["days.{$day}.enabled"] = ['sometimes', 'accepted'];
            $rules["days.{$day}.start"] = ['required_if:days.'.$day.'.enabled,1', 'string', 'date_format:h:i A', Rule::in($timeOptions)];
            $rules["days.{$day}.end"] = ['required_if:days.'.$day.'.enabled,1', 'string', 'date_format:h:i A', Rule::in($timeOptions)];
        }

        $validator = Validator::make($request->all(), $rules);
        $validator->after(function ($validator) use ($request): void {
            $enabledDays = 0;
            $submittedDays = $request->input('days', []);

            foreach (self::WEEKDAYS as $day => $label) {
                if (! is_array($submittedDays)
                    || ! isset($submittedDays[$day])
                    || ! is_array($submittedDays[$day])
                    || ! isset($submittedDays[$day]['enabled'])
                    || ! in_array($submittedDays[$day]['enabled'], ['1', 1, true, 'yes', 'on'], true)) {
                    continue;
                }

                $enabledDays++;
                $startKey = "days.{$day}.start";
                $endKey = "days.{$day}.end";

                if ($validator->errors()->has($startKey) || $validator->errors()->has($endKey)) {
                    continue;
                }

                $start = Carbon::createFromFormat('!h:i A', $submittedDays[$day]['start']);
                $end = Carbon::createFromFormat('!h:i A', $submittedDays[$day]['end']);

                if ($start->format('H:i') === $end->format('H:i')) {
                    $validator->errors()->add($endKey, "{$label}: end time must be different from start time.");
                }
            }

            if ($enabledDays === 0) {
                $validator->errors()->add('days', 'Enable at least one weekday and enter its start and end times.');
            }
        });

        $validated = $validator->validate();
        $days = [];

        foreach (self::WEEKDAYS as $day => $label) {
            if (! isset($validated['days'][$day]['enabled'])) {
                continue;
            }

            $days[] = [
                'day_of_week' => $day,
                'expected_start' => Carbon::createFromFormat('!h:i A', $validated['days'][$day]['start'])->format('H:i:s'),
                'expected_end' => Carbon::createFromFormat('!h:i A', $validated['days'][$day]['end'])->format('H:i:s'),
            ];
        }

        return [
            [
                'name' => $validated['name'],
                'effective_from' => $validated['effective_from'] ?? null,
                'effective_until' => $validated['effective_until'] ?? null,
            ],
            $validated['employee_ids'],
            $days,
        ];
    }
}
