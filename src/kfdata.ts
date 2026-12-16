export interface KFPlayer extends Player {}

export type TileType = string; // TODO: enum this here?

export type WorkerColor = 'red' | 'blue' | 'yellow' | 'green';
export interface Worker {
    id: number;
    color: WorkerColor;
}
export type SkillType = 'pickaxe' | 'saw' | 'anvil';
export type ResourceType = 'stone' | 'wood' | 'iron' | 'gold';
export interface Resource {
    id: number;
    type: ResourceType;
}
export interface Skill {
    id: number;
    type: SkillType;
}

/** A tile's uses this season, in the order they were made: the workers placed in each. */
export type Activations = Worker[][];

export interface VillageTile {
    tile_id: number;
    tiletype: TileType;
    rowcol: number;
    orientation: number; // 1-6
    activations: Activations;
    /** What's on the tile: products made there, and resources moved or sent to it (Home gets the market's). */
    resources: Resource[];
    /** Placed this season and not confirmed yet (#92): drawn with a dashed outline, for everyone. */
    pending?: boolean;
}

/** A spot where a won tile fits, with the orientations that fit there (#73). */
export interface PlacementSpot {
    rowcol: number;
    orientations: number[];
}

/**
 * A tile you won this season, while you place them (#73), sent to you only, in the state's args and
 * again after each of your actions: where it can go, where it is once placed (not confirmed until you
 * confirm), and which other tiles would go back with it.
 */
export interface WonTilePlacement {
    tile_id: number;
    tiletype: TileType;
    /** Where you've placed it, and turned it; null while it's in your "Won this season" strip. */
    rowcol: number | null;
    orientation: number | null;
    /** The spots where it can be placed. */
    placements: PlacementSpot[];
    /** Once placed: the orientations that fit where it is. */
    orientations: number[] | null;
    /** Once placed: the tiles that connect only through this one, so would go back with it. */
    dependencies: number[] | null;
}

export type Season = 'spring' | 'summer' | 'fall' | 'winter';
/** A tile up for auction in the market, with the bids on it. */
export interface MarketLot {
    id: number;
    tiletype: TileType;
    bids: {
        player_id: number;
        workers: Worker[];
    }[];
    activations: Activations;
}
export type Market = MarketLot[];

export interface Boat {
    id: number;
    boattype: string;
    /** The player who took this boat this season, 0 while nobody has (#84). */
    taken_by?: number;
    passengers: Worker[];
    cargo: {id:number; type: SkillType}[];
}
export type Dock = Boat[];

export interface StockTile {
    tile_id: number;
    tiletype: TileType;
}

export interface Village {
    has_start_player: boolean;
    player_id: number;
    tiles: VillageTile[];
    workers: Worker[] | undefined;
    winter_tiles: StockTile[] | undefined;
    skills: Skill[] | undefined;
    // for now at least, reuse the StockTile interface
    won_tiles: StockTile[] | undefined;
}

export type EdgeType = "open" | "road" | "water";

export interface KFGameDatas extends Gamedatas<KFPlayer> {
    season: Season;
    startPlayerId: number;
    dock: Dock;
    market: Market;
    // key is player_id
    villages: Record<number,Village>;
    skillCount: number;
    bagCount: number;
    greenCount: number;
    tile_edges: Record<TileType,EdgeType[]>;
    translations: {
        tiles:  { [Key in TileType]?: string }
        resources: { [Key in ResourceType]?: string };
        skills: { [Key in SkillType]?: string };
        colors: { [Key in WorkerColor]?: string };
        seasons: { [Key in Season]?: string };
    }
}