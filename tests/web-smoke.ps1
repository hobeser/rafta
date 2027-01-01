param([string]$Php = 'php')
$ErrorActionPreference = 'Stop'
$ProgressPreference = 'SilentlyContinue'
$root = Split-Path -Parent $PSScriptRoot
$tmp = Join-Path ([IO.Path]::GetTempPath()) ('rafta-smoke-' + [guid]::NewGuid().ToString('N'))
New-Item -ItemType Directory -Path $tmp | Out-Null
$oldDb = $env:RAFTA_DB; $oldTmp = $env:TMP; $oldTemp = $env:TEMP
$env:RAFTA_DB = Join-Path $tmp 'test.sqlite'
$env:TMP = $tmp; $env:TEMP = $tmp
$listener = [Net.Sockets.TcpListener]::new([Net.IPAddress]::Loopback, 0)
$listener.Start(); $port = $listener.LocalEndpoint.Port; $listener.Stop()
$base = "http://127.0.0.1:$port/index.php"
$proc = $null
function Token($response) {
    $m = [regex]::Match([string]$response.Content, 'name="csrf" value="([a-f0-9]+)"')
    if (!$m.Success) { throw 'No CSRF token found' }
    $m.Groups[1].Value
}
function Assert($condition, [string]$message) {
    if (!$condition) { throw "FAIL: $message" }
    Write-Output "PASS: $message"
}
try {
    $proc = Start-Process -FilePath $Php -ArgumentList @('-d', ('session.save_path="' + $tmp + '"'), '-S', "127.0.0.1:$port", '-t', 'public') -WorkingDirectory $root -WindowStyle Hidden -RedirectStandardOutput (Join-Path $tmp 'stdout.log') -RedirectStandardError (Join-Path $tmp 'stderr.log') -PassThru
    $admin = New-Object Microsoft.PowerShell.Commands.WebRequestSession
    $staff = New-Object Microsoft.PowerShell.Commands.WebRequestSession
    $anon = New-Object Microsoft.PowerShell.Commands.WebRequestSession
    $setup = $null
    for ($i=0; $i -lt 25; $i++) {
        try { $setup = Invoke-WebRequest -Uri "$base`?lang=en" -WebSession $admin -UseBasicParsing -TimeoutSec 2; break }
        catch { Start-Sleep -Milliseconds 150 }
    }
    Assert ($null -ne $setup -and $setup.Content -match 'First-time setup') 'fresh installation'
    $pass = [guid]::NewGuid().ToString('N')
    $null = Invoke-WebRequest -Uri "$base`?lang=en" -WebSession $admin -UseBasicParsing -Method Post -Body @{csrf=(Token $setup);store='Rafta synthetic test';branches='Main';currency='TRY';username='testadmin';password=$pass}
    $settings = Invoke-WebRequest -Uri "$base`?p=settings" -WebSession $admin -UseBasicParsing
    Assert ($settings.Content -match 'Download backup') 'admin sees backup button'
    $staffPass = [guid]::NewGuid().ToString('N')
    $null = Invoke-WebRequest -Uri "$base`?p=settings" -Method Post -WebSession $admin -UseBasicParsing -Body @{csrf=(Token $settings);do='user';username='teststaff';password=$staffPass;role='staff';branch='1'}
    $settings = Invoke-WebRequest -Uri "$base`?p=settings" -WebSession $admin -UseBasicParsing
    $file = Join-Path $tmp 'download.sqlite'
    $download = Invoke-WebRequest -Uri "$base`?p=settings" -Method Post -WebSession $admin -UseBasicParsing -Body @{csrf=(Token $settings);do='backup'} -OutFile $file -PassThru
    Assert ($download.Headers['Content-Type'] -match 'application/vnd.sqlite3' -and $download.Headers['Content-Disposition'] -match 'rafta-backup-.*\.sqlite') 'admin receives an SQLite attachment'
    $env:RAFTATEST_COPY = $file
    $integrity = & $Php -r '$d=new PDO("sqlite:".getenv("RAFTATEST_COPY")); echo $d->query("PRAGMA integrity_check")->fetchColumn()."|".$d->query("SELECT COUNT(*) FROM users")->fetchColumn();'
    Assert ($integrity -eq 'ok|2') 'download integrity and synthetic accounts'
    $bad = Invoke-WebRequest -Uri "$base`?p=settings" -Method Post -WebSession $admin -UseBasicParsing -Body @{csrf='bad';do='backup'}
    Assert ($bad.Headers['Content-Type'] -notmatch 'sqlite') 'invalid CSRF cannot download backup'
    $login = Invoke-WebRequest -Uri "$base`?p=login&lang=en" -WebSession $staff -UseBasicParsing
    $null = Invoke-WebRequest -Uri "$base`?p=login" -WebSession $staff -UseBasicParsing -Method Post -Body @{csrf=(Token $login);username='teststaff';password=$staffPass}
    $staffHome = Invoke-WebRequest -Uri "$base`?p=home" -WebSession $staff -UseBasicParsing
    Assert ($staffHome.Content -notmatch 'Sign in') 'staff session is authenticated'
    $bad = Invoke-WebRequest -Uri "$base`?p=settings" -Method Post -WebSession $staff -UseBasicParsing -Body @{csrf=(Token $staffHome);do='backup'}
    Assert ($bad.Headers['Content-Type'] -notmatch 'sqlite') 'staff cannot download backup'
    $a = Invoke-WebRequest -Uri "$base`?p=login&lang=en" -WebSession $anon -UseBasicParsing
    $bad = Invoke-WebRequest -Uri "$base`?p=settings" -Method Post -WebSession $anon -UseBasicParsing -Body @{csrf=(Token $a);do='backup'}
    Assert ($bad.Headers['Content-Type'] -notmatch 'sqlite') 'anonymous user cannot download backup'
    Assert (@(Get-ChildItem -LiteralPath $tmp -Filter 'rafta-backup-*' -File).Count -eq 0) 'temporary snapshot is deleted'
} catch {
    if (Test-Path -LiteralPath (Join-Path $tmp 'stderr.log')) { Get-Content -LiteralPath (Join-Path $tmp 'stderr.log') -Tail 20 }
    throw
} finally {
    if ($proc) { if (!$proc.HasExited) { Stop-Process -Id $proc.Id -Force }; $proc.WaitForExit() }
    $env:RAFTA_DB = $oldDb; $env:TMP = $oldTmp; $env:TEMP = $oldTemp; $env:RAFTATEST_COPY = $null
    $resolved = (Resolve-Path -LiteralPath $tmp).Path
    if ($resolved -eq $tmp -and (Split-Path -Leaf $resolved) -like 'rafta-smoke-*') {
        Get-ChildItem -LiteralPath $resolved -File | Remove-Item -Force
        Remove-Item -LiteralPath $resolved
    }
}
