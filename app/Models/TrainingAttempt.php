<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Satu pengerjaan kuis. answers: [{q: question_id, chosen: index|null, correct: bool}]. */
class TrainingAttempt extends Model
{
    use HasUuids;

    protected $table = 'training_attempts';
    protected $fillable = ['training_assignment_id', 'revision_no', 'score', 'correct', 'total', 'passed', 'answers', 'via'];
    protected $casts = ['answers' => 'array', 'passed' => 'boolean', 'score' => 'integer', 'correct' => 'integer', 'total' => 'integer', 'revision_no' => 'integer'];

    public function assignment() { return $this->belongsTo(TrainingAssignment::class, 'training_assignment_id'); }
}
