<#
  make-test-db.ps1 - creates a THROWAWAY Access (.mdb, Jet 4) database with fake BTLock-like data.

  It contains only the two tables the reader is allowed to look at (doors, issuedcards), with fake rows.
  It never reads or copies a real BTLock database.

  Must run in 32-bit PowerShell (the Jet 4 provider exists only in 32-bit):
    C:\Windows\SysWOW64\WindowsPowerShell\v1.0\powershell.exe -NoProfile -ExecutionPolicy Bypass -File make-test-db.ps1 -OutPath C:\temp\test.mdb

  Parameters
    -OutPath        where to create the file (an existing file is replaced)
    -Password       optional database password (Jet OLEDB:Database Password)
    -MissingColumn  leave this column out of issuedcards (to test the "missing column" message)
    -BaseDate       "today" for the relative dates (default: the current date)

  Expected content (for the default variant):
    doors:        7 rows (004002/"4002", 004003, 004004, 004005, 004006 without cards, 005001 with an accent in its name,
                          005002 with a NULL name)
    issuedcards:  8 rows, 6 of them inside the 60-day window:
      850732408  G  004002  issued by "rec", ends BaseDate+9d 12:30:00   (valid, normal)
      850732409  G  004003  issued by "MIT"
      850732410  G  004004  disabled by "rec", status 3
      850732411  G  004005  all dates NULL                              (outside the window: not sent)
      850732412  G  004002  only issued_time set, begin/end NULL
      850700001  G  004002  old card, everything 100+ days ago          (outside the window: not sent)
      850700002  G  004003  old end time but disabled 5 days ago by "MIT"
      850732413  S  NULL    staff card without a door, long validity
#>
param(
    [Parameter(Mandatory = $true)][string]$OutPath,
    [string]$Password = '',
    [string]$MissingColumn = '',
    [datetime]$BaseDate = (Get-Date).Date
)

$ErrorActionPreference = 'Stop'

if ([IntPtr]::Size -ne 4) {
    Write-Error 'Run this script with 32-bit PowerShell (C:\Windows\SysWOW64\WindowsPowerShell\v1.0\powershell.exe).'
    exit 2
}

$OutPath = [System.IO.Path]::GetFullPath($OutPath)
$dir = [System.IO.Path]::GetDirectoryName($OutPath)
if (-not (Test-Path $dir)) { New-Item -ItemType Directory -Force $dir | Out-Null }
if (Test-Path $OutPath) { Remove-Item $OutPath -Force }
$ldb = [System.IO.Path]::ChangeExtension($OutPath, '.ldb')
if (Test-Path $ldb) { Remove-Item $ldb -Force }

$pw = ''
if ($Password -ne '') { $pw = "Jet OLEDB:Database Password=$Password;" }
$cs = "Provider=Microsoft.Jet.OLEDB.4.0;Data Source=$OutPath;$pw"

try {
    $cat = New-Object -ComObject ADOX.Catalog
} catch {
    Write-Error 'ADOX is not available on this PC.'
    exit 3
}
$null = $cat.Create($cs)
[void][System.Runtime.InteropServices.Marshal]::ReleaseComObject($cat)

function D([int]$days, [string]$time) {
    # Jet date literal built from BaseDate + days at a given time
    $d = $BaseDate.AddDays($days).ToString('yyyy-MM-dd', [System.Globalization.CultureInfo]::InvariantCulture)
    return "#$d $time#"
}

