<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Soal kuis pilihan ganda: options = daftar pilihan, correct_index = posisi jawaban benar (dari 0). */
class TrainingQuestion extends Model
{
    use HasUuids;

    protected $table = 'training_questions';
    protected $fillable = ['training_id', 'question', 'options', 'correct_index', 'explanation', 'sort_order'];
    protected $casts = ['options' => 'array', 'correct_index' => 'integer', 'sort_order' => 'integer'];

    public const MIN_OPTIONS = 2;
    public const MAX_OPTIONS = 6;

    public function training() { return $this->belongsTo(Training::class); }
}
