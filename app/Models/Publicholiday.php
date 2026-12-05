<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Ramsey\Uuid\Uuid;
class PublicHoliday extends Model
{
    /** Lokasi yang PH hari Minggu-nya hangus: diatur di PH Setting (awalnya Head Office, Holding, Distribution Center). */
    public static function sundayVoidStoreIds(): array
    {
        return PhSetting::sundayVoidStoreIds();
    }

    /**
     * PH yang berlaku bagi karyawan dalam rentang: [tanggal => keterangan].
     * DW tidak mendapat PH, tipe PH mengikuti agama, dan PH Minggu store statis hangus.
     */
    public static function datesForEmployee(?Employee $employee, string $startDate, string $endDate): array
    {
        if (!$employee || !PhSetting::eligible($employee->status_employee)) {
            return [];
        }

        $types = $employee->religion === 'Hindu' ? ['Hindu', 'All'] : ['Non Hindu', 'All'];
        $isStaticStore = PhSetting::voidsSunday($employee->primaryStore()->value('stores_tables.id'));

        $dates = [];
        foreach (self::whereBetween('date', [$startDate, $endDate])->whereIn('type', $types)->get() as $ph) {
            if ($isStaticStore && $ph->date->isSunday()) {
                continue;
            }
            $dates[$ph->date->toDateString()] ??= $ph->remark;
        }

        return $dates;
    }

    protected $table = 'ph';
    protected $keyType = 'string';
    public $incrementing = false;
    protected $fillable = [
        'type',
        'date',
        'remark',
    ];

    protected $casts = [
        'date' => 'date',
    ];
        protected static function boot()
    {
        parent::boot();
        static::creating(function ($model) {
            if (!$model->getKey()) {
                $model->{$model->getKeyName()} = Uuid::uuid7()->toString();
            }
        });
    }
}