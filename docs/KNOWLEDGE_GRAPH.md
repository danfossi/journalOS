# JournalOS — Personal Knowledge Graph & Life Impact Analysis

## 1. Knowledge Graph (`App\Services\Intelligence\KnowledgeGraphService`)
- **Entity types:** `person`, `place`, `organization`, `event`, `activity`, `project`, `goal`, `decision`, `document`, `media`, `interest`, `skill`, `experience`, `domain`.
- **Temporal & Epistemic Edges (`knowledge_graph_edges`):** Stores `valid_from`, `valid_until`, `weight`, `inference_level`, `verification_status` (`verified` vs `unverified`), and `confidence`.
- **Automatic Projection & Manual Editing:** `syncGraphFromJournal()` projects relationships from entries, people co-occurrences, tags, life events, goals, decisions, media, and attachments without overwriting manually confirmed edges.
- **Interactive UI (`/journals/{slug}/graph`):** AlpineJS + SVG canvas supporting mouse-wheel & button zoom (`30%`–`450%`), canvas panning, independent drag-and-drop of every node dot (with live connected edge tracking and `localStorage` layout persistence), node inspector, and 2-hop BFS neighborhood traversal.

## 2. Positive & Negative Life Impact Analyzer (Mission #11)
`analyzeLifeImpacts()` compares each person, place, and circumstance (`n >= 3`) against the user's personal historical mood and energy baseline, classifying factors into `encourage` (composite lift `>= +0.25`) and `review_or_eliminate` (composite drag `<= -0.25`) with dated supporting entries and causation disclaimers.
