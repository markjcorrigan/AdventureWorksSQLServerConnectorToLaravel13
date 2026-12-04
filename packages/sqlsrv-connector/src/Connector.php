<?php

namespace Lab\SqlsrvConnector;

use Closure;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use PDO;
use Throwable;

/**
 * Wrapper around one Laravel SQL Server connection: retry on dropped connections, health check,
 * stored-procedure helpers. Subclass and override defaultConnection() to bind a default name.
 */
class Connector
{
    /** Message fragments that mean "the connection broke", not "the query is wrong". */
    private const TRANSIENT = [
        'Communication link failure',
        'TCP Provider',
        'Named Pipes Provider',
        'transport-level error',
        'connection is no longer usable',
        'Login timeout expired',
        'Connection timeout',
        'Query timeout expired',
        'server has gone away',
        'Error while sending',
        'Error while reading',
        'is forcibly closed',
        'was forcibly closed',
        'severe error occurred on the current command',
    ];

    public function __construct(protected ?string $name = null)
    {
        $this->name ??= $this->defaultConnection();
    }

    protected function defaultConnection(): string
    {
        return (string) config('sqlsrv-connector.connection', 'sqlsrv');
    }

    public function name(): string
    {
        return $this->name;
    }

    public function connection(): Connection
    {
        return DB::connection($this->name);
    }

    /** Same connector class on another named connection. */
    public function on(string $connectionName): static
    {
        return new static($connectionName);
    }

    public function isTransient(Throwable $e): bool
    {
        $text = $e->getMessage();
        foreach (self::TRANSIENT as $needle) {
            if (stripos($text, $needle) !== false) {
                return true;
            }
        }

        return false;
    }

    /**
     * Run $work, retrying when the connection (not the SQL) failed. Never retries inside an open
     * transaction: that transaction is already lost and replaying half of it would be wrong.
     *
     * @param  Closure(Connection): mixed  $work
     * @param  int|null  $attempts  total tries including the first (default from config)
     * @param  int|null  $baseDelayMs  wait before retry n is base * 2^(n-1) (default from config)
     * @param  int|null  $tries  out: attempts used
     */
    public function run(Closure $work, ?int $attempts = null, ?int $baseDelayMs = null, ?int &$tries = null): mixed
    {
        $attempts ??= (int) config('sqlsrv-connector.retry.attempts', 3);
        $baseDelayMs ??= (int) config('sqlsrv-connector.retry.base_delay_ms', 200);
        $tries = 0;
        while (true) {
            $tries++;
            $conn = $this->connection();
            try {
                return $work($conn);
            } catch (Throwable $e) {
                $retryable = $this->isTransient($e) && $conn->transactionLevel() === 0 && $tries < $attempts;
                if (! $retryable) {
                    throw $e;
                }
                $conn->disconnect();
                usleep($baseDelayMs * 1000 * (2 ** ($tries - 1)));
            }
        }
    }

    /** @return array{ok: bool, ms: float|null, database: string|null, version: string|null, error: string|null} */
    public function health(): array
    {
        $start = microtime(true);
        try {
            $row = $this->connection()->selectOne('SELECT DB_NAME() AS db, CAST(SERVERPROPERTY(\'ProductVersion\') AS nvarchar(50)) AS v');

            return ['ok' => true, 'ms' => round((microtime(true) - $start) * 1000, 1), 'database' => $row->db, 'version' => $row->v, 'error' => null];
        } catch (Throwable $e) {
            return ['ok' => false, 'ms' => null, 'database' => null, 'version' => null, 'error' => $e->getMessage()];
        }
    }

    // ---- stored procedures -------------------------------------------------

    /** First result set of EXEC proc ?, ?, ... (positional parameters). */
    public function procedure(string $name, array $params = []): array
    {
        $this->assertProcName($name);
        $marks = implode(', ', array_fill(0, count($params), '?'));

        return $this->connection()->select(trim("EXEC {$name} {$marks}"), array_values($params));
    }

    /** All result sets, as arrays of associative rows. */
    public function procedureSets(string $name, array $params = []): array
    {
        $this->assertProcName($name);
        $marks = implode(', ', array_fill(0, count($params), '?'));
        $stmt = $this->connection()->getPdo()->prepare(trim("EXEC {$name} {$marks}"));
        $stmt->execute(array_values($params));
        $sets = [];
        do {
            if ($stmt->columnCount() > 0) {
                $sets[] = $stmt->fetchAll(PDO::FETCH_ASSOC);
            }
        } while ($stmt->nextRowset());

        return $sets;
    }

    /** Procedure with one int OUTPUT parameter (last) and a RETURN code. @return array{return: int, output: int|null} */
    public function procedureWithOutput(string $name, array $inputs): array
    {
        $this->assertProcName($name);
        $marks = implode(', ', array_fill(0, count($inputs), '?'));
        $sql = "DECLARE @out int, @rc int; EXEC @rc = {$name} {$marks}".($marks ? ', ' : '').'@out OUTPUT; SELECT @rc AS rc, @out AS out;';
        $row = $this->connection()->selectOne($sql, array_values($inputs));

        return ['return' => (int) $row->rc, 'output' => $row->out === null ? null : (int) $row->out];
    }

    private function assertProcName(string $name): void
    {
        if (! preg_match('/^[A-Za-z_][A-Za-z0-9_]*(\.[A-Za-z_][A-Za-z0-9_]*){0,2}$/', $name)) {
            throw new InvalidArgumentException("Invalid procedure name: {$name}");
        }
    }
}
