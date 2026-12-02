<?php

namespace Tests\Feature;

use App\Http\Middleware\ForcePasswordChange;
use App\Http\Middleware\RequireTwoFactor;
use App\Http\Middleware\SingleDeviceLogin;
use App\Models\Sop;
use App\Models\SopDistribution;
use App\Models\SopVersion;
use App\Models\User;
use App\Support\DocxToHtml;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;
use ZipArchive;

/**
 * Alur modul SOP dari ujung ke ujung: buat → ajukan → kembalikan → ajukan ulang → setujui → terbit
 * → distribusi sesuai scope → baca & konfirmasi → revisi Word → sinkron scope → cabut.
 * Semua data dibuat di dalam transaksi lalu di-rollback; file ke S3 palsu.
 */
class SopModuleTest extends TestCase
{
    private array $ids = [];
    private array $tmp = [];

    protected function setUp(): void
    {
        parent::setUp();
        DB::beginTransaction();
        Storage::fake('s3');
        Mail::fake();
        // Config lokal ter-cache (APP_ENV bukan testing), jadi CSRF tidak otomatis dilewati
        $this->withoutMiddleware([SingleDeviceLogin::class, RequireTwoFactor::class, ForcePasswordChange::class, \App\Http\Middleware\VerifyCsrfToken::class]);
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        // Cache permission sempat memuat role sementara dari test
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        foreach ($this->tmp as $f) @unlink($f);
        parent::tearDown();
    }

    private function uuid(): string
    {
        return (string) Str::uuid();
    }

    private function employee(string $key, array $attrs = []): string
    {
        $id = $this->uuid();
        DB::table('employees_tables')->insert($attrs + [
            'id' => $id, 'employee_pengenal' => 'T' . random_int(100000, 999999), 'employee_name' => 'Uji ' . ucfirst($key),
            'status' => 'Active', 'status_employee' => 'PKWT', 'created_at' => now(), 'updated_at' => now(),
        ]);
        return $this->ids[$key] = $id;
    }

    private function user(string $employeeKey, array $permissions = []): User
    {
        $id = $this->uuid();
        DB::table('users')->insert([
            'id' => $id, 'username' => 'uji-' . $employeeKey . '-' . Str::random(6),
            'password' => bcrypt('rahasia-uji'), 'employee_id' => $this->ids[$employeeKey], 'created_at' => now(), 'updated_at' => now(),
        ]);
        $user = User::findOrFail($id);
        if ($permissions) {
            // Permission diberikan lewat role (model_has_permissions.model_id bertipe bigint, id user UUID)
            $role = \Spatie\Permission\Models\Role::create(['name' => 'Uji SOP ' . Str::random(8), 'guard_name' => 'web']);
            $role->givePermissionTo($permissions);
            $user->assignRole($role);
        }
        return $user;
    }

    /** SOP_SNAPSHOT_DIR=... menyimpan HTML halaman untuk pemeriksaan tampilan (opsional). */
    private function snap(string $name, $response)
    {
        if ($dir = getenv('SOP_SNAPSHOT_DIR')) {
            @mkdir($dir, 0775, true);
            file_put_contents("{$dir}/{$name}.html", $response->getContent());
        }
        return $response;
    }

    private function png(): string
    {
        $im = imagecreatetruecolor(20, 10);
        ob_start(); imagepng($im); $raw = ob_get_clean(); imagedestroy($im);
        return 'data:image/png;base64,' . base64_encode($raw);
    }

