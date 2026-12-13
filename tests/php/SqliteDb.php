<?php

declare(strict_types=1);

use Bga\Games\keyflowerrewrite\Utils\Db;

final class SqliteDb implements Db {

    private SQLite3 $sqlite;
    private string $filename;

    function __destruct()
    {
        $this->sqlite->close();
        unlink($this->filename);
    }

    /** @param list<int> $player_ids */
    function __construct(array $player_ids)
    {
        $this->filename = tempnam(sys_get_temp_dir(), 'kfsqldb');
        $this->sqlite = new SQLite3($this->filename);
        $this->sqlite->enableExceptions(true);
        $this->sqlite->exec('CREATE TABLE player (player_id NOT NULL, PRIMARY KEY(player_id))');
        foreach ($player_ids as $pid) {
            $this->sqlite->exec("INSERT INTO player VALUES({$pid})");
        }
        $this->sqlite->exec('CREATE TABLE pieces(
            id int unsigned NOT NULL,
            piece_type varchar(12) NOT NULL,
            piece_subtype varchar(20) DEFAULT "",
            loc_type varchar(12) NOT NULL,
            loc_id int DEFAULT 0,
            loc_pos int DEFAULT 0,
            player_id int DEFAULT 0,
            PRIMARY KEY(`id`)
        )');
    }

    #[Override]
    /** @return array<string,array<string,string>> */
	public function getCollectionFromDB(string $sql): array
    {
        $sqlres = $this->sqlite->query($sql);
        if ($sqlres === false) {
            throw new Exception("sql query failed for {$sql}");
        }
        $result = [];
        while (($row = $sqlres->fetchArray(SQLITE3_ASSOC)) !== false) {
            $rowkey = null;
            $first = true;
            // Need to match BGA semantics, all values are string|null ...
            foreach (array_keys($row) as $key) {
                /** @var int|string|null|float|bool */
                $val = $row[$key];
                if ($val !== null) {
                    $val = strval($val);
                    $row[$key] = $val;
                    if ($first) {
                        $rowkey = $val;
                    }
                }
                $first = false;
            }
            /** @phpstan-ignore offsetAccess.invalidOffset */
            $result[$rowkey] = $row;
        }
        /** @phpstan-ignore return.type */
        return $result;
    }

    #[Override]
    public function getObjectList(string $sql): array
    {
        $sqlres = $this->sqlite->query($sql);
        if ($sqlres === false) {
            throw new Exception("sql query failed for {$sql}");
        }
        $result = [];
        while (($row = $sqlres->fetchArray(SQLITE3_ASSOC)) !== false) {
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
        while (($row = $sqlres->fetchArray(SQLITE3_NUM)) !== false) {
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
