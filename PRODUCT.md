# Filament Merge Duplicates: product context

Written from the coordinator's brief (2026-12-25); no user interview was held. Assumptions are marked.

- **What:** a Filament 4/5 plugin that finds duplicate records (exact and fuzzy rules), lets an
  admin compare them side by side, choose the kept value per field, and merge in one transaction,
  with related records moved and a merge log with undo. Free core; paid Pro adds auto-merge rules,
  scheduled scans with a review queue, and cross-model matching.
- **Who:** people working in Filament admin panels (CRM, support, ops staff and the developers who
  build those panels). Assumption: mostly desktop, in long work sessions, light and dark mode.
- **Mode:** Operate. Success is a correct merge, done quickly, with no fear of losing data.
- **Visual authority:** the host panel. Every surface inherits Filament's components, font, colour
  variables (primary/gray/danger) and dark mode. The plugin adds no brand of its own inside the panel.
- **Rules:** no brown. The host primary may be amber (Filament's default), so primary is used only for
  text, borders and the radio accent, never as a translucent fill.
- **Trust cues:** say what will happen before it happens (which record stays, which fields change,
  how many related rows move), and say that undo exists.
