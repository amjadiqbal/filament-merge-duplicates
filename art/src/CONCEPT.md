# Art concept: Merge Duplicates

- **Job:** finds the same record entered twice, lets you pick the values to keep, moves everything linked to it onto
  one record, and can undo the merge.
- **Concept family:** object. A zipper. Its two open tapes are the two duplicate customers from the plugin's test
  app, printed on the tape: #4 "Daniel Brennan · dan@brennan-co.test · 555-0142" and #5 "Dan Brennan ·
  DAN@brennan-co.test · Boston, MA". The slider closes them into one tape that carries the values kept (Daniel
  Brennan · dan@brennan-co.test / 555-0142 · Brennan & Co · Boston) and "kept on #4 · 3 orders and 1 group moved onto
  it". The pull tab carries the real match score, 96% (same email, similar name). A zipper can be opened again, as a
  merge can be undone. All data is real demo data, labelled "demo data · test app".
- **Icon:** the zipper reduced: two tooth rows meeting in the slider, interlocked below it, a white pull tab on an
  azure tile.
- **Type:** National Park (OFL) for the title and sentence, Red Hat Mono (OFL) for the record text. Font files and
  licences in `fonts/`.
- **Palette:** Newsprint: ground #E9EBEE, white tape, ink #121417, one azure spot #1E9BFF (the pull tab, the icon
  tile). Dark banner: the sheet on a #0E1116 desk. Solid fills only. Brown scan 0 on every image.
- **Human touch:** the tapes come in from off the left edge at an angle, one tooth sits askew, the pull tab hangs a
  few degrees off true, and on the dark banner the sheet lies slightly crooked.
- **Differs from** Timekeeper, Document Signing, XLSX Import and every row in
  `research/art-refresh-2026-12/CONCEPTS.md` (a first riso pink/teal version was dropped because URL Image Uploader
  already uses riso misregistration and Bricolage Grotesque).
- **Rebuild:** `zsh art/src/render.sh` (set PLAYWRIGHT_CORE to any playwright-core install).
