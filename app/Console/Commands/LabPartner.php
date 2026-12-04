<?php

namespace App\Console\Commands;

use App\Lab\Scenarios;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Second session for the Query Lab deadlock demo. Not meant to be run by hand. */
class LabPartner extends Command
{
    protected $signature = 'lab:partner {flag : file to create once row 2 is locked}';
    protected $description = 'Query Lab helper: locks row 2, then asks for row 1 (the other half of a deadlock)';

    public function handle(): int
    {
        $db = DB::connection(Scenarios::CONN);
        try {
            Scenarios::sessionSet($db, 'SET LOCK_TIMEOUT 15000');
            $db->beginTransaction();
            $db->update('UPDATE lab.DeadlockDemo SET v = v + 100 WHERE id = 2');
            file_put_contents($this->argument('flag'), '1');
            $db->update('UPDATE lab.DeadlockDemo SET v = v + 100 WHERE id = 1'); // blocks until A is the victim
            $db->commit();

            return self::SUCCESS;
        } catch (Throwable $e) {
            try {
                $db->rollBack();
            } catch (Throwable) {
            }
            $this->error($e->getMessage());

            return self::FAILURE;
        }
    }
}
