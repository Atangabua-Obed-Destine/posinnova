<#
  I-NNOVA POS on Windows, part 1: saves everything of an installation (XAMPP) before its drive is changed.
  Run in PowerShell as administrator:   powershell -ExecutionPolicy Bypass -File save-old.ps1 -To E:\innova-save
  It only reads the old installation.
#>
param(
    [Parameter(Mandatory = $true)][string]$To,
    [string]$App = 'C:\xampp\htdocs\posinnova',
    [string]$Mysql = 'C:\xampp\mysql\bin'
)
$ErrorActionPreference = 'Stop'
function Say($t) { Write-Host "`n== $t" -ForegroundColor Cyan }
function Die($t) { Write-Host "`nSTOP: $t" -ForegroundColor Red; exit 1 }
function EnvOf($file, $key) { $l = Select-String -Path $file -Pattern "^\s*$key\s*=(.*)$" | Select-Object -Last 1; if ($l) { $l.Matches[0].Groups[1].Value.Trim().Trim('"').Trim("'") } else { '' } }

if (-not (Test-Path "$App\.env")) { Die "No I-NNOVA POS in $App. Give its folder: -App C:\...\posinnova" }
if (-not (Test-Path "$Mysql\mysqldump.exe")) { Die "No mysqldump.exe in $Mysql. Give its folder: -Mysql C:\...\bin" }
New-Item -ItemType Directory -Force $To | Out-Null

Say 'Settings (.env)'
Copy-Item "$App\.env" "$To\env.txt" -Force

Say 'Database (MySQL must be running)'
$db = EnvOf "$App\.env" 'DB_DATABASE'; $user = EnvOf "$App\.env" 'DB_USERNAME'; $port = EnvOf "$App\.env" 'DB_PORT'; if (-not $port) { $port = '3306' }
$env:MYSQL_PWD = EnvOf "$App\.env" 'DB_PASSWORD'
& "$Mysql\mysqldump.exe" -h 127.0.0.1 -P $port -u $user --single-transaction --quick --no-tablespaces --triggers --hex-blob --max-allowed-packet=512M --default-character-set=utf8mb4 "--result-file=$To\database.sql" $db
$code = $LASTEXITCODE; $env:MYSQL_PWD = $null
if ($code -ne 0) { Die 'The database could not be saved completely (see the message above). Do NOT remove the old drive.' }
if (-not ((Get-Content "$To\database.sql" -Tail 3) -match 'Dump completed')) { Die 'The database file is not complete. Do NOT remove the old drive.' }

Say 'Pictures, logos and documents'
robocopy "$App\public\uploads" "$To\uploads" /E /R:1 /W:1 /NFL /NDL /NJH /NP | Out-Host
if ($LASTEXITCODE -ge 8) { Write-Host 'Some files could not be read (listed above). The rest is saved.' -ForegroundColor Yellow }
if (Test-Path "$App\storage\app") {
    robocopy "$App\storage\app" "$To\storage-app" /E /R:1 /W:1 /NFL /NDL /NJH /NP | Out-Host
    if ($LASTEXITCODE -ge 8) { Write-Host 'Some files could not be read (listed above). The rest is saved.' -ForegroundColor Yellow }
}
if (Test-Path "$App\storage\oauth-private.key") { Copy-Item "$App\storage\oauth-*.key" $To -Force }

Say 'Remote access (cloudflared)'
$svc = (Get-ItemProperty 'HKLM:\SYSTEM\CurrentControlSet\Services\Cloudflared' -ErrorAction SilentlyContinue).ImagePath
if ($svc) { Set-Content "$To\cloudflared-service.txt" $svc -Encoding ASCII }
$n = 0
foreach ($d in @("$env:USERPROFILE\.cloudflared", "$env:SystemRoot\System32\config\systemprofile\.cloudflared", 'C:\cloudflared', 'C:\ProgramData\cloudflared')) {
    if (Test-Path $d) {
        $n++; New-Item -ItemType Directory -Force "$To\cloudflared\$n" | Out-Null
        Get-ChildItem $d -File | Where-Object { $_.Extension -in '.yml', '.yaml', '.json', '.pem' } | Copy-Item -Destination "$To\cloudflared\$n" -Force
    }
}
if ($svc -match '--token') { Write-Host 'Tunnel key found and saved.' }
elseif ($n) { Write-Host 'Tunnel settings found and saved.' }
else { Write-Host 'No tunnel found on this computer: have the tunnel key (Cloudflare dashboard) ready.' -ForegroundColor Yellow }

$mb = [math]::Round((Get-Item "$To\database.sql").Length / 1MB, 1)
Write-Host "`nSAVED in $To  (database: $mb MB, complete)." -ForegroundColor Green
Write-Host 'Copy this folder to a second disk before you touch the old drive. It holds passwords and private data: keep it safe.'
exit 0
