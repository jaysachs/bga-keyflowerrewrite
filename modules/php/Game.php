<?php

/**
 *------
 * BGA framework: © Gregory Isabelli <gisabelli@boardgamearena.com> & Emmanuel Colin <ecolin@boardgamearena.com>
 * Keyflower implementation : © Adam Dewbery adam.dewbery@gmail.com
 *
 * This code has been produced on the BGA studio platform for use on http://boardgamearena.com.
 * See http://en.boardgamearena.com/#!doc/Studio for more information.
 * -----
 *
 * In this PHP file, you are going to defines the rules of the game.
 *
 */

declare(strict_types=1);

namespace Bga\Games\keyflowerrewrite;

use Bga\GameFramework\Actions\Debug;
use Bga\GameFramework\Actions\Types\JsonParam;
use Bga\GameFramework\Table as GameFrameworkTable;
use Bga\GameFramework\UserException;
use Bga\Games\keyflowerrewrite\Model\AllGameData;
use Bga\Games\keyflowerrewrite\Model\Model;
use Bga\Games\keyflowerrewrite\Model\DefaultPersistentStore;
use Bga\Games\keyflowerrewrite\Model\Direction;
use Bga\Games\keyflowerrewrite\Model\EdgeType;
use Bga\Games\keyflowerrewrite\Model\PersistentStore;
use Bga\Games\keyflowerrewrite\Model\ResourceSet;
use Bga\Games\keyflowerrewrite\Model\ResourceType;
use Bga\Games\keyflowerrewrite\Model\Season;
use Bga\Games\keyflowerrewrite\Model\SkillType;
use Bga\Games\keyflowerrewrite\Model\StockTile;
use Bga\Games\keyflowerrewrite\Model\TilesStock;
use Bga\Games\keyflowerrewrite\Model\TileType;
use Bga\Games\keyflowerrewrite\Model\Translatable;
use Bga\Games\keyflowerrewrite\Model\VillageTile;
use Bga\Games\keyflowerrewrite\Model\WorkerColor;
use Bga\Games\keyflowerrewrite\States\EndOfSeason;
use Bga\Games\keyflowerrewrite\States\ExpandVillages;
use Bga\Games\keyflowerrewrite\States\PlaceWonTiles;
use Bga\Games\keyflowerrewrite\States\SeasonSetup;
use Bga\Games\keyflowerrewrite\Utils\Arrays;
use Bga\Games\keyflowerrewrite\Utils\DefaultDb;
use Bga\Games\keyflowerrewrite\Utils\Log;
use Bga\Games\keyflowerrewrite\Utils\Logger;

class GameLogger implements Logger {
	function __construct(private GameFrameworkTable $table) { }

	public function debug(string $msg): void {
		$this->table->debug($msg);
	}

	public function dump(string $prefix, mixed $obj): void {
		$this->table->dump($prefix, $obj);
	}

	public function error(string $msg): void {
		$this->table->error($msg);
	}

	public function trace(string $msg): void {
		$this->table->trace($msg);
	}

	public function warn(string $msg): void {
		$this->table->warn($msg);
	}
}

class Game extends \Bga\GameFramework\Table
{
	// private Stats $stats;

    function __construct()
    {
        parent::__construct();

		Log::setImpl(new GameLogger($this));
		$logDecorator = new LogDecorator(\Closure::fromCallable($this->getPlayerNameById(...)));
		$this->notify->addDecorator($logDecorator->asCallable());
        $this->bga->notify->alwaysMergePrivate();
 		// $this->stats = Stats::createForGame($this);

		$this->initGameStateLabels([]);
    }

    private ?PersistentStore $ps = null;
    private function persistentStore(): PersistentStore {
        if ($this->ps === null) {
            $this->ps = new DefaultPersistentStore(new DefaultDb(), array_keys($this->getPrevPlayerTable()));
        }
        return $this->ps;
    }

