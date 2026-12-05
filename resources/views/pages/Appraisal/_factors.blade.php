{{--
    Tabel faktor appraisal. $editable = penilai sedang mengisi (radio nilai 1-5, name="scores[id]").
    Variabel: $appraisal (dengan scores), $editable, $grades
--}}
@php
    $levelHeads = ['Melampaui harapan', 'Sangat bagus', 'Bagus', 'Perlu perbaikan', 'Sangat perlu perbaikan'];
    $includeSpv = (bool) old('include_supervisor', $appraisal->include_supervisor);
    $rows = $editable ? $appraisal->scores : $appraisal->ratedScores();
    $prevCategory = null;
@endphp
<div class="ap-table-wrap">
    <table class="ap-table" id="ap-factors">
        <thead>
            <tr>
                <th class="ap-num" scope="col">#</th>
                <th scope="col">Faktor</th>
                @foreach ($levelHeads as $i => $h)
                    <th scope="col" class="ap-level">{{ $h }}<small>{{ $i + 1 }}</small></th>
                @endforeach
                <th scope="col" class="ap-score">Peringkat</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($rows as $n => $s)
                @if ($s->category_name !== $prevCategory)
                    @php $prevCategory = $s->category_name; @endphp
                    <tr class="ap-cat {{ $s->supervisor_only ? 'is-spv' : '' }}" @if ($s->supervisor_only) data-spv @endif>
                        <td colspan="8">{{ $s->category_name }}</td>
                    </tr>
                @endif
                @php $picked = (int) old("scores.{$s->id}", $s->score); @endphp
                <tr class="{{ $editable && $s->supervisor_only && !$includeSpv ? 'is-skip' : '' }}" @if ($s->supervisor_only) data-spv @endif data-weight="{{ $s->weight }}">
                    <td class="ap-num">{{ $n + 1 }}</td>
                    <td class="ap-factor"><strong>{{ $s->factor_name }}</strong>@if ($s->description)<span>{{ $s->description }}</span>@endif</td>
                    @foreach ($s->levels as $i => $text)
                        @if ($editable)
                            <td class="ap-level">
                                <label>
                                    <input type="radio" name="scores[{{ $s->id }}]" value="{{ $i + 1 }}" @checked($picked === $i + 1) @disabled($s->supervisor_only && !$includeSpv)
                                        aria-label="{{ $s->factor_name }}: nilai {{ $i + 1 }}, {{ $text }}">
                                    <span>{{ $text }}</span>
                                </label>
                            </td>
                        @else
                            <td class="ap-level {{ $picked === $i + 1 ? 'is-picked' : '' }}"><span class="ap-level-text">{{ $text }}</span></td>
                        @endif
                    @endforeach
                    <td class="ap-score" data-score-cell>{{ $picked ? number_format($picked, 2) : '-' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
<div class="ap-total">
    <span>Kinerja keseluruhan</span>
    <strong id="ap-overall">{{ $appraisal->overall_score ? number_format($appraisal->overall_score, 2) : '-' }}</strong>
    <ul class="ap-grades" id="ap-grades">
        @foreach ($grades as $g)
            <li data-max="{{ $g->max_score }}" class="{{ $appraisal->overall_grade === $g->label ? 'is-on' : '' }}">{{ $g->label }} (&le; {{ number_format($g->max_score, 2) }})</li>
        @endforeach
    </ul>
</div>