$conn = New-Object -ComObject ADODB.Connection
$conn.Open($cs)
try {
    $conn.Execute(@'
CREATE TABLE doors (
  parent_no LONG, lock_no LONG NOT NULL, common_door SHORT, door_id TEXT(6), link_id TEXT(6), door_name TEXT(30),
  open_duratn SHORT, card_count SHORT, record_count SHORT, guest_sn LONG, guest_count LONG, room_status BYTE,
  room_type TEXT(6), door_desc TEXT(60))
'@) | Out-Null

    $cardCols = @(
        'card_type TEXT(1)', 'card_id TEXT(20)', 'card_no LONG NOT NULL', 'door_id TEXT(6)', 'inner_doors TEXT(60)',
        'common_doors TEXT(60)', 'holder_sn LONG', 'holder_no LONG', 'holder_id TEXT(20)', 'holder_name TEXT(30)',
        'time_section LONG', 'tsect_code TEXT(20)', 'wsect_code TEXT(20)', 'begin_time DATETIME', 'end_time DATETIME',
        'card_optns TEXT(20)', 'card_status BYTE', 'card_desc TEXT(60)', 'issuer_id TEXT(6)', 'issued_time DATETIME',
        'disabler_id TEXT(6)', 'disabled_time DATETIME', 'computer_name TEXT(30)')
    if ($MissingColumn -ne '') {
        $cardCols = $cardCols | Where-Object { ($_ -split ' ')[0] -ne $MissingColumn }
    }
    $conn.Execute('CREATE TABLE issuedcards (' + ($cardCols -join ', ') + ')') | Out-Null

    $e = [string][char]0xE9   # e with an accent, built without putting a non-ASCII character in this file
    $doors = @(
        @(1, "'004002'", "'4002'"),
        @(2, "'004003'", "'4003'"),
        @(3, "'004004'", "'4004'"),
        @(4, "'004005'", "'4005'"),
        @(5, "'004006'", "'4006'"),
        @(6, "'005001'", "'Caf$e bar'"),
        @(7, "'005002'", 'NULL')
    )
    foreach ($d in $doors) {
        $conn.Execute("INSERT INTO doors (lock_no, door_id, door_name, door_desc) VALUES ($($d[0]), $($d[1]), $($d[2]), 'FAKE-DOOR-DESC')") | Out-Null
    }

    # card_no, type, door, begin, end, status, issuer, issued, disabler, disabled, computer, fake holder name
    $cards = @(
        @(850732408, "'G'", "'004002'", (D -1 '10:03:00'), (D 9 '12:30:00'), '0', "'rec'", (D -1 '10:33:32'), 'NULL', 'NULL', "'FRONTDESK'", 'FAKE-HOLDER-ONE'),
        @(850732409, "'G'", "'004003'", (D 0 '11:00:00'), (D 3 '12:00:00'), '0', "'MIT'", (D 0 '11:05:10'), 'NULL', 'NULL', "'FRONTDESK'", 'FAKE-HOLDER-TWO'),
        @(850732410, "'G'", "'004004'", (D -2 '09:00:00'), (D 5 '12:00:00'), '3', "'rec'", (D -2 '09:10:00'), "'rec'", (D 0 '08:15:00'), "'FRONTDESK'", 'FAKE-HOLDER-THREE'),
        @(850732411, "'G'", "'004005'", 'NULL', 'NULL', '0', 'NULL', 'NULL', 'NULL', 'NULL', "'FRONTDESK'", 'FAKE-HOLDER-FOUR'),
        @(850732412, "'G'", "'004002'", 'NULL', 'NULL', '0', "'rec'", (D -1 '15:00:00'), 'NULL', 'NULL', "'FRONTDESK'", 'FAKE-HOLDER-FIVE'),
        @(850700001, "'G'", "'004002'", (D -130 '12:00:00'), (D -120 '12:00:00'), '0', "'rec'", (D -131 '11:00:00'), 'NULL', 'NULL', "'FRONTDESK'", 'FAKE-HOLDER-OLD'),
        @(850700002, "'G'", "'004003'", (D -100 '12:00:00'), (D -90 '12:00:00'), '3', "'rec'", (D -100 '11:00:00'), "'MIT'", (D -5 '10:00:00'), "'FRONTDESK'", 'FAKE-HOLDER-SIX'),
        @(850732413, "'S'", 'NULL', (D -30 '00:00:00'), (D 300 '23:59:00'), '0', "'MIT'", (D -30 '08:00:00'), 'NULL', 'NULL', "'FRONTDESK'", 'FAKE-STAFF')
    )
    # the doors a card opens besides its own (inner_doors, common_doors): only the fake staff card has any
    $lists = @{ 850732413 = @("'004002,004003,004004'", "'005001'") }
    foreach ($c in $cards) {
        $inner = 'NULL'; $common = 'NULL'
        if ($lists.ContainsKey([int]$c[0])) { $inner = $lists[[int]$c[0]][0]; $common = $lists[[int]$c[0]][1] }
        $names = @('card_no', 'card_type', 'door_id', 'begin_time', 'end_time', 'card_status', 'issuer_id', 'issued_time', 'disabler_id', 'disabled_time', 'computer_name', 'holder_name', 'card_id', 'holder_id', 'inner_doors', 'common_doors')
        $vals = @($c[0], $c[1], $c[2], $c[3], $c[4], $c[5], $c[6], $c[7], $c[8], $c[9], $c[10], "'$($c[11])'", "'FAKE-CID'", "'FAKE-HID'", $inner, $common)
        $pairs = @()
        for ($i = 0; $i -lt $names.Count; $i++) {
            if ($names[$i] -ne $MissingColumn) { $pairs += , @($names[$i], $vals[$i]) }
        }
        $sql = 'INSERT INTO issuedcards (' + (($pairs | ForEach-Object { $_[0] }) -join ', ') + ') VALUES (' + (($pairs | ForEach-Object { $_[1] }) -join ', ') + ')'
        $conn.Execute($sql) | Out-Null
    }
} finally {
    $conn.Close()
    [void][System.Runtime.InteropServices.Marshal]::ReleaseComObject($conn)
}

Write-Output "Created $OutPath"
exit 0