    /*
        setupNewGame:

        This method is called only once, when a new game is launched.
        In this method, you must setup the game according to the game rules, so that
        the game is ready to be played.
    */
    /**
     * @param array<int,array{player_name:string}> $players
     * @param array<string,mixed> $options
     */
    protected function setupNewGame($players, $options = [])
    {
        $sql = "DELETE FROM player WHERE 1 ";
        self::DbQuery($sql);

        // Player colors, one per player (up to 6). Keyflower's box has none: its colors are the workers'
        // (red, yellow, blue, green) and the purple start player meeple, so these keep away from them,
        // and every player's name reads at 4.5:1 or more on white (BGA's guidelines; WCAG AA for text).
        // Six families, some lighter and more vivid, others darker, so they differ in lightness too.
        //                 teal,     pink,     orange-brown, navy,  olive green, deep wine
        $default_colors = ["037a82", "c0157a", "ab5703", "35467f", "5f7a00", "6a1830"];
        $colors = $default_colors;
        Arrays::shuffle($colors);
        // Create players
        // Note: if you added some extra field on "player" table in the database (dbmodel.sql), you can initialize it there.
        $sql = "INSERT INTO player (player_id, player_color, player_name) VALUES ";
        $values = [];
        foreach ($players as $player_id => $player) {
            $color = array_shift($colors);
            $values[] = "('" . $player_id . "','$color','" . addslashes($player['player_name']) . "')";
        }
        $sql .= implode(',', $values);
        self::DbQuery($sql);
        self::reattributeColorsBasedOnPreferences($players, $default_colors);
        self::reloadPlayersBasicInfos();

        /************ Start the game initialization *****/

        $this->playerStats->init(
            [
                'points_tile',
                'points_workers',
                'points_skills',
                'points_resource',
                'points_winterboats',
                'points_gold',
                'village_size',
                'tile_flipped',
                'transport_capacity',
                'meeple_bid',
                'meeple_action',
                'meeple_foreignaction',
                'meeple_bidaction',
                'resource_produced'
            ],
            0
        );

        Model::createNewGame(array_keys($players), $this->persistentStore());

        return SeasonSetup::class;
    }

    public function createModel(int $active_player_id): Model {
        return new Model($active_player_id, $this->getNextPlayerTable(), $this->persistentStore());
    }

    /**
     * @param list<Translatable> $cases
     * @return array<string,string>
    */
    private function translatedNames(array $cases): array {
        $result = [];
        foreach ($cases as $case) {
            $m = $case->marshal();
            if ($m !== null) {
                $result[$m] = $case->translatedName();
            }
        }
        return $result;
    }

    /**
     * @return array<string,mixed>
     */
    protected function getAllDatas(int $current_player_id): array
    {
        $model = $this->createModel($current_player_id);

        $startPlayerId = 0;
        $sv = [];
        foreach ($model->villages() as $village) {
            $playerId = $village->playerId;
            if ($village->hasStartPlayer()) {
                $startPlayerId = $playerId;
            }
            $sv[$playerId] = $village->marshal($current_player_id == $playerId);
        }
        return [
            'season' => $model->season()?->marshal(),
            'startPlayerId' => $startPlayerId,
            'dock' => $model->dock()->marshal(),
            'market' => $model->market()->marshal(),
            'skillCount' => $model->skillPile()->size(),
            'greenCount' => $model->workerStock()->greensSize(),
            'bagCount' => $model->workerStock()->bagSize(),
            'villages' => $sv,
            'tile_edges' => array_combine(
                array_map(fn ($t) => $t->marshal(), TileType::cases()),
                array_map(
                    fn (TileType $tileType) => array_map(fn (EdgeType $edge) => $edge->marshal(), $tileType->edges()),
                    TileType::cases()
                )
            ),
            'translations' => [
                'tiles' => $this->translatedNames(TileType::cases()),
                'resources' => $this->translatedNames(ResourceType::cases()),
                'skills' => $this->translatedNames(SkillType::concreteCases()),
                'colors' => $this->translatedNames(WorkerColor::concreteCases()),
                'seasons' => $this->translatedNames(Season::cases()),
            ],
        ];
    }

    function getGameProgression(): int
    {
        return 0;
    }

    #[Debug(true)]
    function debug_addWonTiles(int $player_id, string $type1, string $type2, string $type3, string $type4): void {
        $tileTypes = [];
        foreach ([$type1, $type2, $type3, $type4] as $type) {
            if (!$type) {
                continue;
            }
            $t = TileType::tryFrom($type);
            if ($t === null) {
                throw new UserException("No such tile type {$type}");
            }
            $tileTypes[] = $t;
        }
        if (count($tileTypes) === 0) {
            return;
        }
        $model = $this->createModel($player_id);
        $allData = $model->allData();
        foreach ($allData->villages as $_v) {
            $model->passTurn();
        }
        $village = $allData->villages[$player_id];
        foreach ($tileTypes as $type) {
            $tile = $this->takeUnplacedTile($allData, $type);
            $village->addWonTile($tile);
        }
        $model->endSeason();
        foreach ($allData->dock->boats() as $boat) {
            $allData->skillPile->addSet($boat->takeAllCargo());
            $allData->workerStock->bag()->addGroup($boat->takeAllPassengers());
        }

        $model->debug_saveAllData();
        $this->gamestate->jumpToState(ExpandVillages::class);
    }

