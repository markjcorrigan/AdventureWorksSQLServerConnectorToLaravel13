<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    public const QA_DATABASE = 'AdventureWorksLT_Test';

    /** Hard stop before any trait opens a connection: tests must never run against the demo database. */
    protected function setUpTraits()
    {
        foreach (['adventureworks', 'adventureworks_ro'] as $name) {
            $db = config("database.connections.{$name}.database");
            if ($db !== self::QA_DATABASE) {
                throw new \RuntimeException("Refusing to run: connection {$name} points at '{$db}', expected '".self::QA_DATABASE."'.");
            }
        }

        return parent::setUpTraits();
    }
}
