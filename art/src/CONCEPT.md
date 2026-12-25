# Art concept: Merge Duplicates

- **Job:** finds the same record entered twice, lets you pick the values to keep, moves everything linked to it onto
  one record, and can undo the merge.
- **Concept family:** print / misregistration. The two duplicate customers from the plugin's test app (#4 Daniel
  Brennan and #5 Dan Brennan, scored 96%: same email, similar name) are printed on one riso sheet, #4 on the pink
  plate and #5 on the teal plate, a hair off register. Where the two records agree, character for character
  (`@brennan-co.test`, `Boston`, `Brennan `), the inks multiply into one dark navy; where they disagree, the two
  plates split apart and you can read both values. Under the rule, the merged result is printed in one ink: the
  values kept and "3 orders and 1 group now on #4". All data is real demo data, labelled "demo data · test app".
- **Icon:** the same idea in three bars. The top field is off register (pink and teal, the disagreement); the two
  fields below agree and print as one ink with a hair of each plate showing.
- **Type:** Bricolage Grotesque (OFL) for the title and sentence, Red Hat Mono (OFL) for the record. Font files and
  licences in `fonts/`.
- **Palette:** Riso pink #FF48B0 and teal #00838A on cool paper #F3F4F1; their multiply is #00255F, used as the ink.
  Dark banner: the sheet on a #0E1419 desk. Solid fills only. Brown scan 0 on every image.
- **Human touch:** the misregistration itself, crosshair registration marks in the corners, a pen ring around 96%
  that overshoots where it closes, and (dark banner) the sheet laid down slightly crooked.
- **Differs from Timekeeper and Document Signing** (latest siblings): concept family, layout, display face, palette
  and medium all differ (print plates vs a punched time card vs a contract with a sign-here tab).
- **Rebuild:** `zsh art/src/render.sh` (set PLAYWRIGHT_CORE to any playwright-core install).
