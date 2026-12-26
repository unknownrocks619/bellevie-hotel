# Retaking the screenshots of the admin docs

The pictures come from a throwaway demo hotel (`bellevie_docs_demo`) filled with invented data by
`database/seeders/DocsDemoSeeder.php`. The real database is never used and `.env` is not edited.
Needs PHP, MySQL, Node 22+ and Chrome or Edge. No npm packages.

```powershell
node tools/docs-screenshots/demo.mjs reset
```
```powershell
node tools/docs-screenshots/demo.mjs serve
```
```powershell
node tools/docs-screenshots/capture.mjs
```

`capture.mjs sheet` takes only the shot files starting with `sheet`; `capture.mjs --id=a,b` takes single pictures.
Look at the pictures that changed before committing them.

## Shot files: `shots/<group>.json`

An array of:

```json
{
  "id": "sheet-checkin",
  "url": "/admin/sheet",
  "user": "owner",
  "width": 1366,
  "height": 820,
  "full": false,
  "do": [ { "click": "text=New check-in" }, { "wait": ".modal.show" }, { "sleep": 500 } ],
  "marks": [ "#sxDateNav", ".modal.show >> text=Save" ],
  "clip": ".modal.show .modal-content"
}
```

- `user`: `owner` (super admin, default), `frontdesk`, `store`, `guest` (signed out, for the sign-in screens).
- `do`: steps before the picture: `click`, `type` (with `value`), `wait`, `sleep` (ms), `scroll` (brings an element near
  the top; `offset` in pixels), `upload` (with `file`, relative to this folder), `js`. Never click anything that saves,
  deletes or sends: the pictures must not change the demo data. A small menu that closes on scroll drops out of the picture:
  clone it into a fixed copy with a `js` step and mark the clone.
- `marks`: elements outlined and numbered 1, 2, 3 … in this order.
- `clip`: photograph only that element. `full`: the whole page (up to `maxHeight`, default 2200).
- Selectors are CSS, or `text=Label`, or `css >> text=Label`.
