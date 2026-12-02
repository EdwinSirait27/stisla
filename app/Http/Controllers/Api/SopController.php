<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\SopAttachment;
use App\Models\SopChangeRequest;
use App\Models\SopDistribution;
use App\Models\SopVersion;
use App\Models\User;
use App\Services\SopAccess;
use App\Services\SopDistributionService;
use App\Services\SopService;
use App\Support\RichTextBlocks;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * SOP untuk aplikasi mobile: karyawan membaca SOP yang didistribusikan kepadanya dan mengonfirmasi
 * sudah membaca. Aplikasi wajib memblokir screenshot & rekam layar di layar SOP
 * (expo-screen-capture preventScreenCaptureAsync).
 *
 * - Hanya versi yang sedang berlaku (published, SOP aktif) dan masih didistribusikan ke karyawan ini.
 * - Isi editor / Word dikirim sebagai blok terstruktur (App\Support\RichTextBlocks), bukan HTML.
 *   Isi PDF upload diambil lewat endpoint file (dengan token), digambar di aplikasi.
 * - Membuka detail mencatat read_at; konfirmasi mencatat acknowledged_at (acknowledged_via = mobile).
 * - Percobaan screenshot / rekam layar yang terdeteksi aplikasi dicatat ke riwayat SOP.
 * - Unduh hanya dengan permission DownloadSop (SopAccess::download): aplikasi meminta tautan bertanda
 *   tangan yang berlaku DOWNLOAD_LINK_MINUTES menit lalu membukanya di browser HP, yang menyimpan file.
 */
class SopController extends Controller
{
    private const PER_PAGE = 20;
    private const DOWNLOAD_LINK_MINUTES = 5;
    private const EVENTS = ['screenshot' => 'mengambil screenshot', 'recording' => 'merekam layar'];

    public function __construct(private SopDistributionService $distribution, private SopService $service)
    {
    }

    private function fail(string $message, string $code, int $status)
    {
        return response()->json(['success' => false, 'message' => $message, 'code' => $code], $status);
    }

    /** Distribusi aktif milik karyawan ini untuk versi yang sedang berlaku. */
    private function mine(Request $request)
    {
        return SopDistribution::query()->active()->where('employee_id', $request->user()->employee_id ?? '-')
            ->whereHas('version', fn($q) => $q->where('status', 'published')->whereHas('sop', fn($s) => $s->where('status', 'active')));
    }

    /** [SopVersion, SopDistribution] atau respons 404. */
    private function find(Request $request, string $versionId)
    {
        $version = SopVersion::with(['sop.category', 'sop.ownerDepartment', 'sop.owner'])->find($versionId);
        $row = $version ? SopAccess::recipient($version, $request->user()) : null;
        if (!$row) {
            return $this->fail('SOP tidak ditemukan, sudah tidak berlaku, atau tidak ditujukan kepada Anda', 'NOT_FOUND', 404);
        }
        return [$version, $row];
    }

