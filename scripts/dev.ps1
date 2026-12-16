# Starts RedLine locally at http://localhost:8000 using PHP's built-in web server.
#   pwsh scripts/dev.ps1            start (seeds a demo course the first time)
#   pwsh scripts/dev.ps1 -Reset     wipe the local database and uploads, reseed, then start
param([switch]$Reset, [int]$Port = 8000)
$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent $PSScriptRoot

$php = (Get-Command php -ErrorAction SilentlyContinue).Source
if (-not $php) {
    $php = Get-ChildItem "$env:LOCALAPPDATA\Microsoft\WinGet\Packages" -Recurse -Filter php.exe -ErrorAction SilentlyContinue |
        Select-Object -First 1 -ExpandProperty FullName
}
if (-not $php) { throw 'PHP 8.2+ was not found. Install it with: winget install PHP.PHP.8.3' }
$ext = Join-Path (Split-Path $php) 'ext'

# Run without a php.ini so the settings are the same on every machine.
$phpArgs = @('-n', "-d", "extension_dir=$ext", '-d', 'extension=pdo_sqlite', '-d', 'extension=fileinfo',
    '-d', 'extension=mbstring', '-d', 'extension=openssl', '-d', 'upload_max_filesize=50M', '-d', 'post_max_size=210M',
    '-d', 'max_file_uploads=10', '-d', 'memory_limit=256M', '-d', 'display_errors=stderr')

if ($Reset) { & $php @phpArgs (Join-Path $root 'scripts/seed.php') --reset }
elseif (-not (Test-Path (Join-Path $root 'storage/redline.sqlite'))) { & $php @phpArgs (Join-Path $root 'scripts/seed.php') }

Write-Host "RedLine running at http://localhost:$Port  (Ctrl+C to stop)"
& $php @phpArgs -S "localhost:$Port" -t (Join-Path $root 'public') (Join-Path $root 'public/index.php')
