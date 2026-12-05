<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\OvertimeRate;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Rate lembur Cash: per company dengan pengecualian per karyawan, dan tanggal berlaku.
 *
 * Rate untuk satu lembur = baris dengan effective_from terbaru yang <= tanggal lembur,
 * dari pengecualian karyawan dulu; kalau karyawan tidak punya pengecualian yang berlaku, dari company-nya.
 *
 * Nominal per lembur (satu lembur per hari), rate x jumlah (jam per tingkat x pengalinya):
 * - hari kerja, flat   : semua jam x 1
 * - hari kerja, tiered : first_hours pertama x first_multiplier, sisanya x next_multiplier
 * - hari libur (roster Off / Public Holiday, kalau holiday_method tiered dan jenis harinya dicentang):
 *   holiday_first_hours x holiday_first_multiplier, holiday_second_hours berikutnya x holiday_second_multiplier,
 *   sisanya x holiday_next_multiplier. Tanpa roster di tanggal itu dianggap hari kerja.
 */
class OvertimeRateService
{
    /** @var array<string, Collection> baris rate per karyawan (dimuat sekali per instance) */
    private array $rows = [];

    private function rowsFor(Employee $employee): Collection
    {
        return $this->rows[$employee->id] ??= OvertimeRate::query()
            ->where('employee_id', $employee->id)
            ->when($employee->company_id, fn($q) => $q->orWhere('company_id', $employee->company_id))
            ->orderByDesc('effective_from')
            ->get();
    }

    /** Rate yang berlaku untuk karyawan pada tanggal itu, atau null kalau belum ada. */
    public function rateFor(Employee $employee, $date): ?OvertimeRate
    {
        $day = Carbon::parse($date)->toDateString();
        $valid = $this->rowsFor($employee)->filter(fn(OvertimeRate $r) => $r->effective_from->toDateString() <= $day);

        return $valid->firstWhere('employee_id', $employee->id)
            ?? $valid->first(fn(OvertimeRate $r) => $r->company_id === $employee->company_id && !$r->employee_id);
    }

    /** Apakah lembur di hari dengan roster day_type ini memakai pengali hari libur. */
    public static function isHoliday(OvertimeRate $rate, ?string $dayType): bool
    {
        return $dayType !== null && in_array($dayType, $rate->holidayDayTypes(), true);
    }

    /** Tingkat [jam, pengali]; jam null = sisa jam. */
    public static function tiers(OvertimeRate $rate, bool $holiday = false): array
    {
        if ($holiday) {
            return [
                [$rate->holiday_first_hours, $rate->holiday_first_multiplier],
                [$rate->holiday_second_hours, $rate->holiday_second_multiplier],
                [null, $rate->holiday_next_multiplier],
            ];
        }
        return $rate->method === 'tiered'
            ? [[$rate->first_hours, $rate->first_multiplier], [null, $rate->next_multiplier]]
            : [[null, 1.0]];
    }

    /** Nominal satu lembur dengan rate ini; $dayType = roster day_type tanggal lembur (null = hari kerja). */
    public static function amount(OvertimeRate $rate, float $hours, ?string $dayType = null): float
    {
        if ($hours <= 0) return 0.0;
        $left = $hours;
        $units = 0.0;
        foreach (self::tiers($rate, self::isHoliday($rate, $dayType)) as [$size, $mult]) {
            $take = $size === null ? $left : min($left, max((float) $size, 0));
            $units += $take * $mult;
            $left -= $take;
            if ($left <= 0) break;
        }

        return round($rate->rate_per_hour * $units, 2);
    }

    /**
     * Hitung lembur Cash satu karyawan.
     * @return array{amount: float, paid: Collection, hours: float, unpaid_hours: float, lines: array}
     *   paid = lembur yang punya rate (ikut dibayar & ditandai paid); lembur tanpa rate tidak ikut.
     */
    public function calculate(Employee $employee, Collection $submissions): array
    {
        $amount = 0.0;
        $hours = 0.0;
        $unpaid = 0.0;
        $paid = collect();
        $lines = [];

        // Jenis hari dari roster (Off / Public Holiday → pengali hari libur kalau rate-nya mengatur)
        $dates = $submissions->map(fn($s) => Carbon::parse($s->date)->toDateString())->unique()->values();
        $dayTypes = $dates->isEmpty() ? collect() : DB::table('roster')->where('employee_id', $employee->id)
            ->whereIn('date', $dates->all())->pluck('day_type', 'date')
            ->mapWithKeys(fn($type, $date) => [Carbon::parse($date)->toDateString() => $type]);

        foreach ($submissions as $s) {
            $h = (float) $s->total_hours;
            $day = Carbon::parse($s->date)->toDateString();
            $rate = $this->rateFor($employee, $day);
            if (!$rate) {
                $unpaid += $h;
                continue;
            }
            $dayType = $dayTypes[$day] ?? null;
            $value = self::amount($rate, $h, $dayType);
            $amount += $value;
            $hours += $h;
            $paid->push($s);
            $lines[] = "{$day} " . ($dayType ?? 'tanpa roster') . " {$h} jam = {$value}" . (self::isHoliday($rate, $dayType) ? ' (pengali hari libur)' : '');
        }

        return ['amount' => round($amount, 2), 'paid' => $paid, 'hours' => $hours, 'unpaid_hours' => $unpaid, 'lines' => $lines];
    }

    /** "Rp10.000/jam" atau "Rp10.000/jam, 1 jam pertama 1,5x, berikutnya 2x". */
    public static function describe(OvertimeRate $rate): string
    {
        $n = fn($v) => rtrim(rtrim(number_format((float) $v, 2, ',', '.'), '0'), ',');
        $text = 'Rp' . number_format($rate->rate_per_hour, 0, ',', '.') . '/jam';
        if ($rate->method === 'tiered') {
            $text .= ", {$n($rate->first_hours)} jam pertama {$n($rate->first_multiplier)}x, berikutnya {$n($rate->next_multiplier)}x";
        }
        if ($types = $rate->holidayDayTypes()) {
            $second = (float) $rate->holiday_second_hours;
            $text .= '; hari libur (' . implode(', ', $types) . "): {$n($rate->holiday_first_hours)} jam pertama {$n($rate->holiday_first_multiplier)}x"
                . ($second > 0 ? ", {$n($second)} jam berikutnya {$n($rate->holiday_second_multiplier)}x" : '')
                . ", sisanya {$n($rate->holiday_next_multiplier)}x";
        }
        return $text;
    }

    /** Nilai yang dicatat di activity log. */
    public static function snapshot(OvertimeRate $rate): array
    {
        return [
            'berlaku_mulai' => $rate->effective_from?->toDateString(),
            'rate_per_jam'  => $rate->rate_per_hour,
            'metode'        => $rate->method,
            'jam_pertama'   => $rate->method === 'tiered' ? $rate->first_hours : null,
            'pengali_awal'  => $rate->method === 'tiered' ? $rate->first_multiplier : null,
            'pengali_lanjut' => $rate->method === 'tiered' ? $rate->next_multiplier : null,
            'hari_libur'    => $rate->holiday_method === 'tiered' ? implode(', ', $rate->holidayDayTypes()) ?: 'tidak ada jenis hari' : 'sama dengan hari kerja',
            'libur_tingkat' => $rate->holiday_method === 'tiered'
                ? "{$rate->holiday_first_hours} jam x{$rate->holiday_first_multiplier}, {$rate->holiday_second_hours} jam x{$rate->holiday_second_multiplier}, sisa x{$rate->holiday_next_multiplier}"
                : null,
            'catatan'       => $rate->note,
        ];
    }
}
