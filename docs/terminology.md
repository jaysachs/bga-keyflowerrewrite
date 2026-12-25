# Terminology guidelines

Guidelines on naming, mostly.

## Principles

* User-facing text must always use verbiage and terms as described in the rule book and/or game components. e.g. "skill", "resource", "village".
* For source code artifacts (functions, types, CSS classes, etc), generally prefer to use the name as described in the rulebooks / game components.
* If the published name for a concept is overly general, consider a precise unambiguous source code name. For example, the rules describe "using" a tile, with the noun form "use", but "use" is a useful term and often ambiguous without sufficient context. We propose to use "activate" / "activation" for the verb and noun forms for that game action.
* Public / exported class/interface and function names deserve particular attention as regards precise naming.
