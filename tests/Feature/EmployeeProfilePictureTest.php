<?php

namespace Tests\Feature;

use App\Models\Employee;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class EmployeeProfilePictureTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_create_employee_with_a_picture_and_both_profiles_render_it(): void
    {
        Storage::fake('public');
        $admin = $this->employee('admin@example.com', 'admin');

        $this->actingAs($admin)->get(route('employees.create'))
            ->assertOk()->assertSee('enctype="multipart/form-data"', false);
        $this->post(route('employees.store'), $this->data(['profile_picture' => $this->image()]))
            ->assertRedirect(route('dashboard'))->assertSessionHas('success');

        $employee = Employee::where('email', 'new@example.com')->firstOrFail();
        $this->assertStringStartsWith('profile_pictures/', $employee->profile_picture);
        Storage::disk('public')->assertExists($employee->profile_picture);
        $url = asset('storage/'.$employee->profile_picture);
        $this->get(route('employees.show', $employee))->assertOk()->assertSee($url);
        $this->actingAs($employee)->get(route('dashboard'))->assertOk()->assertSee($url);
        $this->get(route('employees.show', $employee))->assertOk()->assertSee($url)->assertDontSee('Edit employee');
    }

    public function test_replace_preserves_picture_when_no_upload_and_deletion_cleans_up(): void
    {
        Storage::fake('public');
        $admin = $this->employee('admin@example.com', 'admin');
        $employee = $this->employee('employee@example.com');
        $old = $this->image()->store('profile_pictures', 'public');
        $employee->update(['profile_picture' => $old]);

        $this->actingAs($admin)->get(route('employees.edit', $employee))
            ->assertOk()->assertSee('enctype="multipart/form-data"', false);
        $this->put(route('employees.update', $employee), $this->data(['email' => $employee->email]))
            ->assertRedirect(route('dashboard'))->assertSessionHas('success');
        $this->assertSame($old, $employee->fresh()->profile_picture);
        Storage::disk('public')->assertExists($old);

        $this->put(route('employees.update', $employee), $this->data([
            'email' => $employee->email,
            'profile_picture' => $this->image(),
        ]))->assertRedirect(route('dashboard'))->assertSessionHas('success');
        $new = $employee->fresh()->profile_picture;
        $this->assertNotSame($old, $new);
        Storage::disk('public')->assertMissing($old);
        Storage::disk('public')->assertExists($new);

        $this->delete(route('employees.destroy', $employee))
            ->assertRedirect(route('dashboard'))->assertSessionHas('success');
        $this->assertDatabaseMissing('employees', ['emp_id' => $employee->emp_id]);
        Storage::disk('public')->assertMissing($new);
    }

    public function test_default_avatar_is_shown_when_picture_is_missing(): void
    {
        $admin = $this->employee('admin@example.com', 'admin');
        $employee = $this->employee('employee@example.com');
        $placeholder = asset('images/default-avatar.svg');

        $this->actingAs($admin)->get(route('employees.show', $employee))->assertOk()->assertSee($placeholder);
        $this->actingAs($employee)->get(route('dashboard'))->assertOk()->assertSee($placeholder);
    }

    public function test_invalid_and_oversized_uploads_are_rejected_without_changing_picture(): void
    {
        Storage::fake('public');
        $admin = $this->employee('admin@example.com', 'admin');
        $employee = $this->employee('employee@example.com');
        $old = $this->image()->store('profile_pictures', 'public');
        $employee->update(['profile_picture' => $old]);

        foreach ([
            UploadedFile::fake()->createWithContent('document.pdf', '%PDF-1.4'),
            UploadedFile::fake()->createWithContent('program.exe', 'not an image'),
            $this->image()->size(2049),
            $this->image('picture.exe'),
        ] as $invalid) {
            $this->actingAs($admin)->from(route('employees.edit', $employee))
                ->put(route('employees.update', $employee), $this->data([
                    'email' => $employee->email,
                    'profile_picture' => $invalid,
                ]))->assertRedirect(route('employees.edit', $employee))->assertSessionHasErrors('profile_picture');
            $this->assertSame($old, $employee->fresh()->profile_picture);
            Storage::disk('public')->assertExists($old);
        }

        $this->from(route('employees.create'))
            ->post(route('employees.store'), $this->data(['profile_picture' => $this->image()->size(2049)]))
            ->assertSessionHasErrors('profile_picture');
        $this->assertDatabaseMissing('employees', ['email' => 'new@example.com']);
    }

    public function test_failed_database_update_removes_new_picture_and_retains_old_picture(): void
    {
        Storage::fake('public');
        $admin = $this->employee('admin@example.com', 'admin');
        $employee = $this->employee('employee@example.com');
        $old = $this->image()->store('profile_pictures', 'public');
        $employee->update(['profile_picture' => $old]);
        Employee::updating(fn () => throw new RuntimeException('Database update failed'));

        $this->actingAs($admin)->put(route('employees.update', $employee), $this->data([
            'email' => $employee->email,
            'profile_picture' => $this->image(),
        ]))->assertSessionHas('error');

        $this->assertSame($old, $employee->fresh()->profile_picture);
        $this->assertSame([$old], Storage::disk('public')->allFiles('profile_pictures'));
    }

    public function test_non_admin_cannot_manage_other_employee_records(): void
    {
        Storage::fake('public');
        $employee = $this->employee('employee@example.com');
        $other = $this->employee('other@example.com');

        $this->actingAs($employee)->get(route('employees.create'))->assertForbidden();
        $this->get(route('employees.edit', $other))->assertForbidden();
        $this->post(route('employees.store'), $this->data(['profile_picture' => $this->image()]))->assertForbidden();
        $this->put(route('employees.update', $other), $this->data(['profile_picture' => $this->image()]))->assertForbidden();
        $this->delete(route('employees.destroy', $other))->assertForbidden();
        $this->assertSame([], Storage::disk('public')->allFiles('profile_pictures'));
        $this->assertDatabaseHas('employees', ['emp_id' => $other->emp_id]);
    }

    public function test_employee_can_find_profile_and_replace_only_their_own_picture(): void
    {
        Storage::fake('public');
        $employee = $this->employee('employee@example.com');
        $other = $this->employee('other@example.com');
        $old = $this->image()->store('profile_pictures', 'public');
        $employee->update(['profile_picture' => $old]);

        $this->actingAs($employee)->get(route('dashboard'))
            ->assertOk()->assertSee('My profile')->assertSee(route('employees.show', $employee));
        $this->get(route('employees.show', $employee))
            ->assertOk()->assertSee($employee->email)->assertSee('Drag and drop an image')
            ->assertSee('enctype="multipart/form-data"', false)->assertSee('Save picture');

        $this->post(route('profile.picture.update'), [
            'profile_picture' => $this->image(),
            'emp_id' => $other->emp_id,
            'role' => 'admin',
        ])->assertRedirect(route('employees.show', $employee))->assertSessionHas('success');

        $new = $employee->fresh()->profile_picture;
        $this->assertNotSame($old, $new);
        $this->assertSame('employee', $employee->fresh()->role);
        $this->assertNull($other->fresh()->profile_picture);
        Storage::disk('public')->assertExists($new);
        Storage::disk('public')->assertMissing($old);
        $pictureUrl = asset('storage/'.$new);
        $this->get(route('dashboard'))->assertSee($pictureUrl);
        $admin = $this->employee('admin@example.com', 'admin');
        $this->actingAs($admin)->get(route('employees.index'))
            ->assertOk()
            ->assertSeeInOrder([
                '<img class="avatar" src="'.$pictureUrl.'" alt="">',
                $employee->email,
            ], false)
            ->assertSee('<img class="avatar" src="'.asset('images/default-avatar.svg').'" alt="">', false)
            ->assertDontSee(asset('storage/'.$old));
        $this->get(route('employees.show', $employee))
            ->assertOk()->assertSee($pictureUrl);
    }

    public function test_admin_can_open_their_profile_and_update_their_own_picture(): void
    {
        Storage::fake('public');
        $admin = $this->employee('admin@example.com', 'admin');
        $other = $this->employee('employee@example.com');
        $profileUrl = route('employees.show', $admin);

        $this->actingAs($admin)->get(route('dashboard'))
            ->assertOk()->assertSee('My profile')->assertSee($profileUrl);
        $this->get($profileUrl)
            ->assertOk()->assertSee('Update profile picture')
            ->assertSee('class="employee-nav-item is-active" href="'.$profileUrl.'"', false)
            ->assertSee('enctype="multipart/form-data"', false);

        $this->post(route('profile.picture.update'), ['profile_picture' => $this->image()])
            ->assertRedirect($profileUrl)->assertSessionHas('success', 'Profile picture updated.');

        $picture = $admin->fresh()->profile_picture;
        $this->assertSame('admin', $admin->fresh()->role);
        $this->assertNull($other->fresh()->profile_picture);
        Storage::disk('public')->assertExists($picture);
        $this->get(route('dashboard'))->assertSee(asset('storage/'.$picture));
    }

    public function test_profile_picture_url_uses_the_current_request_host_and_port(): void
    {
        Storage::fake('public');
        $employee = $this->employee('employee@example.com');
        $picture = $this->image()->store('profile_pictures', 'public');
        $employee->update(['profile_picture' => $picture]);

        $this->actingAs($employee)
            ->get('http://127.0.0.1:8000/dashboard')
            ->assertOk()
            ->assertSee('src="http://127.0.0.1:8000/storage/'.$picture.'"', false);
    }

    public function test_self_upload_rejects_invalid_files_and_requires_authentication(): void
    {
        Storage::fake('public');
        $employee = $this->employee('employee@example.com');
        $old = $this->image()->store('profile_pictures', 'public');
        $employee->update(['profile_picture' => $old]);

        $this->post(route('profile.picture.update'), [])->assertRedirect(route('login'));
        foreach ([
            UploadedFile::fake()->createWithContent('document.pdf', '%PDF-1.4'),
            $this->image()->size(2049),
        ] as $invalid) {
            $this->actingAs($employee)->from(route('employees.show', $employee))
                ->post(route('profile.picture.update'), ['profile_picture' => $invalid])
                ->assertRedirect(route('employees.show', $employee))->assertSessionHasErrors('profile_picture');
            $this->assertSame($old, $employee->fresh()->profile_picture);
            Storage::disk('public')->assertExists($old);
        }

        $this->actingAs($employee)->post(route('profile.picture.update'), [])->assertSessionHasErrors('profile_picture');
    }

    private function employee(string $email, string $role = 'employee'): Employee
    {
        return Employee::create($this->data(['email' => $email, 'role' => $role]));
    }

    private function data(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Test Employee',
            'email' => 'new@example.com',
            'password' => 'password123',
            'salary' => 50000,
            'role' => 'employee',
        ], $overrides);
    }

    private function image(string $name = 'photo.png'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/a9sAAAAASUVORK5CYII='
        ));
    }
}
