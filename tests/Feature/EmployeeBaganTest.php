<?php

namespace Tests\Feature;

use App\Http\Middleware\ForcePasswordChange;
use App\Http\Middleware\RequireTwoFactor;
use App\Http\Middleware\SingleDeviceLogin;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** Data bagan organisasi (EmployeeController::getBagan). Data dibuat di dalam transaksi lalu di-rollback. */
class EmployeeBaganTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        DB::beginTransaction();
        $this->withoutMiddleware([SingleDeviceLogin::class, RequireTwoFactor::class, ForcePasswordChange::class]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        parent::tearDown();
    }

    private function id(): string
    {
        return (string) Str::uuid();
    }

    private function user(array $permissions): User
    {
        $eid = $this->id();
        DB::table('employees_tables')->insert(['id' => $eid, 'employee_pengenal' => 'TB' . random_int(1000, 9999), 'employee_name' => 'Uji Bagan Akun', 'status' => 'Resign']);
        $uid = $this->id();
        DB::table('users')->insert(['id' => $uid, 'username' => 'uji-bagan-' . Str::random(6), 'password' => 'x', 'employee_id' => $eid]);
        $user = User::findOrFail($uid);
        if ($permissions) {
            $role = Role::create(['name' => 'Uji Bagan ' . Str::random(6), 'guard_name' => 'web']);
            $role->givePermissionTo($permissions);
            $user->assignRole($role);
        }
        return $user;
    }

    public function test_superiors_manual_first_then_inferred_and_filtered_by_store(): void
    {
        $store = $this->id(); $dept = $this->id();
        DB::table('stores_tables')->insert(['id' => $store, 'name' => 'Uji Store Bagan']);
        DB::table('departments_tables')->insert(['id' => $dept, 'department_name' => 'Uji Dept Bagan']);
        // Level 1 = tertinggi (kolom level enum 1..12), jadi tidak ada karyawan lain di atas "boss"
        $g = [];
        foreach ([1, 2, 3] as $lvl) {
            $g[$lvl] = $this->id();
            DB::table('grading')->insert(['id' => $g[$lvl], 'grading_name' => "Uji G{$lvl}", 'level' => $lvl]);
        }
        $make = function (string $name, int $lvl) use ($g, $store, $dept) {
            $id = $this->id();
            DB::table('employees_tables')->insert(['id' => $id, 'employee_pengenal' => 'TB' . random_int(1000, 9999), 'employee_name' => $name, 'status' => 'Active', 'grading_id' => $g[$lvl]]);
            DB::table('employee_stores')->insert(['id' => $this->id(), 'store_id' => $store, 'employee_id' => $id, 'is_primary' => 1]);
            DB::table('employee_departments')->insert(['id' => $this->id(), 'department_id' => $dept, 'employee_id' => $id, 'is_primary' => 1]);
            return $id;
        };
        $boss = $make('Uji Boss', 1);
        $mid = $make('Uji Mid', 2);
        $staff = $make('Uji Staff', 3);
        $manual = $make('Uji Manual', 3);
        DB::table('employee_atasans')->insert(['id' => $this->id(), 'employee_id' => $manual, 'atasan_id' => $boss, 'is_primary' => 1, 'created_at' => now(), 'updated_at' => now()]);

        $res = $this->actingAs($this->user(['ManageEmployee']))
            ->getJson(route('employee.bagan', ['store_id' => $store, 'department_id' => 'all']))->assertOk();
        $nodes = collect($res->json('nodes'))->keyBy('id');

        $this->assertCount(4, $nodes);
        $this->assertSame([null, null], [$nodes[$boss]['atasan_id'], $nodes[$boss]['atasan_source']]);
        $this->assertSame([$boss, 'inferred'], [$nodes[$mid]['atasan_id'], $nodes[$mid]['atasan_source']]);
        $this->assertSame([$mid, 'inferred'], [$nodes[$staff]['atasan_id'], $nodes[$staff]['atasan_source']]);
        $this->assertSame([$boss, 'manual', 'Uji Boss'], [$nodes[$manual]['atasan_id'], $nodes[$manual]['atasan_source'], $nodes[$manual]['atasan_name']]);
        $this->assertSame(['Uji Store Bagan', 'Uji Dept Bagan', 'Uji G3'], [$nodes[$staff]['store'], $nodes[$staff]['department'], $nodes[$staff]['grading']]);
        $this->assertGreaterThanOrEqual(4, $res->json('total_active'));
    }

    public function test_requires_manage_employee(): void
    {
        $this->actingAs($this->user([]))->getJson(route('employee.bagan'))->assertForbidden();
    }
}
