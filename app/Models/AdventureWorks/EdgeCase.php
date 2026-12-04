<?php

namespace App\Models\AdventureWorks;

/** Scratch table `lab.EdgeCases` (created by scripts/phase5-setup.sql) for type and transaction tests. */
class EdgeCase extends AdventureWorksModel
{
    public const UPDATED_AT = null;

    protected $table = 'lab.EdgeCases';
    protected $guarded = [];
    public $timestamps = false;

    protected function casts(): array
    {
        return ['dt' => 'datetime', 'dt2' => 'datetime', 'flag' => 'boolean'];
    }
}