    #[Debug(true)]
    function debug_adjustTileResources(int $player_id, string $tiletype, int $wood = 0, int $iron = 0, int $stone = 0, int $gold = 0): void {
        $tile_type = TileType::tryFrom($tiletype);
        if ($tile_type === null) {
            throw new UserException("No known tile type {$tiletype}");
        }
        $model = $this->createModel($player_id);
        $allData = $model->allData();
        $village = $allData->villages[$player_id];
        $tile = null;
        foreach ($village->tiles() as $rowcol => $vtile) {
            if ($vtile->type == $tile_type) {
                $tile = $vtile;
                break;
            }
        }
        if ($tile == null) {
            throw new UserException("No tile {$tiletype} in village of player {$player_id}");
        }

        $takeOrAdd = function (ResourceType $rt, int $amt) use ($allData, $tile) {
            if ($amt > 0) {
                foreach ($allData->resourceStock->take($rt, $amt)->allItems() as $res) {
                    $tile->addResource($res);
                }
            }
            else if ($amt < 0) {
                $allData->resourceStock->addAll($tile->resources()->take($rt, -$amt));
            }
        };
        $takeOrAdd(ResourceType::WOOD, $wood);
        $takeOrAdd(ResourceType::IRON, $iron);
        $takeOrAdd(ResourceType::STONE, $stone);
        $takeOrAdd(ResourceType::GOLD, $gold);

        $model->debug_saveAllData();
    }

    private function takeUnplacedTile(AllGameData $allData, TileType $type): StockTile {
        $tile = $this->takeTileFromDiscard($allData, $type);
        if ($tile !== null) {
            return $tile;
        }
        $tile = $this->takeTileFromMarket($allData, $type);
        if ($tile !== null) {
            return $tile;
        }
        $tile = $this->takeTileFromStock($allData, $type);
        if ($tile !== null) {
            return $tile;
        }
        throw new UserException("could not find {$type->value} in discards or market or stocks");
    }

    private function takeTileFromDiscard(AllGameData $allData, TileType $type): ?StockTile {
        $tile = $allData->tilesStock->takeFromDiscards($type);
        if ($tile !== null) {
            return $tile;
        }

        $flipped = $type->flip();
        if ($flipped !== null) {
            $tile = $allData->tilesStock->takeFromDiscards($flipped);
            if ($tile !== null) {
                return new StockTile($tile->tile_id, $type);
            }
        }
        else {
            $unflipped = $type->unflip();
            if ($unflipped !== null) {
                $tile = $allData->tilesStock->takeFromDiscards($unflipped);
                if ($tile !== null) {
                    return new StockTile($tile->tile_id, $type);
                }
            }
        }
        return null;
    }

    private function takeTileFromMarket(AllGameData $allData, TileType $type): ?StockTile {
        foreach ($allData->market->lots() as $lot) {
            if ($lot->type == $type || $lot->type->flip() === $type || $lot->type === $type->flip()) {
                $allData->market->removeLots([$lot->tile_id]);
                foreach ($lot->removeAllBids() as $pid => $bid) {
                    $allData->workerStock->putAllInBag($bid);
                }
                foreach ($lot->productionActivations()->activations() as $a) {
                    $allData->workerStock->putAllInBag($a);
                }
                // may need to flip the tile, so use requested type
                return new StockTile($lot->tile_id, $type);
            }
        }
        return null;
    }

    private function takeTileFromStock(AllGameData $allData, TileType $type): ?StockTile {
        foreach ($allData->tilesStock->allTiles() as $stockTile) {
            if ($stockTile->type == $type || $stockTile->type->flip() == $type || $stockTile->type == $type->flip()) {
                $allData->tilesStock->take($stockTile->tile_id);
                // may need to flip the tile, so use requested type
                return new StockTile($stockTile->tile_id, $stockTile->type);
            }
        }
        return null;
    }

    #[Debug(true)]
    function debug_addTileToVillage(int $player_id, string $tiletype, ?int $rowcol = null, ?int $orientation = null): void {
        $type = TileType::tryFrom($tiletype);
        if ($type === null) {
            throw new UserException("No known tile type {$tiletype}");
        }
        $model = $this->createModel($player_id);
        $allData = $model->allData();
        $tile = $this->takeUnplacedTile($allData, $type);

        $village = $allData->villages[$player_id];
        $pss = $village->placeableSpacesFor($type);
        $rowcol ??= array_key_first($pss);
        if ($rowcol === null) {
            throw new UserException("no placements possible for {$type->value}!?!?");
        }
        $orientation = $orientation === null ? $pss[$rowcol][0] : Direction::from($orientation);
        $village->placeTile(new VillageTile($tile->tile_id, $type, $rowcol, $orientation));
        $model->debug_saveAllData();
    }
}