    public function index(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'status' => 'nullable|in:open,done,all',
            'page'   => 'nullable|integer|min:1|max:1000',
            'q'      => 'nullable|string|max:100',
        ]);
        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => 'Filter tidak valid', 'errors' => $validator->errors()], 422);
        }

        $status = $request->input('status', 'all');
        $page = (int) $request->input('page', 1);
        $q = trim((string) $request->input('q'));
        $like = '%' . str_replace(['%', '_'], ['\%', '\_'], $q) . '%';

        $query = $this->mine($request)->with(['version.sop.category', 'version.sop.ownerDepartment'])
            ->when($status === 'open', fn($x) => $x->whereNull('acknowledged_at'))
            ->when($status === 'done', fn($x) => $x->whereNotNull('acknowledged_at'))
            ->when($q !== '', fn($x) => $x->whereHas('version.sop', fn($s) => $s->where(fn($w) => $w->where('code', 'like', $like)->orWhere('title', 'like', $like))));
        $total = (clone $query)->count();
        $rows = $query->orderByRaw('acknowledged_at IS NOT NULL')->orderByRaw('due_at IS NULL')->orderBy('due_at')->orderByDesc('distributed_at')
            ->skip(($page - 1) * self::PER_PAGE)->take(self::PER_PAGE + 1)->get();

        return response()->json([
            'success' => true,
            'data' => [
                'items'    => $rows->take(self::PER_PAGE)->map(fn($d) => $this->summary($d->version, $d))->values(),
                'page'     => $page,
                'has_more' => $rows->count() > self::PER_PAGE,
                'total'    => $total,
                'counts'   => [
                    'open'    => $this->mine($request)->whereNull('acknowledged_at')->whereHas('version', fn($v) => $v->where('requires_ack', true))->count(),
                    'overdue' => $this->mine($request)->whereNull('acknowledged_at')->where('due_at', '<', today())->count(),
                    'unread'  => $this->mine($request)->whereNull('read_at')->count(),
                    'total'   => $this->mine($request)->count(),
                ],
            ],
        ]);
    }

    public function show(Request $request, string $id)
    {
        $found = $this->find($request, $id);
        if (!is_array($found)) return $found;
        [$version, $row] = $found;

        $version->load(['attachments', 'approvals.employee:id,employee_name', 'sop.references.relatedSop']);
        $row = $this->distribution->markRead($version, $request->user()->employee) ?? $row;
        $previous = $version->revision_no > 0
            ? SopVersion::where('sop_id', $version->sop_id)->where('revision_no', '<', $version->revision_no)
                ->whereIn('status', ['published', 'superseded'])->orderByDesc('revision_no')->first()
            : null;

        $content = $version->isPdf()
            ? ['type' => 'pdf', 'blocks' => [], 'file_url' => route('mobile.sop.file', $version->id), 'file_size' => $version->file_size, 'note' => null]
            : ['type' => 'blocks', 'blocks' => RichTextBlocks::convert($version->body), 'file_url' => null, 'file_size' => null,
               'note' => $version->content_type === 'file' ? 'Dikonversi dari file Word. Gambar dan tata letak khusus tidak ikut tampil.' : null];

        return response()->json([
            'success' => true,
            'data' => $this->summary($version, $row) + [
                // Tombol unduh hanya tampil kalau true; server tetap memeriksa ulang saat unduh
                'can_download'      => SopAccess::download($version, $request->user()),
                // file = PDF upload apa adanya; copy = PDF salinan terkendali bernama pengunduh
                'download_kind'     => $version->isPdf() ? 'file' : 'copy',
                'change_summary'    => $version->revision_no > 0 ? ($version->change_summary ?: null) : null,
                'previous_revision' => $previous?->revision_label,
                'content'           => $content,
                'attachments'       => $version->attachments->map(fn(SopAttachment $a) => [
                    'id'   => $a->id,
                    'name' => $a->title ?: $a->original_name,
                    'kind' => $a->isImage() ? 'image' : 'pdf',
                    'mime' => $a->mime,
                    'size' => $a->size,
                    'url'  => route('mobile.sop.attachment', [$version->id, $a->id]),
                ])->values(),
                'approvers'         => $version->approvals->where('round', $version->round)->where('status', 'approved')->sortBy('sequence')
                    ->map(fn($s) => ['name' => $s->employee?->employee_name, 'approved_at' => $s->acted_at?->toIso8601String()])->values(),
                'references'        => $version->sop->references->map(function ($r) use ($request) {
                    $related = $r->relatedSop;
                    $readable = $related && $related->status === 'active' && $related->current_version_id
                        && SopDistribution::where('sop_version_id', $related->current_version_id)->where('employee_id', $request->user()->employee_id)->whereNull('removed_at')->exists();
                    return [
                        'title'      => $related ? "{$related->code} {$related->title}" : $r->external_title,
                        'version_id' => $readable ? $related->current_version_id : null, // bisa dibuka di aplikasi
                        'url'        => $related ? null : $r->external_url,
                    ];
                })->values(),
            ],
        ]);
    }

    /** Isi PDF upload (hanya untuk penerima). */
    public function file(Request $request, string $id)
    {
        $found = $this->find($request, $id);
        if (!is_array($found)) return $found;
        [$version] = $found;
        if (!$version->isPdf() || !$version->file_path || !Storage::disk('s3')->exists($version->file_path)) {
            return $this->fail('File SOP tidak ditemukan', 'NOT_FOUND', 404);
        }

        return $this->stream($version->file_path, 'application/pdf');
    }

    public function attachment(Request $request, string $id, string $attachmentId)
    {
        $found = $this->find($request, $id);
        if (!is_array($found)) return $found;
        [$version] = $found;
        $att = SopAttachment::where('sop_version_id', $version->id)->find($attachmentId);
        if (!$att || !Storage::disk('s3')->exists($att->path)) {
            return $this->fail('Lampiran tidak ditemukan', 'NOT_FOUND', 404);
        }

        return $this->stream($att->path, $att->mime ?: 'application/octet-stream');
    }

    public function acknowledge(Request $request, string $id)
    {
        $found = $this->find($request, $id);
        if (!is_array($found)) return $found;
        [$version, $row] = $found;

        $validator = Validator::make($request->all(), ['agree' => 'accepted'], [
            'agree.accepted' => 'Centang pernyataan bahwa Anda sudah membaca dan memahami SOP ini.',
        ]);
        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => $validator->errors()->first(), 'errors' => $validator->errors()], 422);
        }
        if (!$row->acknowledged_at) {
            $row->update(['read_at' => $row->read_at ?? now(), 'acknowledged_at' => now(), 'acknowledged_via' => 'mobile']);
        }

        return response()->json([
            'success' => true,
            'message' => 'Terima kasih. Konfirmasi Anda tercatat.',
            'data' => $this->summary($version, $row->refresh()),
        ]);
    }

    /**
     * Tautan unduh sekali pakai (bertanda tangan, berlaku beberapa menit) untuk dibuka di browser HP.
     * Path relatif: aplikasi menggabungkannya dengan alamat server yang ditanam di aplikasi.
     */
    public function downloadLink(Request $request, string $id)
    {
        $found = $this->find($request, $id);
        if (!is_array($found)) return $found;
        [$version] = $found;
        if (!SopAccess::download($version, $request->user())) {
            return $this->fail('Anda tidak punya izin mengunduh SOP ini. Hubungi HR kalau perlu salinannya.', 'DOWNLOAD_FORBIDDEN', 403);
        }

        $expires = now()->addMinutes(self::DOWNLOAD_LINK_MINUTES);

        return response()->json([
            'success' => true,
            'data' => [
                'path'       => URL::temporarySignedRoute('mobile.sop.download-file', $expires, ['id' => $version->id, 'user' => $request->user()->id], false),
                'file_name'  => SopService::downloadName($version) . '.pdf',
                'kind'       => $version->isPdf() ? 'file' : 'copy',
                'expires_at' => $expires->toIso8601String(),
            ],
        ]);
    }

    /**
     * File unduhan dari tautan bertanda tangan (dibuka browser HP, tanpa token). Syarat akses aplikasi
     * (EnsureMobileAccess), penerima, dan DownloadSop diperiksa ulang saat file diminta.
     */
    public function downloadFile(Request $request, string $id, string $userId)
    {
        $message = fn(string $text, int $status) => response($text, $status)
            ->header('Content-Type', 'text/plain; charset=UTF-8')->header('Cache-Control', 'no-store');

        if (!$request->hasValidRelativeSignature()) {
            return $message('Tautan unduhan sudah kedaluwarsa. Buka SOP di aplikasi HRX lalu ketuk Unduh PDF lagi.', 403);
        }
        $user = User::find($userId);
        $employee = $user?->employee()->first();
        if (!$user || !$employee || $employee->status !== 'Active' || !$user->hasPermissionTo('mobile.attendance', 'web')) {
            return $message('Akun Anda tidak punya akses aplikasi HRX. Hubungi HR.', 403);
        }
        $version = SopVersion::with('sop')->find($id);
        if (!$version || !SopAccess::recipient($version, $user)) {
            return $message('SOP tidak ditemukan, sudah tidak berlaku, atau tidak ditujukan kepada Anda.', 404);
        }
        if (!SopAccess::download($version, $user)) {
            return $message('Anda tidak punya izin mengunduh SOP ini. Hubungi HR kalau perlu salinannya.', 403);
        }

        return $this->service->downloadFor($version, $user, 'mobile');
    }

    /** Percobaan screenshot / rekam layar yang terdeteksi aplikasi. */
    public function event(Request $request, string $id)
    {
        $found = $this->find($request, $id);
        if (!is_array($found)) return $found;
        [$version] = $found;

        $validator = Validator::make($request->all(), ['type' => ['required', Rule::in(array_keys(self::EVENTS))]]);
        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => 'Jenis kejadian tidak dikenal', 'errors' => $validator->errors()], 422);
        }
        $type = $request->input('type');
        $name = $request->user()->employee?->employee_name ?? 'Karyawan';
        $this->service->record($version->sop, 'security_mobile_' . $type,
            "{$name} " . self::EVENTS[$type] . " di aplikasi saat membuka SOP {$version->sop->code} {$version->revision_label}",
            ['version' => $version->revision_label, 'channel' => 'mobile', 'ip' => $request->ip()]);

        return response()->json(['success' => true]);
    }

    /** Usulan revisi / pencabutan dari karyawan, ditinjau HR di web. */
    public function proposeChange(Request $request, string $id)
    {
        $found = $this->find($request, $id);
        if (!is_array($found)) return $found;
        [$version] = $found;

        $validator = Validator::make($request->all(), [
            'type'   => ['required', Rule::in(['revision', 'obsolete'])],
            'title'  => 'required|string|max:255',
            'reason' => 'required|string|min:10|max:3000',
        ], [
            'title.required'  => 'Tulis judul usulan.',
            'reason.required' => 'Jelaskan alasan usulan.',
            'reason.min'      => 'Penjelasan minimal 10 karakter.',
        ]);
        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => $validator->errors()->first(), 'errors' => $validator->errors()], 422);
        }

        $cr = SopChangeRequest::create([
            'sop_id' => $version->sop_id, 'type' => $request->input('type'), 'title' => trim($request->input('title')),
            'reason' => trim($request->input('reason')), 'proposed_by' => $request->user()->employee_id, 'status' => 'open',
        ]);
        $this->service->record($version->sop, 'change_requested', ($request->user()->employee?->employee_name ?? 'Karyawan') . ' mengusulkan '
            . mb_strtolower(SopChangeRequest::TYPE_LABELS[$cr->type]) . " SOP {$version->sop->code} lewat aplikasi: {$cr->title}");

        return response()->json(['success' => true, 'message' => 'Usulan terkirim ke HR untuk ditinjau.'], 201);
    }

    // ── Pembantu ─────────────────────────────────────────────────────────

    private function summary(SopVersion $version, SopDistribution $row): array
    {
        $sop = $version->sop;
        $label = fn($d) => $d ? Carbon::parse($d)->locale('id')->translatedFormat('d F Y') : null;

        return [
            'id'               => $version->id, // dipakai untuk membuka detail, file, dan konfirmasi
            'sop_id'           => $sop->id,
            'code'             => $sop->code,
            'title'            => $sop->title,
            'revision'         => $version->revision_label,
            'category'         => $sop->category?->name,
            'owner_department' => $sop->ownerDepartment?->department_name,
            'owner'            => $sop->owner?->employee_name,
            'effective_date'   => $version->effective_date?->toDateString(),
            'effective_label'  => $label($version->effective_date),
            'distributed_at'   => $row->distributed_at?->toIso8601String(),
            'requires_ack'     => (bool) $version->requires_ack,
            'due_date'         => $row->due_at?->toDateString(),
            'due_label'        => $label($row->due_at),
            'read_at'          => $row->read_at?->toIso8601String(),
            'acknowledged_at'  => $row->acknowledged_at?->toIso8601String(),
            'acknowledged_label' => $row->acknowledged_at?->timezone(config('app.timezone'))->locale('id')->translatedFormat('d F Y, H:i'),
            // acknowledged | overdue | read | unread
            'state'            => $row->state,
            'state_label'      => SopDistribution::STATE_LABELS[$row->state] ?? $row->state,
            'is_new'           => !$row->read_at,
            'content_type'     => $version->isPdf() ? 'pdf' : 'blocks',
        ];
    }

    private function stream(string $path, string $mime)
    {
        return response(Storage::disk('s3')->get($path))
            ->header('Content-Type', $mime)
            ->header('Content-Disposition', 'inline')
            ->header('X-Content-Type-Options', 'nosniff')
            ->header('Cache-Control', 'no-store, private');
    }
}
