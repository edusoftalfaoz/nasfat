<?php

namespace Tests\Feature;

use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\SchoolFixtures;
use Tests\TestCase;

class PanelSmokeTest extends TestCase
{
    use RefreshDatabase, SchoolFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPermissions();
    }

    public function test_every_admin_resource_index_loads_for_a_super_admin(): void
    {
        $this->classWithStudents();
        $this->actingAs($this->staff([], admin: true));
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $failures = [];
        foreach (Filament::getPanel('admin')->getResources() as $resource) {
            foreach ($resource::getPages() as $name => $page) {
                if ($name !== 'index') {
                    continue;
                }
                $status = $this->get($resource::getUrl('index'))->status();
                if ($status !== 200) {
                    $failures[] = class_basename($resource) . " => HTTP {$status}";
                }
            }
        }

        $this->assertSame([], $failures, implode("\n", $failures));
    }

    public function test_admin_dashboard_and_pages_load(): void
    {
        $this->actingAs($this->staff([], admin: true));
        $this->get('/admin')->assertOk();
        $this->get('/admin/batch-attendance')->assertOk();
    }

    public function test_student_panel_pages_load(): void
    {
        [, $students] = $this->classWithStudents(['Ada Obi']);
        $this->actingAs($students[0]);
        Filament::setCurrentPanel(Filament::getPanel('student'));

        $this->get('/student/dashboard')->assertOk();
        foreach (Filament::getPanel('student')->getResources() as $resource) {
            $this->get($resource::getUrl('index'))->assertOk();
        }
    }

    public function test_students_cannot_enter_the_staff_panel_and_staff_without_access_cannot_either(): void
    {
        [, $students] = $this->classWithStudents(['Ada Obi']);

        $this->actingAs($students[0])->get('/admin')->assertForbidden();
        $this->actingAs($this->staff())->get('/admin')->assertForbidden(); // no roles, no permissions
        $this->actingAs($this->staff(['students.view']))->get('/admin')->assertOk();
    }

    public function test_staff_cannot_enter_the_student_panel(): void
    {
        $this->actingAs($this->staff([], admin: true))->get('/student')->assertForbidden();
    }
}