    private function docx(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'sop') . '.docx';
        $this->tmp[] = $path;
        $w = 'xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"';
        $xml = <<<XML
<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<w:document {$w}><w:body>
<w:p><w:pPr><w:pStyle w:val="Heading1"/></w:pPr><w:r><w:t>Tujuan</w:t></w:r></w:p>
<w:p><w:r><w:rPr><w:b/></w:rPr><w:t>Penting:</w:t></w:r><w:r><w:t xml:space="preserve"> periksa barang &amp; faktur.</w:t></w:r></w:p>
<w:p><w:pPr><w:numPr><w:ilvl w:val="0"/><w:numId w:val="1"/></w:numPr></w:pPr><w:r><w:t>Langkah satu</w:t></w:r></w:p>
<w:p><w:pPr><w:numPr><w:ilvl w:val="0"/><w:numId w:val="1"/></w:numPr></w:pPr><w:r><w:t>Langkah dua</w:t></w:r></w:p>
<w:tbl><w:tr><w:tc><w:p><w:r><w:t>Kolom A</w:t></w:r></w:p></w:tc><w:tc><w:p><w:r><w:t>Kolom B</w:t></w:r></w:p></w:tc></w:tr></w:tbl>
</w:body></w:document>
XML;
        $numbering = <<<XML
<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<w:numbering {$w}><w:abstractNum w:abstractNumId="0"><w:lvl w:ilvl="0"><w:numFmt w:val="decimal"/></w:lvl></w:abstractNum><w:num w:numId="1"><w:abstractNumId w:val="0"/></w:num></w:numbering>
XML;
        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="xml" ContentType="application/xml"/><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/></Types>');
        $zip->addFromString('word/document.xml', $xml);
        $zip->addFromString('word/numbering.xml', $numbering);
        $zip->close();
        return $path;
    }

    public function test_docx_conversion_keeps_structure(): void
    {
        $html = DocxToHtml::convert($this->docx());
        $this->assertStringContainsString('<h3>Tujuan</h3>', $html);
        $this->assertStringContainsString('<strong>Penting:</strong> periksa barang &amp; faktur.', $html);
        $this->assertStringContainsString('<ol><li>Langkah satu</li><li>Langkah dua</li></ol>', $html);
        $this->assertStringContainsString('<td>', $html);
    }

    public function test_full_sop_flow(): void
    {
        $storeA = $this->uuid(); $storeB = $this->uuid(); $kasir = $this->uuid(); $other = $this->uuid();
        DB::table('stores_tables')->insert([['id' => $storeA, 'name' => 'Uji Store A'], ['id' => $storeB, 'name' => 'Uji Store B']]);
        DB::table('position_tables')->insert([['id' => $kasir, 'name' => 'Uji Kasir'], ['id' => $other, 'name' => 'Uji Gudang']]);

        $this->employee('hr');
        $this->employee('a1');
        $this->employee('a2');
        $this->employee('emp1', ['store_id' => $storeA, 'position_id' => $kasir]);
        $this->employee('emp2', ['store_id' => $storeB, 'position_id' => $kasir]);
        $this->employee('emp3', ['store_id' => $storeA, 'position_id' => $other]);
        $this->employee('emp4', ['store_id' => $storeA, 'position_id' => $kasir]); // dikecualikan
        $this->employee('emp5', ['store_id' => $storeA, 'position_id' => $kasir, 'status' => 'Resign']);

        $hr = $this->user('hr', ['ManageSop']);
        $a1 = $this->user('a1');
        $a2 = $this->user('a2');
        $emp1 = $this->user('emp1');
        $emp2 = $this->user('emp2', ['ReadSopWeb']);
        $emp3 = $this->user('emp3');

        $scope = ['scope' => ['store' => [$storeA, $storeB], 'position' => [$kasir]], 'exclude' => ['employee' => [$this->ids['emp4']]]];

        // Pratinjau scope: kasir di store A atau B, tanpa emp4 dan karyawan non-aktif
        $this->actingAs($hr)->postJson(route('sop.scope-preview'), $scope)->assertOk()->assertJson(['count' => 2]);
        $this->actingAs($emp1)->postJson(route('sop.scope-preview'), $scope)->assertForbidden();

        // Buat + ajukan
        $res = $this->actingAs($hr)->post(route('sop.store'), $scope + [
            'title' => 'Uji penerimaan barang', 'content_type' => 'editor',
            'body' => '<h3>Langkah</h3><p>Cek <strong>faktur</strong>.</p><script>alert(1)</script>',
            'approvers' => [$this->ids['a1'], $this->ids['a2']], 'requires_ack' => '1', 'ack_due_days' => 5, 'action' => 'submit',
        ]);
        $sop = Sop::where('title', 'Uji penerimaan barang')->firstOrFail();
        $v0 = SopVersion::where('sop_id', $sop->id)->firstOrFail();
        $res->assertRedirect(route('sop.show', [$sop->id, 'versi' => $v0->id]));
        $this->assertSame('pending', $v0->status);
        $this->assertStringNotContainsString('<script', $v0->body);
        $this->assertMatchesRegularExpression('/^SOP-\d{3}$/', $sop->code);
        $this->assertSame(2, $v0->approvals()->count());

        // Bukan gilirannya
        $this->actingAs($a2)->post(route('sop.approve', [$sop->id, $v0->id]), ['signature' => $this->png()])->assertSessionHasErrors('status');
        // Karyawan biasa tidak bisa membuka halaman kelola maupun pembaca sebelum terbit
        $this->actingAs($emp1)->get(route('sop.show', $sop->id))->assertForbidden();
        $this->actingAs($emp1)->get(route('sop.read', $v0->id))->assertForbidden();
        // Approver bisa melihat halaman kelola
        $this->snap('show-turn', $this->actingAs($a1)->get(route('sop.show', $sop->id)))->assertOk()->assertSee('Giliran Anda menyetujui');

        // a1 setuju (tanpa tanda tangan profil: gambar di kanvas), a2 mengembalikan
        $this->actingAs($a1)->post(route('sop.approve', [$sop->id, $v0->id]), ['signature' => $this->png()])->assertSessionHasNoErrors();
        $this->actingAs($a2)->post(route('sop.return', [$sop->id, $v0->id]), ['note' => 'Tambahkan langkah retur'])->assertSessionHasNoErrors();
        $this->assertSame('revision', $v0->refresh()->status);

        // Revisi oleh pembuat lalu ajukan ulang (putaran 2), lalu disetujui semua
        $this->snap('edit', $this->actingAs($hr)->get(route('sop.edit', [$sop->id, $v0->id])))->assertOk()->assertSee('Tambahkan langkah retur');
        $this->actingAs($hr)->put(route('sop.update', [$sop->id, $v0->id]), $scope + [
            'title' => 'Uji penerimaan barang', 'content_type' => 'editor', 'body' => '<p>Cek faktur. Retur bila rusak.</p>',
            'approvers' => [$this->ids['a1'], $this->ids['a2']], 'requires_ack' => '1', 'ack_due_days' => 5, 'action' => 'submit',
        ])->assertSessionHasNoErrors();
        $v0->refresh();
        $this->assertSame(['pending', 2], [$v0->status, $v0->round]);
        $this->actingAs($a1)->post(route('sop.approve', [$sop->id, $v0->id]))->assertSessionHasNoErrors(); // tanda tangan sudah tersimpan di profil
        $this->actingAs($a2)->post(route('sop.approve', [$sop->id, $v0->id]), ['signature' => $this->png()])->assertSessionHasNoErrors();
        $this->assertSame('approved', $v0->refresh()->status);

        // Hanya ManageSop yang menerbitkan
        $this->actingAs($a1)->post(route('sop.publish', [$sop->id, $v0->id]), ['effective_date' => today()->toDateString()])->assertForbidden();
        $this->actingAs($hr)->post(route('sop.publish', [$sop->id, $v0->id]), ['effective_date' => today()->toDateString(), 'requires_ack' => '1', 'ack_due_days' => 5])
            ->assertSessionHasNoErrors();
        $v0->refresh(); $sop->refresh();
        $this->assertSame(['published', 'active', $v0->id], [$v0->status, $sop->status, $sop->current_version_id]);
        $recipients = SopDistribution::where('sop_version_id', $v0->id)->pluck('employee_id')->all();
        $this->assertEqualsCanonicalizing([$this->ids['emp1'], $this->ids['emp2']], $recipients);
        $this->assertNotNull($v0->pdf_path);
        Storage::disk('s3')->assertExists($v0->pdf_path);

        // Web tanpa ReadSopWeb: halaman terbuka tanpa isi (dibaca di aplikasi), tidak dihitung dibuka
        $this->snap('read', $this->actingAs($emp1)->get(route('sop.read', $v0->id)))->assertOk()
            ->assertSee('Baca SOP ini di aplikasi HRX')->assertDontSee('Retur bila rusak', false)
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->assertNull(SopDistribution::where('sop_version_id', $v0->id)->where('employee_id', $this->ids['emp1'])->value('read_at'));
        $this->actingAs($emp1)->post(route('sop.acknowledge', $v0->id), ['agree' => '1'])->assertForbidden();
        $this->actingAs($emp1)->withHeader('X-SOP-Viewer', '1')->get(route('sop.file', $v0->id))->assertForbidden();
        $this->actingAs($emp3)->get(route('sop.read', $v0->id))->assertForbidden();
        $this->actingAs($emp1)->get(route('sop.show', $sop->id))->assertRedirect(route('sop.read', $v0->id));

        // Web dengan ReadSopWeb: isi tampil (tersaring), tercatat dibuka, bisa konfirmasi
        $this->snap('read-web', $this->actingAs($emp2)->get(route('sop.read', $v0->id)))->assertOk()
            ->assertSee('Retur bila rusak', false)->assertDontSee('alert(1)', false);
        $this->assertNotNull(SopDistribution::where('sop_version_id', $v0->id)->where('employee_id', $this->ids['emp2'])->value('read_at'));
        $this->actingAs($emp2)->post(route('sop.acknowledge', $v0->id))->assertSessionHasErrors('agree');
        $this->actingAs($emp2)->post(route('sop.acknowledge', $v0->id), ['agree' => '1'])->assertSessionHasNoErrors();
        $this->assertSame('web', SopDistribution::where('sop_version_id', $v0->id)->where('employee_id', $this->ids['emp2'])->value('acknowledged_via'));

        // Catatan percobaan screenshot dari pembaca web
        $this->actingAs($emp2)->post(route('sop.event', $v0->id), ['type' => 'screenshot_key'])->assertNoContent();
        $this->assertDatabaseHas('activity_log', ['subject_id' => $sop->id, 'event' => 'security_screenshot_key']);

        // Daftar & laporan
        $this->snap('index-mine', $this->actingAs($emp1)->get(route('sop.index')))->assertOk()->assertSee('Uji penerimaan barang');
        $this->snap('read-done', $this->actingAs($emp2)->get(route('sop.read', $v0->id)))->assertOk()->assertSee('Anda mengonfirmasi');
        $this->snap('index-all', $this->actingAs($hr)->get(route('sop.index', ['tab' => 'all'])))->assertOk()->assertSee('1 dari 2 sudah konfirmasi');
        $this->snap('create', $this->actingAs($hr)->get(route('sop.create')))->assertOk();
        $this->snap('show', $this->actingAs($hr)->get(route('sop.show', $sop->id)))->assertOk()->assertSee('Konfirmasi baca');
        $this->snap('distribution', $this->actingAs($hr)->get(route('sop.distribution.index', $v0->id)))->assertOk()->assertSee('Uji Emp2');
        $this->actingAs($emp1)->get(route('sop.distribution.index', $v0->id))->assertForbidden();
        $this->actingAs($hr)->get(route('sop.download', $v0->id))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->actingAs($emp1)->get(route('sop.download', $v0->id))->assertForbidden();

        // Mutasi: emp3 jadi kasir → sinkron menambahkan (auto); emp2 pindah ke gudang → dikeluarkan
        DB::table('employees_tables')->where('id', $this->ids['emp3'])->update(['position_id' => $kasir]);
        DB::table('employees_tables')->where('id', $this->ids['emp2'])->update(['position_id' => $other]);
        $this->artisan('sop:sync-distributions')->assertSuccessful();
        $this->assertSame('auto', SopDistribution::where('sop_version_id', $v0->id)->where('employee_id', $this->ids['emp3'])->value('source'));
        $this->assertNotNull(SopDistribution::where('sop_version_id', $v0->id)->where('employee_id', $this->ids['emp2'])->value('removed_at'));
        $this->actingAs($emp3)->get(route('sop.read', $v0->id))->assertOk();

        // Revisi baru dari Word .docx
        $this->actingAs($hr)->post(route('sop.revise', $sop->id))->assertSessionHasNoErrors();
        $v1 = SopVersion::where('sop_id', $sop->id)->where('revision_no', 1)->firstOrFail();
        $this->assertSame('draft', $v1->status);
        $this->assertSame(4, $v1->scopes()->count()); // 2 lokasi, 1 jabatan, 1 pengecualian
        $file = new UploadedFile($this->docx(), 'SOP penerimaan.docx', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', null, true);
        $this->actingAs($hr)->put(route('sop.update', [$sop->id, $v1->id]), $scope + [
            'title' => 'Uji penerimaan barang', 'content_type' => 'file', 'content_file' => $file,
            'approvers' => [$this->ids['a1']], 'action' => 'submit',
        ])->assertSessionHasErrors('change_summary'); // revisi wajib ringkasan perubahan
        $v1->refresh();
        $this->assertSame('draft', $v1->status);
        $this->assertSame('file', $v1->content_type);
        $this->assertStringContainsString('<strong>Penting:</strong>', $v1->body);
        Storage::disk('s3')->assertExists($v1->file_path);

        // Kategori & nomor otomatis
        $this->actingAs($hr)->post(route('sop.categories.store'), ['name' => 'Uji Operasional', 'prefix' => 'uji'])->assertSessionHasNoErrors();
        $this->actingAs($emp1)->get(route('sop.categories.index'))->assertForbidden();
        $this->snap('categories', $this->actingAs($hr)->get(route('sop.categories.index')))->assertOk();
        $cat = \App\Models\SopCategory::where('prefix', 'UJI')->firstOrFail();
        $this->actingAs($hr)->post(route('sop.store'), ['title' => 'Uji kategori', 'content_type' => 'editor', 'body' => '<p>x</p>', 'sop_category_id' => $cat->id]);
        $this->assertSame('SOP-UJI-001', Sop::where('title', 'Uji kategori')->value('code'));

        // Usulan perubahan dari karyawan, ditinjau HR
        $this->actingAs($emp1)->post(route('sop.changes.store'), ['type' => 'revision', 'sop_id' => $sop->id, 'title' => 'Uji usulan', 'reason' => 'Langkah empat tidak sesuai lapangan'])->assertSessionHasNoErrors();
        $cr = \App\Models\SopChangeRequest::where('title', 'Uji usulan')->firstOrFail();
        $this->actingAs($emp1)->post(route('sop.changes.review', $cr->id), ['decision' => 'accepted'])->assertForbidden();
        $this->actingAs($hr)->post(route('sop.changes.review', $cr->id), ['decision' => 'rejected'])->assertSessionHasErrors('review_note');
        $this->actingAs($hr)->post(route('sop.changes.review', $cr->id), ['decision' => 'accepted'])->assertSessionHasNoErrors();

        // Cabut: penerima tidak lagi bisa membaca
        $this->actingAs($hr)->post(route('sop.obsolete', $sop->id), ['reason' => 'Uji pencabutan SOP'])->assertSessionHasNoErrors();
        $this->assertSame('obsolete', $sop->refresh()->status);
        $this->assertSame('cancelled', $v1->refresh()->status);
        $this->actingAs($emp1)->get(route('sop.read', $v0->id))->assertForbidden();
    }

    /** SOP terbit lewat service, didistribusikan ke satu lokasi (approver: karyawan "a1"). */
    private function publishSop(User $hr, string $store, array $data): \App\Models\SopVersion
    {
        $svc = app(\App\Services\SopService::class);
        $this->actingAs($hr);
        $v = $svc->create($data + ['scopes' => [['scope_type' => 'store', 'scope_id' => $store]], 'approvers' => [$this->ids['a1']], 'requires_ack' => true, 'ack_due_days' => 3], $hr);
        $svc->submit($v->refresh(), $hr);
        $svc->approve($v->refresh(), \App\Models\Employee::findOrFail($this->ids['a1']), $this->png(), null);
        $svc->publish($v->refresh(), $hr, today()->toDateString(), true, 3);
        return $v->refresh();
    }

    private function fakePdf(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('sop.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF");
    }

    public function test_download_permission_web_and_mobile(): void
    {
        $this->withoutMiddleware(\App\Http\Middleware\CheckDeviceBinding::class);
        $store = $this->uuid();
        DB::table('stores_tables')->insert(['id' => $store, 'name' => 'Uji Store Unduh']);
        $this->employee('hr');
        $this->employee('a1');
        $this->employee('reader', ['store_id' => $store, 'employee_pengenal' => 'T778899']);
        $this->employee('plain', ['store_id' => $store]);
        $this->employee('stranger');
        $hr = $this->user('hr', ['ManageSop']);
        $reader = $this->user('reader', ['mobile.attendance', 'DownloadSop']);
        $plain = $this->user('plain', ['mobile.attendance']);
        $stranger = $this->user('stranger', ['mobile.attendance', 'DownloadSop']);

        $v = $this->publishSop($hr, $store, ['title' => 'Uji Unduh editor', 'content_type' => 'editor', 'body' => '<p>Langkah satu.</p>']);
        $vp = $this->publishSop($hr, $store, ['title' => 'Uji Unduh pdf', 'content_type' => 'file', 'content_file' => $this->fakePdf()]);

        // Mobile, punya DownloadSop: tautan bertanda tangan → PDF salinan terkendali
        $this->actingAs($reader, 'sanctum');
        $this->getJson("/api/mobile/sop/{$v->id}")->assertOk()->assertJsonPath('data.can_download', true)->assertJsonPath('data.download_kind', 'copy');
        $link = $this->postJson("/api/mobile/sop/{$v->id}/download")->assertOk()->assertJsonPath('data.kind', 'copy')->json('data');
        $this->assertStringStartsWith('/api/mobile/sop-download/', $link['path']);
        $this->assertStringEndsWith('.pdf', $link['file_name']);
        $res = $this->get($link['path'])->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringContainsString('attachment', $res->headers->get('Content-Disposition'));
        $this->assertDatabaseHas('activity_log', ['subject_id' => $v->sop_id, 'event' => 'downloaded', 'causer_id' => $reader->id]);

        // PDF upload: file aslinya
        $linkPdf = $this->postJson("/api/mobile/sop/{$vp->id}/download")->assertOk()->assertJsonPath('data.kind', 'file')->json('data.path');
        $this->assertStringStartsWith('%PDF-1.4', $this->get($linkPdf)->assertOk()->getContent());

        // Tautan diubah (user lain) atau kedaluwarsa: ditolak
        $this->get(str_replace($reader->id, $stranger->id, $link['path']))->assertForbidden();
        $this->travel(6)->minutes();
        $this->get($link['path'])->assertForbidden();
        $this->travelBack();

        // Tanpa DownloadSop: tombol tidak tampil, tautan ditolak; bukan penerima: 404
        $this->actingAs($plain, 'sanctum');
        $this->getJson("/api/mobile/sop/{$v->id}")->assertOk()->assertJsonPath('data.can_download', false);
        $this->postJson("/api/mobile/sop/{$v->id}/download")->assertForbidden()->assertJsonPath('code', 'DOWNLOAD_FORBIDDEN');
        $this->actingAs($stranger, 'sanctum');
        $this->postJson("/api/mobile/sop/{$v->id}/download")->assertNotFound();

        // Web: penerima + DownloadSop bisa unduh (walau isi dibaca di aplikasi), tanpa permission tidak
        $this->actingAs($reader)->get(route('sop.read', $v->id))->assertOk()->assertSee('Unduh PDF');
        $this->actingAs($reader)->get(route('sop.download', $v->id))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->actingAs($reader)->get(route('sop.download', [$v->id, 'jenis' => 'asli']))->assertForbidden(); // file asli hanya pengelola
        $this->actingAs($reader)->get(route('sop.download', $vp->id))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->actingAs($plain)->get(route('sop.read', $v->id))->assertOk()->assertDontSee('Unduh PDF');
        $this->actingAs($plain)->get(route('sop.download', $v->id))->assertForbidden();
        $this->actingAs($stranger)->get(route('sop.download', $v->id))->assertForbidden();

        // SOP dicabut: tidak bisa diunduh lagi (kecuali pengelola)
        $this->actingAs($hr);
        app(\App\Services\SopService::class)->obsolete($v->sop, $hr, 'Uji pencabutan unduh');
        $this->actingAs($reader)->get(route('sop.download', $v->id))->assertForbidden();
        $this->actingAs($hr)->get(route('sop.download', $v->id))->assertOk();
    }

    public function test_mobile_api(): void
    {
        $this->withoutMiddleware(\App\Http\Middleware\CheckDeviceBinding::class);
        $store = $this->uuid();
        DB::table('stores_tables')->insert(['id' => $store, 'name' => 'Uji Store API']);
        $this->employee('hr');
        $this->employee('a1');
        $this->employee('emp1', ['store_id' => $store]);
        $this->employee('other');
        $hr = $this->user('hr', ['ManageSop']);
        $emp1 = $this->user('emp1', ['mobile.attendance']);
        $other = $this->user('other', ['mobile.attendance']);
        $svc = app(\App\Services\SopService::class);

        // Terbitkan SOP lewat service: satu isi editor, satu PDF upload
        $v = $this->publishSop($hr, $store, ['title' => 'Uji API editor', 'content_type' => 'editor',
            'body' => '<h3>Tujuan</h3><p>Cek <strong>faktur</strong> dulu.</p><ol><li>Satu</li><li>Dua</li></ol><table><tr><th>Kolom</th><td>Isi</td></tr></table><script>x()</script>']);
        $vp = $this->publishSop($hr, $store, ['title' => 'Uji API pdf', 'content_type' => 'file', 'content_file' => $this->fakePdf()]);
        Storage::disk('s3')->put('sop/uji/lampiran/a.png', 'gambar');
        $att = \App\Models\SopAttachment::create(['sop_version_id' => $v->id, 'path' => 'sop/uji/lampiran/a.png', 'original_name' => 'Formulir.png', 'mime' => 'image/png', 'size' => 6]);

        $this->actingAs($emp1, 'sanctum');
        $this->getJson('/api/mobile/sop')->assertOk()
            ->assertJsonPath('data.total', 2)->assertJsonPath('data.counts.open', 2)->assertJsonPath('data.counts.unread', 2)
            ->assertJsonPath('data.items.0.state', 'unread');

        $show = $this->getJson("/api/mobile/sop/{$v->id}")->assertOk()
            ->assertJsonPath('data.code', $v->sop->code)->assertJsonPath('data.content.type', 'blocks')
            ->assertJsonPath('data.attachments.0.kind', 'image')->assertJsonPath('data.approvers.0.name', 'Uji A1')->json('data.content.blocks');
        $this->assertSame(['type' => 'heading', 'level' => 3, 'text' => 'Tujuan'], $show[0]);
        $this->assertSame([['text' => 'Cek '], ['text' => 'faktur', 'bold' => true], ['text' => ' dulu.']], $show[1]['runs']);
        $this->assertSame([true, 1, 'Satu'], [$show[2]['ordered'], $show[2]['number'], $show[2]['runs'][0]['text']]);
        $this->assertSame(2, $show[3]['number']);
        $this->assertSame('table', $show[4]['type']);
        $this->assertTrue($show[4]['rows'][0][0]['header']);
        $this->assertStringNotContainsString('x()', json_encode($show));
        $this->assertNotNull(SopDistribution::where('sop_version_id', $v->id)->where('employee_id', $this->ids['emp1'])->value('read_at'));

        $this->get("/api/mobile/sop/{$v->id}/attachments/{$att->id}")->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->getJson("/api/mobile/sop/{$v->id}/file")->assertNotFound();
        $this->getJson("/api/mobile/sop/{$vp->id}")->assertOk()->assertJsonPath('data.content.type', 'pdf');
        $this->get("/api/mobile/sop/{$vp->id}/file")->assertOk()->assertHeader('Content-Type', 'application/pdf');

        $this->postJson("/api/mobile/sop/{$v->id}/acknowledge", [])->assertStatus(422);
        $this->postJson("/api/mobile/sop/{$v->id}/acknowledge", ['agree' => true])->assertOk()->assertJsonPath('data.state', 'acknowledged');
        $this->assertSame('mobile', SopDistribution::where('sop_version_id', $v->id)->where('employee_id', $this->ids['emp1'])->value('acknowledged_via'));
        $this->getJson('/api/mobile/sop?status=open')->assertOk()->assertJsonPath('data.total', 1);

        $this->postJson("/api/mobile/sop/{$v->id}/event", ['type' => 'screenshot'])->assertOk();
        $this->assertDatabaseHas('activity_log', ['subject_id' => $v->sop_id, 'event' => 'security_mobile_screenshot']);
        $this->postJson("/api/mobile/sop/{$v->id}/change-request", ['type' => 'revision', 'title' => 'Uji', 'reason' => 'Langkah dua kurang jelas'])->assertCreated();

        // Bukan penerima: tidak bisa melihat apa pun
        $this->actingAs($other, 'sanctum');
        $this->getJson('/api/mobile/sop')->assertOk()->assertJsonPath('data.total', 0);
        $this->getJson("/api/mobile/sop/{$v->id}")->assertNotFound();
        $this->get("/api/mobile/sop/{$vp->id}/file")->assertNotFound();
        $this->postJson("/api/mobile/sop/{$v->id}/acknowledge", ['agree' => true])->assertNotFound();

        // SOP dicabut: hilang dari aplikasi
        $this->actingAs($hr);
        $svc->obsolete($v->sop, $hr, 'Uji pencabutan lewat API');
        $this->actingAs($emp1, 'sanctum');
        $this->getJson("/api/mobile/sop/{$v->id}")->assertNotFound();
        $this->getJson('/api/mobile/sop')->assertOk()->assertJsonPath('data.total', 1);
    }
}
