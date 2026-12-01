<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\MobileAppSetting;
use Illuminate\Http\Request;

/**
 * Pengaturan dari HR yang dipakai aplikasi mobile (halaman web Mobile App Setting).
 * Aplikasi menyimpan hasilnya, jadi kalau server tidak bisa dihubungi aturan terakhir tetap berlaku.
 */
class AppSettingController extends Controller
{
    public function show(Request $request)
    {
        $lock = MobileAppSetting::current()->appLockFor($request->user()->employee_id);

        return response()->json([
            'success' => true,
            'data'    => [
                'app_lock' => [
                    'required'      => $lock['required'],
                    'grace_seconds' => $lock['grace_seconds'],
                ],
            ],
        ]);
    }
}
