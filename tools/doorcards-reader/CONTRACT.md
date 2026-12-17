# Door cards: contract between the reader service and the server

The reader service runs on the hotel's front-desk PC next to the BTLock program. It only reads BTLock's database
(SELECT, never anything else) and sends what it read to the server over HTTPS. The server (Laravel: `routes/api.php`,
`Api\DoorCardApiController`, `app/Services/Sheet/DoorCardIngest.php` and `DoorCardCheck.php`) compares it with the Daily Sheet.
Nothing is ever written to BTLock.

Base URL: the server address typed in the setup screen, e.g. `https://example.com`. Every request carries:

    Authorization: Bearer <device token>
    Accept: application/json
    Content-Type: application/json   (POST)

The token is created on the server (Daily Sheet > Door cards > Set up > Make reader and token), shown to whoever made it until they have copied it (then never again), stored hashed there. On the PC it is kept
only in the DPAPI-encrypted config file.

## GET /api/door-cards/ping

Used by the setup screen's "Test server" button, and by the service itself at start and every 30 minutes to learn `interval_seconds`.

- 200 `{"ok":true,"name":"Front desk PC","server_time_utc":"2026-12-17T14:20:05Z","hotel_timezone":"Africa/Kinshasa","interval_seconds":60,"started":true}`
- 401 `{"ok":false,"error":"bad_token"}`  (also for a revoked token)
- 403 `{"ok":false,"error":"switched_off"}`  (the server is a local/dev copy: door cards are switched off there)

`interval_seconds` is the poll interval the server asks for (30 to 300). The service uses it, default 60 if the server says nothing.

`started` is `false` until a person presses **Start integration** for this reader on the server (Daily Sheet > Door cards > Set up). A token alone
connects nothing: until then the setup screen's "Test server" says the server answered but the integration is not started, and the service
sends no snapshot (see the 409 below). A server older than this field sends no `started`; treat a missing value as started.

## POST /api/door-cards/snapshot

Sent after every poll in which something changed, and at least every 5 minutes as a heartbeat (`"heartbeat": true`, no `doors`/`cards`).
When the database cannot be read, send `"state": "error"` with a short `error` and no cards (so the server can show "reader cannot read BTLock").

```json
{
  "agent_version": "1.0.0",
  "computer": "FRONTDESK",
  "sent_at_utc": "2026-12-17T14:20:05Z",
  "state": "ok",
  "heartbeat": false,
  "error": null,
  "engine": "access",
  "window_days": 60,
  "doors": [ { "door_id": "004002", "door_name": "4002" } ],
  "cards": [
    {
      "card_no": 850732408,
      "card_type": "G",
      "door_id": "004002",
      "begin_time": "2026-12-16T10:03:00",
      "end_time": "2026-12-26T12:30:00",
      "card_status": 0,
      "issuer_id": "rec",
      "issued_time": "2026-12-16T10:33:32",
      "disabler_id": null,
      "disabled_time": null,
      "computer_name": "FRONTDESK",
      "inner_doors": null,
      "common_doors": null
    }
  ]
}
```

Rules:

- `doors` = every row of BTLock's `doors` table: `door_id`, `door_name` only.
- `cards` = rows of `issuedcards` whose `end_time`, `issued_time` or `disabled_time` falls inside the last `window_days` days
  (default 60) or in the future. All card types are sent as they are (the server decides what it shows). Only these columns are read:
  `card_no, card_type, door_id, begin_time, end_time, card_status, issuer_id, issued_time, disabler_id, disabled_time, computer_name`,
  plus, when the table has them, `inner_doors` and `common_doors` (BTLock's own text lists of the other doors a card opens, door ids, 60
  characters at most; `null` when empty or when this BTLock version has no such columns: the reader then works as before). The server
  uses them to tell which cards open several doors (master cards); it looks for its known door ids inside the text, so the list's format
  does not matter, and a list that names no known door counts for nothing.
  Never read or send `holder_*`, `card_id`, `guestinfo`, `sysinfo`, `operators`, `blacklists` or any other table.
- Times are what BTLock stores, on the front-desk PC's clock, formatted `yyyy-MM-ddTHH:mm:ss`, **no time zone**. The server reads them
  in the hotel's time zone. Missing values are `null`.
- `card_status` is BTLock's raw small integer, passed through untouched.
- Send at most 2000 cards per request (split into several requests if more; set `"part": 1, "parts": 3` on each; the full `doors`
  list goes in every part, and a single request carries no `part`/`parts`). The server upserts doors and cards, it never replaces
  them per request, so parts can arrive in any order and a repeat is harmless.
- A card whose `end_time`, `issued_time` and `disabled_time` are all empty is never sent. `error` is one line of at most 300 characters.
- The server answers 200 `{"ok":true,"received":123,"changed":4}`. 401/403 as for ping. 422 `{"ok":false,"error":"bad_payload","message":"..."}`
  means a bug: log it and stop retrying that payload. Any other failure or timeout: keep the data, try again next poll.
- 409 `{"ok":false,"error":"not_started","message":"..."}`: the reader exists but nobody pressed **Start integration** on the server yet. Nothing was
  saved and nothing is wrong with the payload. Do not treat it as an error: log it once, keep the data, and ask again only every 5 minutes (or
  when `ping` says `started: true`) until it is accepted. Once started the reader's doors and cards are saved, but they still do not show anywhere
  for staff until a person has confirmed the doors and pressed **Go live**; that is the server's business, the reader does nothing differently.

## What the server does with it (for reference)

Upserts each card by `card_no`, keeps `last_seen_at`, records the heartbeat and any `error`, writes a line of card history for what changed
(card made, written again, valid longer or shorter, re-assigned to another door, switched off or on, each once, with BTLock's own time and
`issuer_id` / `disabler_id` when it gives them), then, once the hotel has gone live, the Door cards page compares the
cards with the Daily Sheet stays: card valid past departure, room with a card but no guest, guest with no card, card issued by a
shared login, door not matched to a room, reader silent for too long.
