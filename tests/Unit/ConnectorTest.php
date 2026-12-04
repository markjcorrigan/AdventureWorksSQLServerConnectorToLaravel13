<?php

namespace Tests\Unit;

use App\Services\AdventureWorksConnector;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class ConnectorTest extends TestCase
{
    public static function transientMessages(): array
    {
        return [
            'link failure' => ['SQLSTATE[08S01]: Communication link failure', true],
            'tcp refused' => ['SQLSTATE[08001]: TCP Provider: No connection could be made', true],
            'forcibly closed' => ['TCP Provider: An existing connection was forcibly closed by the remote host.', true],
            'login timeout' => ['Login timeout expired', true],
            'login failed' => ["Login failed for user 'laravel_user'.", false],
            'bad table' => ["Invalid object name 'SalesLT.NoSuchTable'.", false],
            'permission' => ['The INSERT permission was denied on the object', false],
            'truncation' => ['String or binary data would be truncated', false],
        ];
    }

    #[Test]
    #[DataProvider('transientMessages')]
    public function it_classifies_transient_errors(string $message, bool $expected): void
    {
        $connector = new AdventureWorksConnector('adventureworks');
        $this->assertSame($expected, $connector->isTransient(new PDOException($message)));
    }

    public static function badProcedureNames(): array
    {
        return [['lab.x; DROP TABLE y'], ['x y'], ["x'"], [''], ['a.b.c.d'], ['1abc'], ['proc--comment']];
    }

    #[Test]
    #[DataProvider('badProcedureNames')]
    public function it_rejects_unsafe_procedure_names(string $name): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new AdventureWorksConnector('adventureworks'))->procedure($name);
    }
}
