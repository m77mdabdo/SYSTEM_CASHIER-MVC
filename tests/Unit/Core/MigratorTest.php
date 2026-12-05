<?php

declare(strict_types=1);

namespace Tests\Unit\Core;

use App\Core\Database\Migrator;
use PHPUnit\Framework\TestCase;

final class MigratorTest extends TestCase
{
    public function test_it_splits_sql_files_into_statements_and_drops_comments(): void
    {
        $sql = "-- create\nCREATE TABLE a (id INT);\n\n-- seed\nINSERT INTO a VALUES (1);\nINSERT INTO a VALUES ('x;y');";

        $this->assertSame(
            ['CREATE TABLE a (id INT)', 'INSERT INTO a VALUES (1)', "INSERT INTO a VALUES ('x;y')"],
            Migrator::statements($sql),
        );
    }
}
