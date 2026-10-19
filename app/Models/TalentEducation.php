<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One row of a talent's riwayat pendidikan. No graduation year means "sedang menempuh" (students only). */
class TalentEducation extends Model
{
    public const MAX = 6;

    protected $table = 'talent_educations';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['graduation_year' => 'integer', 'sort_order' => 'integer'];
    }

    public function talent(): BelongsTo
    {
        return $this->belongsTo(Talent::class);
    }

    /** Vokasi = 1, D3 = 2, D4 = 3, S1 = 4 ... S3 = 6 (config order); unknown levels 0. */
    public static function rankOf(?string $level): int
    {
        $position = array_search($level, array_keys(config('kabelota.education_levels')), true);

        return $position === false ? 0 : $position + 1;
    }

    public function rank(): int
    {
        return self::rankOf($this->level);
    }

    public function title(): string
    {
        return $this->level.' '.$this->major;
    }

    /** "S1 Teknik Sipil, 2021" or "S1 Teknik Sipil (sedang menempuh)". */
    public function label(): string
    {
        return $this->title().($this->graduation_year ? ', '.$this->graduation_year : ' (sedang menempuh)');
    }
}
