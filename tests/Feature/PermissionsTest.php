<?php

namespace Tests\Feature;

use App\Filament\Resources\FeePaymentResource;
use App\Filament\Resources\FeeStructureResource;
use App\Filament\Resources\ResultUploadResource;
use App\Filament\Resources\RoleResource;
use App\Filament\Resources\SchoolClassResource;
use App\Filament\Resources\SettingResource;
use App\Filament\Resources\StudentFeeResource;
use App\Filament\Resources\StudentiResource;
use App\Filament\Resources\RoleResource\Pages\CreateRole;
use App\Filament\Resources\RoleResource\Pages\EditRole;
use App\Filament\Resources\TeacherResource;
use App\Filament\Resources\TeacherResource\Pages\CreateTeacher;
use App\Filament\Resources\TeacherResource\Pages\EditTeacher;
use App\Filament\Resources\TeacherResource\Pages\ListTeachers;
use App\Filament\Support\PermissionPicker;
use App\Models\Role;
use App\Models\User;
use App\Support\PermissionRegistry;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;
use Tests\Support\SchoolFixtures;
use Tests\TestCase;

class PermissionsTest extends TestCase
{
    use RefreshDatabase, SchoolFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPermissions();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    private function names(User $u): array
    {
        return $u->fresh()->permissionNames()->sort()->values()->all();
    }

    // ---------------------------------------------------------------- the model

    public function test_permissions_combine_from_every_role_and_direct_grants(): void
    {
        $u = $this->staff(['students.view'], roles: ['Accounts Clerk', 'Registrar']);

        $this->assertTrue($u->hasPermission('fee_payments.record'));   // Accounts Clerk
        $this->assertTrue($u->hasPermission('classes.delete'));        // Registrar
        $this->assertTrue($u->hasPermission('students.view'));         // direct
        $this->assertFalse($u->hasPermission('fee_payments.reverse')); // nobody gave it
        $this->assertFalse($u->hasPermission('roles.assign'));
    }

    public function test_any_number_of_features_can_be_given_to_any_staff_and_taken_back(): void
    {
        $u = $this->staff();
        $this->assertFalse($u->canAccessPanel(Filament::getPanel('admin')));

        $u->directPermissions()->sync(\App\Models\Permission::whereIn('name', ['books.view', 'buses.view', 'fee_payments.record', 'attendance.create'])->pluck('id'));
        $u = $u->fresh();
        $this->assertCount(4, $u->permissionNames());
        $this->assertTrue($u->canAccessPanel(Filament::getPanel('admin')));

        $u->directPermissions()->detach();
        $this->assertFalse($u->fresh()->canAccessPanel(Filament::getPanel('admin')));
    }

    public function test_super_admin_passes_every_check_and_gates_are_defined_for_every_permission(): void
    {
        $admin = $this->staff(admin: true);
        $this->assertTrue($admin->hasPermission('anything.at.all'));
        $this->assertTrue(Gate::forUser($admin)->allows('fee_payments.reverse'));

        $clerk = $this->staff(roles: ['Accounts Clerk']);
        $this->assertTrue(Gate::forUser($clerk)->allows('fee_payments.record'));
        $this->assertTrue(Gate::forUser($clerk)->denies('fee_payments.reverse'));
        foreach (PermissionRegistry::names() as $n) {
            $this->assertTrue(Gate::has($n), $n);
        }
    }

    public function test_sync_is_idempotent_and_never_removes_grants(): void
    {
        $role = Role::where('name', 'Bursar')->first();
        $before = $role->permissions()->count();

        PermissionRegistry::sync();
        PermissionRegistry::sync();
        PermissionRegistry::seedDefaultRoles();

        $this->assertSame($before, $role->fresh()->permissions()->count());
        $this->assertSame(count(PermissionRegistry::names()), \App\Models\Permission::count());
    }

    public function test_a_role_the_school_edited_is_not_overwritten_by_a_later_sync(): void
    {
        $role = Role::where('name', 'Bursar')->first();
        $role->permissions()->sync([]);

        PermissionRegistry::seedDefaultRoles();

        $this->assertSame(0, $role->fresh()->permissions()->count());
    }

    // ---------------------------------------------------------------- resources honour permissions

    public function test_staff_only_reach_the_screens_they_were_given(): void
    {
        $clerk = $this->staff(['students.view', 'fee_invoices.view']);
        $this->actingAs($clerk);

        $this->get(StudentiResource::getUrl())->assertOk();
        $this->get(StudentFeeResource::getUrl())->assertOk();
        $this->get(RoleResource::getUrl())->assertForbidden();
        $this->get(FeeStructureResource::getUrl())->assertForbidden();
        $this->get(FeePaymentResource::getUrl())->assertForbidden();
        $this->get(SettingResource::getUrl())->assertForbidden();
        $this->get(ResultUploadResource::getUrl('manual-entry'))->assertForbidden();
        $this->get('/admin/batch-attendance')->assertForbidden();
    }

