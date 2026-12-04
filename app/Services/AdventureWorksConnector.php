<?php

namespace App\Services;

use Lab\SqlsrvConnector\Connector;

/** The lab connector: all behaviour lives in the lab/sqlsrv-connector package; this only names the default connection. */
class AdventureWorksConnector extends Connector
{
    public const CONNECTION = 'adventureworks';

    protected function defaultConnection(): string
    {
        return self::CONNECTION;
    }
}
