param(
    [switch]$DebugBuild
)

$ErrorActionPreference = "Stop"

$project = Split-Path -Parent $PSScriptRoot
if ($env:OS -ne "Windows_NT") {
    throw "Goi nay can build tren Windows."
}

$buildProfile = if ($DebugBuild) { "dev" } else { "release" }
$targetProfile = if ($DebugBuild) { "debug" } else { "release" }

$phpCmd = if ($env:PHP_EXECUTABLE) { $env:PHP_EXECUTABLE } else { "php" }
$phpBinary = (Get-Command $phpCmd -ErrorAction Stop).Source
& $phpBinary -n -r "exit(PHP_VERSION_ID >= 80200 ? 0 : 1);"
if ($LASTEXITCODE -ne 0) {
    throw "Can PHP 8.2 tro len. Hien tai: $phpBinary"
}
$phpDir = Split-Path -Parent $phpBinary

Write-Host "Building git-gui-desktop.exe ($buildProfile)..."
cargo build --locked --profile $buildProfile `
    --manifest-path "$project\src-tauri\Cargo.toml" `
    --target-dir "$project\src-tauri\target"
if ($LASTEXITCODE -ne 0) {
    throw "cargo build that bai."
}

$output = Join-Path $project "output"
$packageName = "git-gui-windows-x86_64"
$root = Join-Path $output $packageName
$zipPath = Join-Path $output "$packageName.zip"

if (Test-Path $root) { Remove-Item -Recurse -Force $root }
if (Test-Path $zipPath) { Remove-Item -Force $zipPath }

New-Item -ItemType Directory -Force -Path `
    (Join-Path $root "app\backend"), `
    (Join-Path $root "app\desktop"), `
    (Join-Path $root "runtime\php") | Out-Null

$exeSource = Join-Path $project "src-tauri\target\$targetProfile\git-gui-desktop.exe"
Copy-Item -Force $exeSource (Join-Path $root "git-gui-desktop.exe")

# Copy full PHP directory so DLLs and extensions work standalone on Windows.
Copy-Item -Recurse -Force (Join-Path $phpDir "*") (Join-Path $root "runtime\php")
$phpIni = Join-Path $root "runtime\php\php.ini"
if (-not (Test-Path $phpIni)) {
    "; Runtime PHP cua Git GUI" | Set-Content -Encoding UTF8 $phpIni
}

Copy-Item -Recurse -Force (Join-Path $project "backend\src") (Join-Path $root "app\backend\src")
Copy-Item -Recurse -Force (Join-Path $project "backend\config") (Join-Path $root "app\backend\config")
Copy-Item -Force (Join-Path $project "backend\router.php") (Join-Path $root "app\backend\router.php")
Copy-Item -Recurse -Force (Join-Path $project "frontend") (Join-Path $root "app\frontend")
Copy-Item -Force (Join-Path $project "desktop\router.php") (Join-Path $root "app\desktop\router.php")
Copy-Item -Force (Join-Path $project "composer.json") (Join-Path $root "app\composer.json")
Copy-Item -Force (Join-Path $project "composer.lock") (Join-Path $root "app\composer.lock")
Copy-Item -Force (Join-Path $project "LICENSE") (Join-Path $root "LICENSE")

Write-Host "Installing production Composer autoload..."
composer install --working-dir="$root\app" --no-dev --no-interaction --no-progress --optimize-autoloader
if ($LASTEXITCODE -ne 0) {
    throw "composer install that bai."
}

Compress-Archive -Path $root -DestinationPath $zipPath -Force
Write-Host "Da dong goi xong:"
Write-Host "  Folder: $root"
Write-Host "  Zip:    $zipPath"
