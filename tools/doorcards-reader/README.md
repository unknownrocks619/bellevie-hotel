# Door Cards Reader

A small Windows program for the **front-desk PC** (the one where BTLock, the door-card program, is installed).

## What it does

Every minute or so it looks at BTLock's data file, reads the list of issued door cards (which door, from when to when,
whether the card was disabled, who issued it, who disabled it) and sends that list to the hotel system over a secure
(HTTPS) connection. The hotel system can then warn you when a card is valid for longer than the guest's stay.

It runs quietly in the background as a Windows service called **Door Cards Reader**, and starts by itself when the PC starts.

## What it never does

- It **never changes BTLock**. It opens BTLock's file in read-only mode and the program contains no instruction that could
  write to it. It does not talk to the card reader or the card encoder either.
- It never reads guest names, guest records, BTLock's settings or its passwords. Only the door list and the card list.
- It never sends anything except to the server address you typed in the setup screen, and only over HTTPS.
- It never shows or logs the device token or the database password. They are kept in an encrypted settings file
  that only works on this PC.

## Install in 6 steps (about 10 minutes)

1. **Get the program.** On the hotel system press **Download reader** on the Daily Sheet (next to *Door cards*; or *Door cards > Set up*,
   step 1), extract the zip on the front-desk PC, create the folder `C:\DoorCardsReader` and copy `DoorCardsReader.exe` into it.
   The zip also holds `INSTALL.txt`, a short version of these steps.
   (Please do not run it from the Downloads or Desktop folder: the service keeps using the file where it is.)
2. **Get a device token.** On the hotel system open the *Daily Sheet*, press **Door cards**, scroll to *The reader on the
   front-desk PC* (the **Set up** button jumps there), type a name such as "Front desk PC" and press **Make reader and token**.
   Copy it with the Copy token button: it stays at the top of the page until you press "I have copied it" (or 30 minutes pass), and after that it cannot be shown again. (This needs the staff permission "Set up Door cards".)
3. **Open the setup screen.** Double-click `DoorCardsReader.exe` and answer "Yes" when Windows asks for permission.
   - Type the *Server address* (it starts with `https://`) and paste the *Device token*, then click **Test server**.
     You should see "OK: connected to ...".
   - Click **Browse...** and choose BTLock's data file (it ends with `.mdb`; it is in BTLock's own folder).
     If the file has a password, type it in *Database password*. Click **Test database**.
     You should see "OK: N doors, M cards on file".
4. **Click "Save and install service".** The two Save buttons stay grey until both tests have passed.
5. **Press "Start integration"** for this reader on the hotel system (*Door cards > Set up*). Until you do, the server refuses everything
   the reader sends. Staff see nothing until the integration is also set live there.
6. **Check that it works** (next section). Next to *Door cards* on the Daily Sheet a small pill shows the connection:
   **Live** (reporting), **Offline** (the PC has been silent longer than the silent time), **Error** (cannot read BTLock) or
   **Connected** (reporting, not live yet; only the people who set Door cards up see that one).

The setup screen can be opened again at any time to change the address, token or file. The running service notices a
change by itself within a few minutes.

## How to check that it is running

- Press the Windows key + R, type `services.msc` and press Enter. Find **Door Cards Reader**: *Status* should be
  **Running** and *Startup type* **Automatic**.
- On the hotel system, the *Door cards* page shows when the reader was last heard from. It should be "a minute ago".
- The log file is `C:\ProgramData\DoorCardsReader\logs\reader.log`. Open it with Notepad. A healthy log has only a few lines
  (the start, "Sent N doors and M cards" when something changed). A problem is written once when it starts, not every minute.
- For a one-off check: open a command prompt in `C:\DoorCardsReader` and type `start /wait DoorCardsReader.exe --once`.
  It reads once, sends once and prints a short summary.

## If something does not work

