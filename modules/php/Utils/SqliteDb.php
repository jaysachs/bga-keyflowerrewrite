<?php

declare(strict_types=1);

namespace Bga\Games\keyflowerrewrite\Utils;

use Exception;
use Override;
use SQLite3;

final class SqliteDb implements Db {

    private SQLite3 $sqlite;
    private string $filename;

    function __destruct()
    {
        $this->sqlite->close();
        unlink($this->filename);
    }

    function __construct()
    {
        $this->filename = tempnam(sys_get_temp_dir(), 'kfsqldb');
        $this->sqlite = new SQLite3($this->filename);
        $this->sqlite->enableExceptions(true);
        $this->sqlite->exec('CREATE TABLE pieces(
            id int unsigned NOT NULL,
            piece_type varchar(12) NOT NULL,
            piece_subtype varchar(20),
            loc_type varchar(12) NOT NULL,
            loc_id int,
            loc_pos int,
            player_id int,
            PRIMARY KEY(`id`)
        )');
    }

    #[Override]
    public function getObjectList(string $sql): array
    {
        $sqlres = $this->sqlite->query($sql);
        if ($sqlres === false) {
            throw new Exception("sql query failed for {$sql}");
        }
        $result = [];
        while (($row = $sqlres->fetchArray()) !== false) {
            $result[] = $row;
        }
        /** @phpstan-ignore return.type */
        return $result;
    }

    #[Override]
    public function getSingleFieldList(string $sql): array
    {
        $sqlres = $this->sqlite->query($sql);
        if ($sqlres === false) {
            throw new Exception("sql query failed for {$sql}");
        }
        $result = [];
        while (($row = $sqlres->fetchArray()) !== false) {
            $result[] = $row[0];
        }
        /** @phpstan-ignore return.type */
        return $result;
    }

    #[Override]
    public function execute(string $sql): void
    {
        if (! $this->sqlite->exec($sql)) {
            throw new Exception("sql execute failed for {$sql}");
        }
    }

}
