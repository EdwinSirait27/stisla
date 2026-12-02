<?php

namespace App\Http\Controllers;

use App\Models\Sop;
use App\Models\SopChangeRequest;
use App\Services\SopAccess;
use App\Services\SopService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Usulan perubahan SOP. Semua karyawan bisa mengusulkan SOP baru, atau revisi / pencabutan SOP yang
 * bisa ia baca. Ditinjau (terima / tolak) oleh ManageSop di tab Usulan perubahan.
 */
class SopChangeRequestController extends Controller
{
    public function __construct(private SopService $service)
    {
    }

    public function store(Request $request)
    {
        $user = $request->user();
        abort_if(!$user->employee_id, 403, 'Akun Anda belum terhubung ke data karyawan.');

        $v = $request->validate([
            'type'   => ['required', Rule::in(array_keys(SopChangeRequest::TYPE_LABELS))],
            'sop_id' => ['nullable', 'required_unless:type,new', 'uuid', Rule::exists('sops', 'id')],
            'title'  => 'required|string|max:255',
            'reason' => 'required|string|min:10|max:3000',
        ], [
            'sop_id.required_unless' => 'Pilih SOP yang diusulkan untuk diubah.',
            'title.required'  => 'Tulis judul usulan.',
            'reason.required' => 'Jelaskan alasan atau isi usulannya.',
            'reason.min'      => 'Penjelasan minimal 10 karakter.',
        ]);

        $sop = $v['type'] === 'new' ? null : Sop::findOrFail($v['sop_id']);
        if ($sop) {
            $current = $sop->currentVersion?->setRelation('sop', $sop);
            $readable = $current && (SopAccess::read($current, $user) || SopAccess::recipient($current, $user));
            abort_unless($readable || SopAccess::seeSop($sop, $user), 403);
        }

        $cr = SopChangeRequest::create([
            'sop_id' => $sop?->id, 'type' => $v['type'], 'title' => trim($v['title']), 'reason' => trim($v['reason']),
            'proposed_by' => $user->employee_id, 'status' => 'open',
        ]);
        if ($sop) {
            $this->service->record($sop, 'change_requested', ($user->employee?->employee_name ?? 'Karyawan') . ' mengusulkan ' . mb_strtolower(SopChangeRequest::TYPE_LABELS[$cr->type]) . " SOP {$sop->code}: {$cr->title}");
        }

        return back()->with('success', 'Usulan terkirim ke HR untuk ditinjau.');
    }

    public function review(Request $request, SopChangeRequest $changeRequest)
    {
        abort_unless(SopAccess::manage($request->user()), 403);
        abort_unless($changeRequest->status === 'open', 422, 'Usulan ini sudah ditinjau.');
        $v = $request->validate([
            'decision'    => ['required', Rule::in(['accepted', 'rejected'])],
            'review_note' => 'nullable|required_if:decision,rejected|string|max:1000',
        ], ['review_note.required_if' => 'Tulis alasan penolakan untuk pengusul.']);

        $changeRequest->update([
            'status' => $v['decision'], 'review_note' => $v['review_note'] ?? null,
            'reviewed_by' => $request->user()->id, 'reviewed_at' => now(),
        ]);
        if ($changeRequest->sop) {
            $this->service->record($changeRequest->sop, 'change_reviewed', ($request->user()->employee?->employee_name ?? 'HR') . ' ' . ($v['decision'] === 'accepted' ? 'menerima' : 'menolak') . " usulan \"{$changeRequest->title}\"");
        }

        return back()->with('success', $v['decision'] === 'accepted'
            ? 'Usulan diterima. Buat revisi atau SOP barunya dari halaman SOP.'
            : 'Usulan ditolak.');
    }
}
