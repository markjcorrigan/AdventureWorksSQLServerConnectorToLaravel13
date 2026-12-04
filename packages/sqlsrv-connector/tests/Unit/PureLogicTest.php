<?php

namespace Lab\SqlsrvConnector\Tests\Unit;

use Lab\SqlsrvConnector\Connector;
use Lab\SqlsrvConnector\ErrorMessages;
use Lab\SqlsrvConnector\Like;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** No database and no Laravel application needed. */
class PureLogicTest extends TestCase
{
    public static function transient(): array
    {
        return [
            ['SQLSTATE[08S01]: Communication link failure', true],
            ['TCP Provider: An existing connection was forcibly closed by the remote host.', true],
            ['Login timeout expired', true],
            ["Login failed for user 'x'.", false],
            ["Invalid object name 'dbo.Nope'.", false],
            ['The INSERT permission was denied on the object', false],
        ];
    }

    #[Test]
    #[DataProvider('transient')]
    public function classifies_transient_errors(string $message, bool $expected): void
    {
        $this->assertSame($expected, (new Connector('x'))->isTransient(new PDOException($message)));
    }

    #[Test]
    public function like_escaping_neutralises_every_wildcard(): void
    {
        $this->assertSame('100\\%', Like::escape('100%'));
        $this->assertSame('a\\_b', Like::escape('a_b'));
        $this->assertSame('\\[x]', Like::escape('[x]'));
        $this->assertSame('a\\\\b', Like::escape('a\\b'));
        $this->assertSame('%a\\%%', Like::contains('a%'));
        $this->assertSame('a\\_%', Like::startsWith('a_'));
    }

    #[Test]
    public function friendly_messages_cover_the_common_errors(): void
    {
        $this->assertStringContainsString('still reference this one', ErrorMessages::friendly('conflicted with the REFERENCE constraint', 'delete'));
        $this->assertStringContainsString('already exists', ErrorMessages::friendly('Violation of UNIQUE KEY constraint'));
        $this->assertStringContainsString('does not have permission to save', ErrorMessages::friendly('The INSERT permission was denied', 'save'));
        $this->assertStringContainsString('too long', ErrorMessages::friendly('String or binary data would be truncated'));
        $this->assertStringContainsString('Database error while trying to save', ErrorMessages::friendly('weird', 'save'));
    }

    #[Test]
    #[DataProvider('badNames')]
    public function rejects_unsafe_procedure_names(string $name): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new Connector('x'))->procedure($name);
    }

    public static function badNames(): array
    {
        return [['a; DROP TABLE b'], ['x y'], [''], ['a.b.c.d'], ['1abc']];
    }
}
