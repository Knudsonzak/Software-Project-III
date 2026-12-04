<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\Shift;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ShiftController extends Controller
{
    public function index(): View
    {
        return view('admin.shifts.index', [
            'shifts' => Shift::query()
                ->with('employee')
                ->orderBy('work_date')
                ->orderBy('expected_start')
                ->paginate(25),
        ]);
    }

    public function create(): View
    {
        return view('admin.shifts.create', [
            'employees' => $this->employees(),
            'shift' => new Shift(['work_date' => today()->toDateString()]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Shift::create($this->validatedShift($request));

        return redirect()->route('admin.shifts.index')->with('success', 'Shift assigned successfully.');
    }

    public function edit(Shift $shift): View
    {
        return view('admin.shifts.edit', [
            'employees' => $this->employees(),
            'shift' => $shift,
        ]);
    }

    public function update(Request $request, Shift $shift): RedirectResponse
    {
        $shift->update($this->validatedShift($request));

        return redirect()->route('admin.shifts.index')->with('success', 'Shift updated successfully.');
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

    private function validatedShift(Request $request): array
    {
        return $request->validate([
            'emp_id' => [
                'required',
                'integer',
                Rule::exists('employees', 'emp_id')->where('role', 'employee'),
            ],
            'work_date' => ['required', 'date'],
            'expected_start' => ['required', 'date_format:H:i'],
            'expected_end' => ['required', 'date_format:H:i', 'after:expected_start'],
        ]);
    }
}
