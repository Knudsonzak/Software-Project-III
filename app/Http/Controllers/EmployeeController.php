<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\Designation;
use App\Models\Employee;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

class EmployeeController extends Controller
{
    public function index(): View
    {
        return view('employees', [
            'employees' => Employee::with(['department', 'designation'])
                ->orderBy('name')
                ->get(),
            'departments' => Department::orderBy('department_name')->get(),
            'designations' => Designation::orderBy('designation_name')->get(),
        ]);
    }

    public function create(): View
    {
        return view('create', [
            'employee' => new Employee,
            'departments' => Department::orderBy('department_name')->get(),
            'designations' => Designation::orderBy('designation_name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->normalizeNullableIds($request);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:employees,email'],
            'phone' => ['nullable', 'string', 'max:20'],
            'role' => ['required', 'string', Rule::in(['employee', 'admin'])],
            'password' => ['required', 'string', 'min:8'],
            'salary' => ['required', 'numeric', 'min:0', 'max:99999999.99'],
            'department_id' => ['nullable', 'integer', 'exists:departments,department_id'],
            'designation_id' => ['nullable', 'integer', 'exists:designations,designation_id'],
            'profile_picture' => $this->pictureRules(),
        ]);

        $picturePath = null;
        try {
            if ($request->hasFile('profile_picture')) {
                $picturePath = $request->file('profile_picture')->store('profile_pictures', 'public');
                if ($picturePath === false) {
                    Log::error('Unable to store employee profile picture.');

                    return Redirect::back()->withInput()->with('error', 'Unable to save the profile picture. Please try again.');
                }
                $data['profile_picture'] = $picturePath;
            }

            Employee::create($data);
        } catch (Throwable $e) {
            report($e);
            if ($picturePath !== null && $picturePath !== false) {
                $this->deletePicture($picturePath);
            }

            return Redirect::back()
                ->withInput()
                ->with('error', 'Unable to create employee record. Please verify your inputs and try again.');
        }

        return Redirect::route('dashboard')
            ->with('success', 'Employee added.');
    }

    public function show(Employee $employee): View|RedirectResponse
    {
        $user = Auth::user();

        if (! $user) {
            return Redirect::route('login')
                ->with('error', 'Please log in to view employee details.');
        }

        if ($user->role !== 'admin' && (int) $user->emp_id !== (int) $employee->emp_id) {
            return Redirect::route('dashboard')
                ->with('error', 'You are not authorized to view that employee.');
        }

        $employee->load(['department', 'designation']);

        return view('show', [
            'employee' => $employee,
        ]);
    }

    public function edit(Employee $employee): View
    {
        return view('edit', [
            'employee' => $employee,
            'departments' => Department::orderBy('department_name')->get(),
            'designations' => Designation::orderBy('designation_name')->get(),
        ]);
    }

    public function update(Request $request, Employee $employee): RedirectResponse
    {
        $this->normalizeNullableIds($request);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'email',
                'max:255',
                Rule::unique('employees', 'email')->ignore($employee->emp_id, 'emp_id'),
            ],
            'phone' => ['nullable', 'string', 'max:20'],
            'role' => ['required', 'string', Rule::in(['employee', 'admin'])],
            'password' => ['nullable', 'string', 'min:8'],
            'salary' => ['required', 'numeric', 'min:0', 'max:99999999.99'],
            'department_id' => ['nullable', 'integer', 'exists:departments,department_id'],
            'designation_id' => ['nullable', 'integer', 'exists:designations,designation_id'],
            'profile_picture' => $this->pictureRules(),
        ]);

        if (blank($data['password'] ?? null)) {
            unset($data['password']);
        }

        unset($data['profile_picture']);
        $error = $this->updateEmployee($employee, $data, $request->file('profile_picture'));
        if ($error) {
            return Redirect::back()->withInput()->with('error', $error);
        }

        return Redirect::route('dashboard')
            ->with('success', 'Employee updated.');
    }

    public function updateOwnPicture(Request $request): RedirectResponse
    {
        abort_unless(\in_array($request->user()->role, ['employee', 'admin'], true), 403);

        $request->validate([
            'profile_picture' => $this->pictureRules('required'),
        ]);

        $employee = $request->user();
        $error = $this->updateEmployee($employee, [], $request->file('profile_picture'));
        if ($error) {
            return Redirect::route('employees.show', $employee)->with('error', $error);
        }

        return Redirect::route('employees.show', $employee)->with('success', 'Profile picture updated.');
    }

    private function updateEmployee(Employee $employee, array $data, ?UploadedFile $picture): ?string
    {
        $oldPicture = $employee->profile_picture;
        $picturePath = null;
        try {
            if ($picture) {
                $picturePath = $picture->store('profile_pictures', 'public');
                if ($picturePath === false) {
                    Log::error('Unable to store employee profile picture.', ['employee_id' => $employee->emp_id]);

                    return 'Unable to save the profile picture. Please try again.';
                }
                $data['profile_picture'] = $picturePath;
            }

            $employee->update($data);
        } catch (Throwable $e) {
            report($e);
            if ($picturePath !== null && $picturePath !== false) {
                $this->deletePicture($picturePath);
            }

            return 'Unable to update employee record. Please verify your inputs and try again.';
        }

        if ($picturePath !== null && $oldPicture && ! $this->deletePicture($oldPicture)) {
            return 'Employee updated, but the previous profile picture could not be removed.';
        }

        return null;
    }

    private function pictureRules(string $presence = 'nullable'): array
    {
        return [$presence, 'image', 'mimes:jpg,jpeg,png,webp', 'extensions:jpg,jpeg,png,webp', 'max:2048'];
    }

    public function destroy(Employee $employee): RedirectResponse
    {
        $picturePath = $employee->profile_picture;
        try {
            $employee->delete();
        } catch (Throwable $e) {
            report($e);

            return Redirect::route('dashboard')
                ->with('error', 'Unable to delete employee record because it may be referenced by other records.');
        }

        if ($picturePath && ! $this->deletePicture($picturePath)) {
            return Redirect::route('dashboard')->with('error', 'Employee deleted, but the profile picture could not be removed.');
        }

        return Redirect::route('dashboard')
            ->with('success', 'Employee deleted.');
    }

    private function deletePicture(string $path): bool
    {
        try {
            if (Storage::disk('public')->delete($path)) {
                return true;
            }
        } catch (Throwable $e) {
            report($e);
        }

        Log::error('Unable to delete employee profile picture.', ['path' => $path]);

        return false;
    }

    private function normalizeNullableIds(Request $request): void
    {
        foreach (['department_id', 'designation_id'] as $field) {
            if ($request->has($field) && $request->input($field) === '') {
                $request->merge([$field => null]);
            }
        }
    }
}
