<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One Query Lab run or plan request, kept for the history panel. */
class LabRun extends Model
{
    public const KEEP = 500;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['ok' => 'boolean'];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public static function record(array $attributes): void
    {
        static::create($attributes + ['user_id' => auth()->id()]);
        $cut = static::max('id') - self::KEEP;
        if ($cut > 0) {
            static::where('id', '<=', $cut)->delete();
        }
    }
}
