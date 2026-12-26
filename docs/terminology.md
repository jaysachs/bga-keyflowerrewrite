# Terminology guidelines

Guidelines on naming, mostly.

## Principles

* User-facing text must always use verbiage and terms as described in the rule book and/or game components. e.g. "skill", "resource", "village".
* For source code artifacts (functions, types, CSS classes, etc), generally prefer to use the name as described in the rulebooks / game components.
* If the published name for a concept is overly general, consider a precise unambiguous source code name. For example, the rules describe "using" a tile, with the noun form "use", but "use" is a useful term and often ambiguous without sufficient context. We propose to use "activate" / "activation" for the verb and noun forms for that game action.
* Public / exported class/interface and function names deserve particular attention as regards precise naming.

## Specifics

### Collections of resources, skills, and workers

Neither "stock" and "supply" is a perfect match for "what workers does
player 1 have behind their screen?" vs "what workers are in the bag?";
it is similar for skills. Resources are never held just by a
player; they are in the general "unallocated" pile, or they are on a
specific tile.

The rulebook is unhelpful on what to name these concepts. It refers to
the same thing as a "supply" and a "stock", or just "[things] behind a
player screen".

Proposal: a "global" set is a *supply*, and a set "belonging to a
player" is a *stock*. Thus:
* The hidden set of skills is the *skill supply*. Skills behind a
  player's screen are a *skill stock*.
* The hidden set of workers in the bag are the *worker supply* (or
  just *bag* as that is unambiguous); the open set of green workers is
  the *green worker supply*. The hidden set of workers behind a player
  screen is the *worker stock*.
* The open set of resources is the *resource supply*. What about
  resources on a tile? We could term them "stock" or "stockpile", but
  neither of those conveys their specificity to a tile
  location. "depot" describe where the resources are, not the
  resources themselves, and "inventory" doesn't seem to fit
  particularly well. We could call those resource "piles", which
  avoids overloading the plural "resources" with a specific
  meaning. "pile" has no other meaning within the confines of the
  game.

### Tiles and locations

* Tiles in a player's village are *village tiles*.
* Tiles available for auction are *market tiles*; the collection of
  tiles currently up for auction is the *market*.
* Boat tiles are *boats*, while the collection of boats is the *dock*.
* The tiles in future seasons are in *stocks* (see above) for each
  season. Tiles excluded from the game (e.g. due to player count), or
  discarded after receving no bids, are in the *discard*.
