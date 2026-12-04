<?php

namespace Tests\Feature\AdventureWorks;

use App\Services\AdventureWorksConnector;
use PHPUnit\Framework\Attributes\Test;
use Tests\AdventureWorksTestCase;

class ConnectionTest extends AdventureWorksTestCase
{
    #[Test]
    public function it_connects_to_the_qa_copy_only(): void
    {
        $row = app(AdventureWorksConnector::class)->connection()->selectOne('SELECT DB_NAME() d, SUSER_NAME() u, CAST(SERVERPROPERTY(\'ProductMajorVersion\') AS int) v');
        $this->assertSame('AdventureWorksLT_Test', $row->d);
        $this->assertSame('laravel_user', $row->u);
        $this->assertGreaterThanOrEqual(16, (int) $row->v);
    }

    #[Test]
    public function health_reports_ok(): void
    {
        $h = app(AdventureWorksConnector::class)->health();
        $this->assertTrue($h['ok']);
        $this->assertSame('AdventureWorksLT_Test', $h['database']);
        $this->assertLessThan(2000, $h['ms']);
    }

    #[Test]
    public function the_seed_is_present(): void
    {
        $c = app(AdventureWorksConnector::class)->connection();
        $this->assertSame(295 + 11, (int) $c->table('SalesLT.Product')->count());
        $this->assertSame(11, (int) $c->table('SalesLT.Product')->where('ProductNumber', 'like', 'EDGE-%')->count());
        $this->assertSame(3, (int) $c->table('SalesLT.ProductCategory')->where('Name', 'like', 'EDGE %')->count());
    }

    #[Test]
    public function the_pdo_extensions_are_loaded(): void
    {
        $this->assertContains('sqlsrv', \PDO::getAvailableDrivers());
        $this->assertTrue(extension_loaded('sqlsrv'));
    }
}
