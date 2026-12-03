[CmdletBinding()]
param(
    [string]$XamppRoot = 'D:\xampp',
    [ValidatePattern('^[A-Za-z0-9_]+$')][string]$BaseDatabase = 'milk_tea_ms',
    [ValidatePattern('^[A-Za-z0-9_]+$')][string]$DemoDatabase = 'milk_tea_sim_20261203',
    [ValidateRange(1024,65535)][int]$BasePort = 8080,
    [ValidateRange(1024,65535)][int]$DemoPort = 8081,
    [switch]$Apply
)
$ErrorActionPreference = 'Stop'
if ($BasePort -eq $DemoPort -or $BaseDatabase -eq $DemoDatabase) { throw 'Use different ports and databases.' }
$projectRoot = (Resolve-Path (Join-Path $PSScriptRoot '..\..')).Path
$apacheRoot = Join-Path $XamppRoot 'apache'
$httpd = Join-Path $apacheRoot 'bin\httpd.exe'
$mainFile = Join-Path $apacheRoot 'conf\httpd.conf'
$siteFile = Join-Path $apacheRoot 'conf\extra\httpd-milk-tea.conf'
$work = Join-Path $projectRoot 'tmp\apache'
$logs = Join-Path $work 'logs'
New-Item -ItemType Directory -Path $logs -Force | Out-Null
$utf8 = [Text.UTF8Encoding]::new($false)
function ApachePath([string]$value) {
    if ($value.Contains('"') -or $value.Contains("`n") -or $value.Contains("`r")) { throw 'Unsupported path characters.' }
    return $value.Replace('\','/')
}
$site = [IO.File]::ReadAllText((Join-Path $PSScriptRoot 'dual-database.conf.template'))
foreach ($entry in @{
    '__PROJECT__'=(ApachePath $projectRoot); '__LOGS__'=(ApachePath $logs);
    '__BASE_DB__'=$BaseDatabase; '__DEMO_DB__'=$DemoDatabase;
    '__BASE_PORT__'=[string]$BasePort; '__DEMO_PORT__'=[string]$DemoPort
}.GetEnumerator()) { $site = $site.Replace($entry.Key,$entry.Value) }
$main = [IO.File]::ReadAllText($mainFile)
$includeLine = 'Include "conf/extra/httpd-milk-tea.conf"'
$pattern = '(?m)^[ \t]*Include[ \t]+"?conf/extra/httpd-milk-tea\.conf"?[ \t]*\r?\n?'
$cleanMain = [regex]::Replace($main,$pattern,'')
$candidateSite = Join-Path $work 'candidate-site.conf'
$candidateMain = Join-Path $work 'candidate-httpd.conf'
[IO.File]::WriteAllText($candidateSite,$site,$utf8)
[IO.File]::WriteAllText($candidateMain,$cleanMain.TrimEnd()+"`r`nInclude "+'"'+(ApachePath $candidateSite)+'"'+"`r`n",$utf8)
& $httpd -t -f $candidateMain
if ($LASTEXITCODE -ne 0) { throw 'Candidate Apache configuration failed validation; installed files were not changed.' }
if (!$Apply) {
    Write-Output "Preview validated: $candidateSite"
    Write-Output "Base: http://127.0.0.1:$BasePort/ -> $BaseDatabase"
    Write-Output "Demo: http://127.0.0.1:$DemoPort/ -> $DemoDatabase (read-only HTTP writes)"
    Write-Output 'Run with -Apply to install after a configuration backup. Restart Apache to activate.'
    exit
}
$installedMain=$cleanMain.TrimEnd()+"`r`n"+$includeLine+"`r`n"
if ([IO.File]::Exists($siteFile) -and [IO.File]::ReadAllText($siteFile) -ceq $site -and $main -ceq $installedMain) {
    Write-Output 'Already installed; no file changes.'
    exit
}
$backup = Join-Path $work ('backup-'+(Get-Date -Format 'yyyyMMdd-HHmmss')+'-'+[guid]::NewGuid().ToString('N').Substring(0,6))
New-Item -ItemType Directory -Path $backup | Out-Null
Copy-Item -LiteralPath $mainFile -Destination (Join-Path $backup 'httpd.conf')
$hadSite = Test-Path -LiteralPath $siteFile
if ($hadSite) { Copy-Item -LiteralPath $siteFile -Destination (Join-Path $backup 'httpd-milk-tea.conf') }
try {
    [IO.File]::WriteAllText($siteFile,$site,$utf8)
    [IO.File]::WriteAllText($mainFile,$installedMain,$utf8)
    & $httpd -t -f $mainFile
    if ($LASTEXITCODE -ne 0) { throw 'Installed Apache configuration failed validation.' }
} catch {
    Copy-Item -LiteralPath (Join-Path $backup 'httpd.conf') -Destination $mainFile -Force
    if ($hadSite) { Copy-Item -LiteralPath (Join-Path $backup 'httpd-milk-tea.conf') -Destination $siteFile -Force }
    else { Remove-Item -LiteralPath $siteFile }
    throw
}
@{ installed_at=(Get-Date).ToString('o'); project=$projectRoot; backup=$backup;
    base=@{url="http://127.0.0.1:$BasePort/";database=$BaseDatabase};
    demo=@{url="http://127.0.0.1:$DemoPort/";database=$DemoDatabase};
    config=$siteFile } | ConvertTo-Json -Depth 4 | Set-Content -LiteralPath (Join-Path $work 'installation.json') -Encoding UTF8
Write-Output "Installed. Configuration backup: $backup"
Write-Output 'Restart Apache from XAMPP to activate the two loopback sites.'
