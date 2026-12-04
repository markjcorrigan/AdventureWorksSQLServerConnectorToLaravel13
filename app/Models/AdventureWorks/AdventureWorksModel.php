<?php

namespace App\Models\AdventureWorks;

use Illuminate\Database\Eloquent\Model;

/**
 * Base for all tables in the AdventureWorksLT database (SalesLT schema).
 * ModifiedDate doubles as updated_at; there is no created_at column.
 */
abstract class AdventureWorksModel extends Model
{
    public const CREATED_AT = null;
    public const UPDATED_AT = 'ModifiedDate';

    protected $connection = 'adventureworks';
}