| What you see | What it usually means |
| --- | --- |
| "The server refused the token" | The token was typed wrongly or was revoked. Create a new one on the hotel system and paste it in the setup screen. |
| "door cards are switched off" | The address belongs to a test copy of the hotel system. Use the address of the real one. |
| "Could not reach the server" | No internet, wrong address, or a firewall. Try the address in a web browser on this PC. |
| "locked by another program" | BTLock (or a backup program) has the file open exclusively. It tries again by itself. If it never stops, close BTLock and test again. |
| "could not lock file" / ".ldb" | The account running the service cannot write in BTLock's folder. Windows needs to create a small `.ldb` file there while reading. Give the folder "Modify" permission to SYSTEM. |
| "password is wrong" | Type the database password in the setup screen. |
| "is missing the column" | The file is not BTLock's data file, or it is a version this program does not know. Send the message to support. |

**What to send to support if it still fails:** the last 100 lines of `C:\ProgramData\DoorCardsReader\logs\reader.log`,
the text printed by `start /wait DoorCardsReader.exe --once`, and a photo or screenshot of the setup screen after you click
the two Test buttons. Do not send the token or the database password: they are never needed.

## Uninstall

1. Open a command prompt **as administrator** in `C:\DoorCardsReader` and type `DoorCardsReader.exe --uninstall`.
   (This stops and removes the service. Nothing in BTLock is touched.)
2. Delete the folders `C:\DoorCardsReader` and `C:\ProgramData\DoorCardsReader` (the saved settings and the log).
3. On the hotel system, revoke the token of this PC.

---

## For developers

The exact HTTP contract with the server is in [CONTRACT.md](CONTRACT.md). Do not change the wire format without changing both sides.

### Build

No SDK is needed, only the C# 5 compiler that ships with Windows (.NET Framework 4.x):

    build.cmd

It produces `bin\DoorCardsReader.exe` (a 32-bit Windows program: the Jet 4 provider that opens `.mdb` files exists only as 32-bit).
The source is ASCII only, in `src\`. `build.cmd <path>` builds to another path.

### The zip the hotel system hands out

The hotel system's **Download reader** button serves `resources\door-cards\DoorCardsReader.zip` (the exe and `package\INSTALL.txt`).
That zip is **committed**, so a deploy carries it. Run

    package.cmd

after **every** change in `src\` or `package\INSTALL.txt` (it builds into `obj\package`, so it also works while `bin\DoorCardsReader.exe` is open
or locked) and commit the new zip together with the change. A zip older than the source means hotels install the old program. The program is not
code-signed, so Windows may say "unknown publisher" (INSTALL.txt tells people to choose *More info* and *Run anyway*).

### Test

    start /wait bin\DoorCardsReader.exe --selftest

Runs about 35 checks and prints PASS / FAIL / SKIP for each (exit code 0 only if nothing failed). It never touches `C:\ProgramData`
(it works in a temporary folder) and never makes a network connection except to a stub on `127.0.0.1` that it starts itself.
The database checks create a throw-away `.mdb` with fake rows by running `tests\make-test-db.ps1` in **32-bit PowerShell**
(`C:\Windows\SysWOW64\WindowsPowerShell\v1.0\powershell.exe`, ADOX + Jet 4). When that is not available they print SKIP with the reason.
`tests\hold-db-open.ps1` keeps that fake database open from another process (shared, with an uncommitted change, or exclusive).
`tests\stub-server.ps1` is a small fake hotel server for trying `--once` by hand.

The server's own test (`tests/Feature/Sheet/DoorCardsTest.php`, `test_the_readers_own_payload_is_accepted_as_it_is`) posts
`tests/Fixtures/doorcards-snapshot.json`, which is a real `--once --dump` of the throw-away database. When the payload changes,
regenerate it: make a database with `tests\make-test-db.ps1 -OutPath <file>` (32-bit PowerShell), save settings for it with
`--save-config --server https://hotel.example.test --db <file> --config-dir <folder>` (token in `DOORCARDS_TOKEN`), run
`--once --dump <json> --config-dir <folder>`, put `FRONTDESK` as the `computer`, and copy the file over the fixture.

### Command line

