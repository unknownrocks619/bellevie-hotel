<#
  stub-server.ps1 - test helper: a tiny fake "hotel server" on localhost for the reader's contract.
  It never contacts anything outside this PC. Stop it with the process id you started it with
  (or create the -StopFile, or wait for -MaxSeconds).

    GET  /api/door-cards/ping      -> 200 {"ok":true,"name":...}
    POST /api/door-cards/snapshot  -> 200 {"ok":true,"received":N,"changed":N}
  Wrong or missing "Authorization: Bearer <Token>" -> 401 {"ok":false,"error":"bad_token"}.
  The first -FailFirst snapshot posts get 500.

  Every request is appended to -LogFile as one line of JSON: time, method, path, auth (ok/bad), body length, body.
  The token itself is never written.
#>
param(
    [Parameter(Mandatory = $true)][int]$Port,
    [Parameter(Mandatory = $true)][string]$Token,
    [Parameter(Mandatory = $true)][string]$LogFile,
    [int]$FailFirst = 0,
    [int]$IntervalSeconds = 60,
    [string]$StopFile = '',
    [int]$MaxSeconds = 600
)

$ErrorActionPreference = 'Stop'
$listener = New-Object System.Net.HttpListener
$listener.Prefixes.Add("http://127.0.0.1:$Port/")
$listener.Start()
Set-Content -Path $LogFile -Value '' -Encoding ASCII
$posts = 0
$deadline = (Get-Date).AddSeconds($MaxSeconds)

function Send-Reply($ctx, [int]$status, [string]$json) {
    $bytes = [System.Text.Encoding]::UTF8.GetBytes($json)
    $ctx.Response.StatusCode = $status
    $ctx.Response.ContentType = 'application/json'
    $ctx.Response.ContentLength64 = $bytes.Length
    $ctx.Response.OutputStream.Write($bytes, 0, $bytes.Length)
    $ctx.Response.OutputStream.Close()
}

try {
    while ((Get-Date) -lt $deadline) {
        if ($StopFile -ne '' -and (Test-Path $StopFile)) { break }
        $async = $listener.BeginGetContext($null, $null)
        while (-not $async.AsyncWaitHandle.WaitOne(300)) {
            if ((Get-Date) -ge $deadline -or ($StopFile -ne '' -and (Test-Path $StopFile))) { break }
        }
        if (-not $async.IsCompleted) { break }
        $ctx = $listener.EndGetContext($async)
        $req = $ctx.Request
        $body = ''
        if ($req.HasEntityBody) {
            $sr = New-Object System.IO.StreamReader($req.InputStream, [System.Text.Encoding]::UTF8)
            $body = $sr.ReadToEnd()
        }
        $authOk = ($req.Headers['Authorization'] -eq "Bearer $Token")
        $path = $req.Url.AbsolutePath
        $line = @{
            time   = (Get-Date).ToString('s')
            method = $req.HttpMethod
            path   = $path
            auth   = $(if ($authOk) { 'ok' } else { 'bad' })
            length = $body.Length
            body   = $body
        } | ConvertTo-Json -Compress
        Add-Content -Path $LogFile -Value $line -Encoding ASCII

        if (-not $authOk) { Send-Reply $ctx 401 '{"ok":false,"error":"bad_token"}'; continue }
        if ($req.HttpMethod -eq 'GET' -and $path -eq '/api/door-cards/ping') {
            $now = (Get-Date).ToUniversalTime().ToString('yyyy-MM-ddTHH:mm:ssZ')
            Send-Reply $ctx 200 ('{"ok":true,"name":"Front desk PC (stub)","server_time_utc":"' + $now + '","hotel_timezone":"Africa/Kinshasa","interval_seconds":' + $IntervalSeconds + '}')
        } elseif ($req.HttpMethod -eq 'POST' -and $path -eq '/api/door-cards/snapshot') {
            $posts++
            if ($posts -le $FailFirst) { Send-Reply $ctx 500 '{"ok":false,"error":"stub_failure"}'; continue }
            $n = 0
            try { $n = @((ConvertFrom-Json $body).cards).Count } catch { }
            Send-Reply $ctx 200 ('{"ok":true,"received":' + $n + ',"changed":' + $n + '}')
        } else {
            Send-Reply $ctx 404 '{"ok":false,"error":"not_found"}'
        }
    }
} finally {
    $listener.Stop()
    $listener.Close()
}
exit 0