    public function test_view_permission_alone_does_not_allow_create_edit_or_delete(): void
    {
        $this->actingAs($this->staff(['classes.view']));

        $this->get(SchoolClassResource::getUrl())->assertOk();
        $this->get(SchoolClassResource::getUrl('create'))->assertForbidden();
    }

    public function test_the_menu_only_lists_what_the_user_can_open(): void
    {
        $this->actingAs($this->staff(['fee_payments.view']));
        $labels = collect(Filament::getNavigation())->flatMap(fn ($g) => collect($g->getItems())->map->getLabel())->all();

        $this->assertContains('Payments Ledger', $labels);
        $this->assertNotContains('Roles & Permissions', $labels);
        $this->assertNotContains('Student Fees', $labels);
    }

    // ---------------------------------------------------------------- plain routes were wide open

    public function test_guests_are_sent_to_a_login_page_not_a_500(): void
    {
        $this->get('/report-cards/1')->assertRedirect(route('filament.admin.auth.login'));
        $this->get('/download-report-cards/1')->assertRedirect(route('filament.admin.auth.login'));
        $this->get('/download-result/1')->assertRedirect(route('filament.student.auth.login'));
        $this->get('/homework/1/download')->assertRedirect(route('filament.student.auth.login'));
    }

    public function test_students_cannot_open_the_whole_schools_report_cards(): void
    {
        [, $students] = $this->classWithStudents(['Ada Obi']);
        $root = $this->resultRoot();

        $this->actingAs($students[0])->get(route('report-cards.show', $root))->assertForbidden();
        $this->get(route('download-report-cards', $root->id))->assertForbidden();
        $this->post(route('teacher-remark.save'), [])->assertForbidden();
    }

    public function test_report_cards_need_the_report_cards_permission(): void
    {
        $root = $this->resultRoot();

        $this->actingAs($this->staff(['students.view']))->get(route('report-cards.show', $root))->assertForbidden();
        $this->actingAs($this->staff(['report_cards.view']))->get(route('report-cards.show', $root))->assertOk();
    }

    public function test_the_debug_symlink_route_is_gone(): void
    {
        $this->get('/symlink')->assertNotFound();
    }

    // ---------------------------------------------------------------- Role screens