| Command | What it does |
| --- | --- |
| *(no arguments)* | From the Service Control Manager: runs as the service. From a person: opens the setup screen. |
| `--setup` | Setup screen (relaunches itself elevated when the settings folder is the default one). |
| `--once [--dump file]` | One poll in the console. `--dump` writes the JSON that would be sent to a file and sends nothing. Exit code 0 ok, 1 database problem, 2 server problem, 3 settings problem. |
| `--selftest` | The built-in checks. |
| `--install` / `--uninstall` | Create/start or stop/delete the service with `sc.exe` (relaunches itself elevated). Add `--dry-run` to only print the `sc.exe` commands. |
| `--save-config --server <https-url> --db <file>` | Save the settings without the screen. The token comes from the environment variable `DOORCARDS_TOKEN` and the optional database password from `DOORCARDS_DB_PASSWORD` (never from the command line). |
| `--config-dir <folder>` | Where `config.dat` and `logs\` live. Default `C:\ProgramData\DoorCardsReader`; the environment variable `DOORCARDS_CONFIG_DIR` also works. A service installed with a non-default folder keeps it in its command line. |
| `--setup-snapshot <png>` | Hidden: draws the setup screen into a picture (layout check). |

From a command prompt use `start /wait DoorCardsReader.exe ...` so that the prompt waits for the program and the text appears
(it is a Windows-subsystem program that attaches to the console of its parent).

### How the read-only rule is enforced

- The connection string has `Mode=Read` (and `OLE DB Services=-4`, so closing the connection really closes the file).
- Every SQL statement passes `ReadOnlyGuard.Check` before it is executed (`BtlockReader.Command` is the only place that creates a command).
  Only `SELECT <allow-listed columns> FROM issuedcards|doors`, `SELECT COUNT(*) FROM <those tables>` and the schema probe
  `SELECT * FROM <those tables> WHERE 1=0` get through. Anything else throws and nothing runs.
- Only these columns are read: `issuedcards` card_no, card_type, door_id, begin_time, end_time, card_status, issuer_id, issued_time,
  disabler_id, disabled_time, computer_name; `doors` door_id, door_name. Column names are matched case-insensitively and
  a missing one is reported by name. Two more `issuedcards` columns are read **only when the table has them**: `inner_doors` and
  `common_doors` (the text lists of the other doors a card opens, used to recognise master cards). Without them the reader works exactly
  as before and sends `null` for both; they are never a reason to stop.
- The 60-day window is applied in memory after the plain SELECT, so the guard stays a pure allow-list (no parameters, no WHERE).

### Behaviour

- Poll interval: from the ping answer (`interval_seconds`, clamped to 30-300 s, default 60). Ping at start and every 30 minutes.
- Each cycle: read the database (3 attempts, 2 s and 4 s apart), build the payload, compute a SHA-1 fingerprint of the sorted doors and cards,
  send when it changed, otherwise a heartbeat after 5 minutes of silence. More than 2000 cards go in several requests (`part`/`parts`);
  the fingerprint advances only when all parts were accepted.
- Database problem: reported to the server as `state: "error"` at most every 5 minutes; everything is resent as soon as the database can be read again.
- Server problem or timeout (15 s): the data is kept and sent again next cycle; logged once per change, not every cycle.
  401/403: logged, then one attempt every 5 minutes. 422: logged, the same data is not sent again.
- TLS 1.2, certificates always validated (there is no validation callback in the code), no redirects followed, plain `http://` accepted only for localhost.
- The log (`logs\reader.log`) rotates at 1 MB and keeps 5 files. Secrets are never written; a scrubber replaces any registered secret by `***` as a second line of defence.

### Files

    src\*.cs                Program, Log (+ Out), Config (DPAPI), ReadOnlyGuard, BtlockReader, Payload (+ dates, JSON),
                            ServerClient, PollLoop, ReaderService, SetupForm, Installer (+ elevation), SelfTest
    src\app.manifest        asInvoker (never requireAdministrator)
    build.cmd               compiles src\*.cs to bin\DoorCardsReader.exe
    tests\*.ps1             make-test-db, hold-db-open, stub-server (test helpers, 32-bit PowerShell for the first two)
    CONTRACT.md             the HTTP contract with the server
