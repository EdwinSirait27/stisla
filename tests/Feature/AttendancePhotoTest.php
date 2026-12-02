<?php

namespace Tests\Feature;

use App\Http\Middleware\CheckDeviceBinding;
use App\Http\Middleware\ForcePasswordChange;
use App\Http\Middleware\RequireTwoFactor;
use App\Http\Middleware\SingleDeviceLogin;
use App\Http\Middleware\VerifyCsrfToken;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Foto absensi (employees_tables.attendance_photos) sebagai acuan verifikasi wajah absen & lembur mobile.
 * Data dibuat di dalam transaksi lalu di-rollback; S3 palsu.
 */
class AttendancePhotoTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        DB::beginTransaction();
        Storage::fake('s3');
        Mail::fake();
        $this->withoutMiddleware([SingleDeviceLogin::class, RequireTwoFactor::class, ForcePasswordChange::class, VerifyCsrfToken::class, CheckDeviceBinding::class]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        parent::tearDown();
    }

    private function employee(array $attrs = []): string
    {
        $id = (string) Str::uuid();
        DB::table('employees_tables')->insert($attrs + [
            'id' => $id, 'employee_pengenal' => 'T' . random_int(100000, 999999), 'employee_name' => 'Uji Foto ' . Str::random(4),
            'status' => 'Active', 'status_employee' => 'PKWT', 'created_at' => now(), 'updated_at' => now(),
        ]);
        return $id;
    }

    private function user(string $employeeId, array $permissions): User
    {
        $id = (string) Str::uuid();
        DB::table('users')->insert(['id' => $id, 'username' => 'uji-foto-' . Str::random(6), 'password' => bcrypt('rahasia-uji'),
            'employee_id' => $employeeId, 'created_at' => now(), 'updated_at' => now()]);
        $user = User::findOrFail($id);
        $role = Role::create(['name' => 'Uji Foto ' . Str::random(8), 'guard_name' => 'web']);
        $role->givePermissionTo($permissions);
        $user->assignRole($role);
        return $user;
    }

    public function test_init_command_copies_profile_photo_to_separate_file(): void
    {
        Storage::disk('s3')->put('employees-photos/uji-photos-1.jpg', 'wajah');
        $withPhoto = $this->employee(['photos' => 'employees-photos/uji-photos-1.jpg', 'employee_name' => 'Uji Foto Ada']);
        $missing = $this->employee(['photos' => 'employees-photos/tidak-ada.jpg', 'employee_name' => 'Uji Foto Hilang']);
        Storage::disk('s3')->put('employees-attendance-photos/sudah.jpg', 'lama');
        $already = $this->employee(['photos' => 'employees-photos/uji-photos-1.jpg', 'attendance_photos' => 'employees-attendance-photos/sudah.jpg']);

        $this->artisan('employees:init-attendance-photos --dry-run')->assertSuccessful();
        $this->assertNull(DB::table('employees_tables')->where('id', $withPhoto)->value('attendance_photos'));

        $this->artisan('employees:init-attendance-photos')->assertSuccessful();
        $path = DB::table('employees_tables')->where('id', $withPhoto)->value('attendance_photos');
        $this->assertStringStartsWith('employees-attendance-photos/uji-foto-ada-attendance-', $path);
        $this->assertSame('wajah', Storage::disk('s3')->get($path));
        // Salinan terpisah: menghapus foto profil tidak menghapus foto absensi
        Storage::disk('s3')->delete('employees-photos/uji-photos-1.jpg');
        Storage::disk('s3')->assertExists($path);
        $this->assertNull(DB::table('employees_tables')->where('id', $missing)->value('attendance_photos'));
        $this->assertSame('employees-attendance-photos/sudah.jpg', DB::table('employees_tables')->where('id', $already)->value('attendance_photos'));
    }

    public function test_mobile_attendance_requires_attendance_photo_not_profile_photo(): void
    {
        Storage::disk('s3')->put('employees-photos/profil.jpg', 'profil');
        $employee = $this->employee(['photos' => 'employees-photos/profil.jpg']);
        $user = $this->user($employee, ['mobile.attendance']);
        $payload = fn() => ['latitude' => -8.65, 'longitude' => 115.2, 'device_id' => 'uji-device', 'is_mock_location' => '0',
            'photo' => UploadedFile::fake()->image('selfie.jpg', 40, 40)];

        $this->actingAs($user, 'sanctum');
        // Foto profil saja tidak cukup
        $this->postJson('/api/mobile/attendance/checkin', $payload())->assertStatus(422)->assertJsonPath('code', 'NO_ATTENDANCE_PHOTO');
        $this->postJson('/api/mobile/overtime/checkin', $payload())->assertStatus(422)->assertJsonPath('code', 'NO_ATTENDANCE_PHOTO');
        $this->getJson('/api/mobile/profile')->assertOk()->assertJsonPath('data.attendance_photo_ready', false);

        // Setelah foto absensi diatur, pemeriksaan foto lolos (lanjut ke cek berikutnya, mis. roster)
        DB::table('employees_tables')->where('id', $employee)->update(['attendance_photos' => 'employees-attendance-photos/uji.jpg']);
        $user->unsetRelation('employee'); // di request sungguhan user dimuat ulang tiap request
        $res = $this->postJson('/api/mobile/attendance/checkin', $payload());
        $this->assertNotSame('NO_ATTENDANCE_PHOTO', $res->json('code'));
        $this->getJson('/api/mobile/profile')->assertOk()->assertJsonPath('data.attendance_photo_ready', true);
    }

    public function test_attendance_photo_image_access(): void
    {
        Storage::disk('s3')->put('employees-attendance-photos/uji-wajah.jpg', 'wajah');
        $owner = $this->employee(['attendance_photos' => 'employees-attendance-photos/uji-wajah.jpg']);
        $ownerUser = $this->user($owner, []);
        $hr = $this->user($this->employee(), ['ManageEmployee']);
        $other = $this->user($this->employee(), []);
        $url = route('useremployeeattendance.photo', 'uji-wajah.jpg');

        $this->actingAs($hr)->get($url)->assertOk();
        $this->actingAs($ownerUser)->get($url)->assertOk();
        $this->actingAs($other)->get($url)->assertForbidden();
    }

    public function test_profile_page_shows_attendance_photo_read_only(): void
    {
        Storage::disk('s3')->put('employees-attendance-photos/uji-profil.jpg', 'wajah');
        $with = $this->user($this->employee(['attendance_photos' => 'employees-attendance-photos/uji-profil.jpg', 'attendance_photos_updated_at' => now()]), []);
        $without = $this->user($this->employee(), []);

        $this->actingAs($with)->get('/feature-profile')->assertOk()
            ->assertSee(route('useremployeeattendance.photo', 'uji-profil.jpg'), false)
            ->assertSee('Diatur HR')->assertDontSee('name="attendance_photos"', false);
        $this->actingAs($without)->get('/feature-profile')->assertOk()
            ->assertSee('Belum diatur, absen di aplikasi dikunci.');
    }
}
