<#
  hold-db-open.ps1 - test helper: keeps a throwaway .mdb open from ANOTHER process, to prove the reader copes with it.
  Only ever use it on a database made by make-test-db.ps1. 32-bit PowerShell only.

    -Mode Shared         opens read/write, share deny none (like BTLock normally does)
    -Mode SharedWithTx   same, plus an uncommitted change inside a transaction (rolled back on release)
    -Mode Exclusive      opens exclusively (nobody else can open the file)

  It creates -ReadyFile when the database is open, and closes it when -ReleaseFile appears (or after -MaxSeconds).
#>
param(
    [Parameter(Mandatory = $true)][string]$DbPath,
    [string]$Mode = 'Shared',
    [Parameter(Mandatory = $true)][string]$ReadyFile,
    [Parameter(Mandatory = $true)][string]$ReleaseFile,
    [string]$Password = '',
    [int]$MaxSeconds = 90
)

$ErrorActionPreference = 'Stop'
if ([IntPtr]::Size -ne 4) { Write-Error 'Use 32-bit PowerShell.'; exit 2 }

$pw = ''
if ($Password -ne '') { $pw = "Jet OLEDB:Database Password=$Password;" }
$share = 'Share Deny None'
if ($Mode -eq 'Exclusive') { $share = 'Share Exclusive' }
$cs = "Provider=Microsoft.Jet.OLEDB.4.0;Data Source=$DbPath;Mode=$share;$pw"

$conn = New-Object -ComObject ADODB.Connection
$conn.Open($cs)
$inTx = $false
try {
    if ($Mode -eq 'SharedWithTx') {
        $null = $conn.BeginTrans()
        $inTx = $true
        $conn.Execute("UPDATE issuedcards SET card_desc = 'TEST-UNCOMMITTED' WHERE card_no = 850732408") | Out-Null
    }
    Set-Content -Path $ReadyFile -Value 'ready' -Encoding ASCII
    $deadline = (Get-Date).AddSeconds($MaxSeconds)
    while (-not (Test-Path $ReleaseFile) -and (Get-Date) -lt $deadline) { Start-Sleep -Milliseconds 200 }
} finally {
    if ($inTx) { try { $conn.RollbackTrans() } catch { } }
    $conn.Close()
    [void][System.Runtime.InteropServices.Marshal]::ReleaseComObject($conn)
}
exit 0