    public function test_roles_are_created_and_edited_through_the_screen(): void
    {
        $this->actingAs($this->staff(['roles.view', 'roles.create', 'roles.edit'], admin: true));

        Livewire::test(CreateRole::class)
            ->fillForm([
                'name' => 'Librarian',
                'description' => 'Runs the library',
                'perms' => ['books' => ['books.view', 'books.create'], 'buses' => ['buses.view']],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $role = Role::where('name', 'Librarian')->firstOrFail();
        $this->assertEqualsCanonicalizing(['books.view', 'books.create', 'buses.view'], $role->permissions()->pluck('name')->all());

        Livewire::test(EditRole::class, ['record' => $role->id])
            ->assertFormSet(['perms' => ['books' => ['books.view', 'books.create'], 'buses' => ['buses.view']]])
            ->fillForm(['perms' => ['books' => ['books.view'], 'buses' => []]])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(['books.view'], $role->permissions()->pluck('name')->all());
    }

    public function test_role_names_must_be_unique(): void
    {
        $this->actingAs($this->staff(admin: true));
        Livewire::test(CreateRole::class)->fillForm(['name' => 'Bursar'])->call('create')->assertHasFormErrors(['name' => 'unique']);
    }

    public function test_unknown_permission_names_in_a_forged_request_are_dropped(): void
    {
        $this->assertSame(['books.view'], PermissionPicker::toNames(['books' => ['books.view', 'hack.everything', 'is_admin']]));
    }

    // ---------------------------------------------------------------- Staff screens

    public function test_a_non_teaching_staff_member_can_be_created_with_roles_and_extra_permissions(): void
    {
        $this->actingAs($this->staff(['teachers.view', 'teachers.create', 'roles.assign'], admin: true));
        $bursar = Role::where('name', 'Bursar')->first();

        Livewire::test(CreateTeacher::class)
            ->fillForm([
                'name' => 'Mrs Bursar', 'email' => 'bursar@school.test', 'password' => 'secret-pass-1', 'branch_id' => $this->branch()->id,
                'is_teaching_staff' => false,
                'roles' => [$bursar->id],
                'perms' => ['books' => ['books.view']],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $u = User::where('email', 'bursar@school.test')->firstOrFail();
        $this->assertNull($u->teacher);
        $this->assertTrue($u->hasPermission('fee_payments.reverse')); // via Bursar role
        $this->assertTrue($u->hasPermission('books.view'));           // direct
        $this->assertFalse($u->hasPermission('students.delete'));
        $this->assertTrue($u->canAccessPanel(Filament::getPanel('admin')));
    }

    public function test_edit_loads_existing_direct_permissions_and_saves_changes(): void
    {
        $this->actingAs($admin = $this->staff(admin: true));
        $target = $this->staff(['books.view', 'buses.view']);

        Livewire::test(EditTeacher::class, ['record' => $target->id])
            ->assertFormSet(['perms' => ['books' => ['books.view'], 'buses' => ['buses.view']]])
            ->fillForm(['perms' => ['books' => ['books.view', 'books.edit'], 'buses' => []]])
            ->call('save')->assertHasNoFormErrors();

        $this->assertSame(['books.edit', 'books.view'], $this->names($target));
    }

    public function test_a_delegate_cannot_grant_permissions_they_do_not_hold_or_make_anyone_super_admin(): void
    {
        // Has staff-edit + assign rights and can see/reverse fees? No: only fee_payments.view.
        $delegate = $this->staff(['teachers.view', 'teachers.edit', 'roles.assign', 'fee_payments.view']);
        $target = $this->staff(['buses.view', 'inventory.delete']);   // inventory.delete is above the delegate's own level
        $this->actingAs($delegate);

        Livewire::test(EditTeacher::class, ['record' => $target->id])
            ->fillForm([
                // tries to add reverse (not held) + view (held), and to remove buses.view (not held -> can't touch)
                'perms' => ['fee_payments' => ['fee_payments.view', 'fee_payments.reverse']],
                'is_admin' => true,
            ])
            ->call('save');

        $final = $this->names($target);
        $this->assertContains('fee_payments.view', $final);           // allowed: delegate holds it
        $this->assertNotContains('fee_payments.reverse', $final);     // escalation blocked
        $this->assertContains('inventory.delete', $final);            // not the delegate's to remove
        $this->assertContains('buses.view', $final);
        $this->assertFalse($target->fresh()->is_admin);               // only a super admin can promote
    }

    public function test_a_delegate_cannot_hand_out_a_role_stronger_than_themselves(): void
    {
        $delegate = $this->staff(['teachers.view', 'teachers.edit', 'roles.assign', 'fee_payments.view']);
        $this->actingAs($delegate);

        // A role made only of things the delegate already holds is fine to hand out.
        $safe = Role::create(['name' => 'Ledger Viewer']);
        $safe->permissions()->sync(\App\Models\Permission::where('name', 'fee_payments.view')->pluck('id'));

        Livewire::test(EditTeacher::class, ['record' => $this->staff()->id])
            ->assertFormFieldExists('roles', function (\Filament\Forms\Components\Select $field) {
                $options = $field->getOptions();

                return in_array('Ledger Viewer', $options)
                    && ! in_array('Bursar', $options)
                    && ! in_array('Accounts Clerk', $options) // includes fee_payments.record, which the delegate lacks
                    && ! in_array('Exam Officer', $options);
            });
    }

    public function test_without_assign_permission_the_access_section_is_not_even_shown_or_saved(): void
    {
        $editor = $this->staff(['teachers.view', 'teachers.edit']);
        $target = $this->staff(['books.view']);
        $this->actingAs($editor);

        Livewire::test(EditTeacher::class, ['record' => $target->id])
            ->fillForm(['name' => 'Renamed', 'perms' => ['books' => []], 'roles' => [Role::first()->id]])
            ->call('save');

        $this->assertSame('Renamed', $target->fresh()->name);
        $this->assertSame(['books.view'], $this->names($target));
        $this->assertCount(0, $target->fresh()->roles);
    }

    public function test_the_inline_super_admin_toggle_is_locked_for_non_super_admins(): void
    {
        $editor = $this->staff(['teachers.view', 'teachers.edit']);
        $victim = $this->staff(['books.view']);
        $this->actingAs($editor);

        Livewire::test(ListTeachers::class)
            ->call('updateTableColumnState', 'is_admin', (string) $victim->id, true);

        $this->assertFalse($victim->fresh()->is_admin);
    }

    public function test_staff_list_includes_non_teaching_staff_and_excludes_students(): void
    {
        [, $students] = $this->classWithStudents(['Ada Obi']);
        $bursar = $this->staff(roles: ['Bursar']);
        $this->actingAs($this->staff(admin: true));

        Livewire::test(ListTeachers::class)
            ->assertCanSeeTableRecords([$bursar])
            ->assertCanNotSeeTableRecords([$students[0]]);
    }

    public function test_role_resource_checks_use_the_roles_group(): void
    {
        $this->actingAs($this->staff(['roles.view']));
        $this->assertTrue(RoleResource::canViewAny());
        $this->assertFalse(RoleResource::canCreate());
        $this->assertFalse(TeacherResource::canViewAny());
    }

    public function test_the_create_admin_command_makes_a_working_super_admin(): void
    {
        $this->artisan('portal:create-admin', ['--name' => 'Head Admin', '--email' => 'head@school.test', '--password' => 'a-strong-pass'])->assertSuccessful();

        $u = User::where('email', 'head@school.test')->firstOrFail();
        $this->assertTrue($u->isSuperAdmin());
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('a-strong-pass', $u->password));
        $this->assertTrue($u->canAccessPanel(Filament::getPanel('admin')));

        $this->artisan('portal:create-admin', ['--name' => 'X', '--email' => 'bad', '--password' => 'short'])->assertFailed();
    }
}
