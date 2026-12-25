# Changelog

## 1.0.0 - 2026-12-25

- Duplicate rules: exact (with normalizers for email, phone, text and names) and fuzzy (Jaro-Winkler with phonetic blocking).
- "Find duplicates" resource page listing every duplicate group, each with a "Review" action. The scan is cached until a merge or undo changes the model.
- `MergeBulkAction` (ticked rows) and `MergeAction` (merge suggested duplicates into one record; on an edit or view page it reloads the form, or opens the kept record).
- Side-by-side compare grid: pick the record to keep and the value to keep for each field that differs.
- Related records move in one transaction: HasMany, HasOne, MorphMany, MorphOne, BelongsToMany and MorphToMany, including soft-deleted rows; duplicate pivot links keep the kept record's pivot data.
- Merge log with undo, which brings removed records back exactly and moves related rows back.
- Policies: `update` on the kept record, `delete` on removed ones, plus `merge()`, `mergeAny()` and `undoMerge()` when the policy defines them.
- Events: `RecordsMerging`, `RecordsMerged`, `MergeUndone`.
- Filament 4 and 5, Laravel 12 and 13, PHP 8.3 to 8.5; SQLite, MySQL and PostgreSQL.
