param(
    [switch]$DebugBuild
)

$ErrorActionPreference = "Stop"

$project = Split-Path -Parent $PSScriptRoot
if ($env:OS -ne "Windows_NT") {
    throw "Goi nay can build tren Windows."
}
if (Get-Process git-gui-desktop -ErrorAction SilentlyContinue) {
    throw "Hay dong cua so Git GUI dang mo truoc khi dong goi lai."
}

function Copy-Tree {
    param(
        [string]$Source,
        [string]$Dest,
        [string[]]$ExcludeDirs = @()
    )
    New-Item -ItemType Directory -Force -Path $Dest | Out-Null
    $roboArgs = @($Source, $Dest, "/E", "/NFL", "/NDL", "/NJH", "/NJS", "/NP", "/R:1", "/W:1")
    if ($ExcludeDirs.Count -gt 0) {
        $roboArgs += "/XD"
        $roboArgs += $ExcludeDirs
    }
    & robocopy @roboArgs | Out-Null
    if ($LASTEXITCODE -ge 8) {
        throw "robocopy that bai ($LASTEXITCODE): $Source -> $Dest"
    }
    $global:LASTEXITCODE = 0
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

# Tim Git for Windows de nhung Portable Git
$gitExe = (Get-Command git -ErrorAction Stop | Select-Object -First 1).Source
$gitExecPath = (& $gitExe --exec-path).Trim().Replace("/", "\")
if ($LASTEXITCODE -ne 0 -or -not (Test-Path $gitExecPath)) {
    throw "Khong xac dinh duoc git --exec-path tu: $gitExe"
}
$gitVariantDir = Split-Path -Parent (Split-Path -Parent $gitExecPath)
$gitVariantName = Split-Path -Leaf $gitVariantDir
$gitRoot = Split-Path -Parent $gitVariantDir
if (-not (Test-Path (Join-Path $gitRoot "cmd\git.exe"))) {
    throw "Khong tim thay cmd\git.exe trong $gitRoot"
}

Write-Host "Building git-gui-desktop.exe ($buildProfile)..."
cargo build --profile $buildProfile `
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
    (Join-Path $root "runtime\php"), `
    (Join-Path $root "runtime\git") | Out-Null

$exeSource = Join-Path $project "src-tauri\target\$targetProfile\git-gui-desktop.exe"
Copy-Item -Force $exeSource (Join-Path $root "git-gui-desktop.exe")

# Copy full PHP directory so DLLs and extensions work standalone on Windows.
Copy-Tree -Source $phpDir -Dest (Join-Path $root "runtime\php")
$phpIni = Join-Path $root "runtime\php\php.ini"
$iniUtf8NoBom = [System.Text.UTF8Encoding]::new($false)
if (-not (Test-Path $phpIni)) {
    [System.IO.File]::WriteAllText($phpIni, "; Runtime PHP cua Git GUI`r`n", $iniUtf8NoBom)
}
$iniContent = [System.IO.File]::ReadAllText($phpIni, $iniUtf8NoBom)
if (-not $iniContent.Contains("; Git GUI analysis limits")) {
    $iniPatch = "`r`n; Git GUI analysis limits`r`n[PHP]`r`npost_max_size = 40M`r`nupload_max_filesize = 40M`r`nmemory_limit = 256M`r`nmax_execution_time = 60`r`n"
    [System.IO.File]::WriteAllText($phpIni, $iniContent + $iniPatch, $iniUtf8NoBom)
}
$iniContent = [System.IO.File]::ReadAllText($phpIni, $iniUtf8NoBom)
if (-not $iniContent.Contains("; Git GUI disable opcache")) {
    $opcachePatch = "`r`n; Git GUI disable opcache`r`nopcache.enable = 0`r`nopcache.enable_cli = 0`r`n"
    [System.IO.File]::WriteAllText($phpIni, $iniContent + $opcachePatch, $iniUtf8NoBom)
}

# Copy GitHub CLI (gh.exe) lam fallback khi may nguoi dung chua cai gh
$ghSrc = (Get-Command gh.exe -ErrorAction SilentlyContinue).Source
if (-not $ghSrc -and (Test-Path "C:\Program Files\GitHub CLI\gh.exe")) {
    $ghSrc = "C:\Program Files\GitHub CLI\gh.exe"
}
if ($ghSrc -and (Test-Path $ghSrc)) {
    $ghDestDir = Join-Path $root "runtime\gh"
    New-Item -ItemType Directory -Path $ghDestDir -Force | Out-Null
    Copy-Item -Force $ghSrc (Join-Path $ghDestDir "gh.exe")
    Write-Host "Da nhung gh.exe vao runtime\gh\gh.exe" -ForegroundColor Green
} else {
    Write-Host "Khong thay gh.exe tren may build -> bo qua nhung runtime\gh\gh.exe" -ForegroundColor Yellow
}

# Copy Portable Git (cmd, etc, ucrt64/mingw64, usr\bin, usr\ssl)
Write-Host "Dang nhung Portable Git ($gitVariantName) tu $gitRoot..."
$bundledGitRoot = Join-Path $root "runtime\git"
Copy-Tree -Source (Join-Path $gitRoot "cmd") -Dest (Join-Path $bundledGitRoot "cmd")
if (Test-Path (Join-Path $gitRoot "etc")) {
    Copy-Tree -Source (Join-Path $gitRoot "etc") -Dest (Join-Path $bundledGitRoot "etc")
}
Copy-Tree -Source $gitVariantDir -Dest (Join-Path $bundledGitRoot $gitVariantName) `
    -ExcludeDirs @("doc", "man", "info", "gtk-doc", "locale", "tcl8.6", "tk8.6", "git-gui", "gitk")
if (Test-Path (Join-Path $gitRoot "usr\bin")) {
    Copy-Tree -Source (Join-Path $gitRoot "usr\bin") -Dest (Join-Path $bundledGitRoot "usr\bin")
}
if (Test-Path (Join-Path $gitRoot "usr\ssl")) {
    Copy-Tree -Source (Join-Path $gitRoot "usr\ssl") -Dest (Join-Path $bundledGitRoot "usr\ssl")
}
if (Test-Path (Join-Path $gitRoot "LICENSE.txt")) {
    Copy-Item -Force (Join-Path $gitRoot "LICENSE.txt") (Join-Path $bundledGitRoot "LICENSE.txt")
}

# Kiem tra nhanh Git nhung hoat dong khi PATH khong co Git
$bundledGitExe = Join-Path $bundledGitRoot "cmd\git.exe"
$oldPath = $env:PATH
$oldExec = $env:GIT_EXEC_PATH
$oldTpl = $env:GIT_TEMPLATE_DIR
try {
    $env:PATH = "$env:SystemRoot\System32;$env:SystemRoot"
    $env:GIT_EXEC_PATH = (Join-Path $bundledGitRoot "$gitVariantName\libexec\git-core").Replace("\", "/")
    $env:GIT_TEMPLATE_DIR = (Join-Path $bundledGitRoot "$gitVariantName\share\git-core\templates").Replace("\", "/")
    $ver = (& $bundledGitExe --version)
    if ($LASTEXITCODE -ne 0) {
        throw "Git nhung khong chay duoc."
    }
    Write-Host "Kiem tra Git nhung (khong co Git trong PATH): $ver" -ForegroundColor Green
} finally {
    $env:PATH = $oldPath
    if ($null -eq $oldExec) { Remove-Item Env:GIT_EXEC_PATH -ErrorAction SilentlyContinue } else { $env:GIT_EXEC_PATH = $oldExec }
    if ($null -eq $oldTpl) { Remove-Item Env:GIT_TEMPLATE_DIR -ErrorAction SilentlyContinue } else { $env:GIT_TEMPLATE_DIR = $oldTpl }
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

Write-Host "Dang nen file zip (co the mat vai chuc giay)..."
Compress-Archive -Path $root -DestinationPath $zipPath -Force
$sizeMb = [math]::Round((Get-Item $zipPath).Length / 1MB, 1)
Write-Host "Da dong goi xong:" -ForegroundColor Green
Write-Host "  Folder: $root"
Write-Host "  Zip:    $zipPath ($sizeMb MB)"
