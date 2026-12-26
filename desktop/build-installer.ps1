param(
  [string]$SourceDir = "",
  [switch]$Rebuild
)

$ErrorActionPreference = "Stop"
$repoRoot = Split-Path -Parent $PSScriptRoot
if ([string]::IsNullOrWhiteSpace($SourceDir)) {
  $SourceDir = Join-Path $repoRoot "output\git-gui-windows-x86_64"
}
$SourceDir = [System.IO.Path]::GetFullPath($SourceDir).TrimEnd('\')

if ($Rebuild -or -not (Test-Path $SourceDir)) {
  Write-Host "Dang dong goi thu muc nguon bang package-windows.ps1..." -ForegroundColor Cyan
  & powershell.exe -NoProfile -ExecutionPolicy Bypass -File (Join-Path $PSScriptRoot "package-windows.ps1")
  if ($LASTEXITCODE -ne 0) { throw "package-windows.ps1 that bai (exit code $LASTEXITCODE)." }
  $SourceDir = [System.IO.Path]::GetFullPath((Join-Path $repoRoot "output\git-gui-windows-x86_64")).TrimEnd('\')
}

$required = @(
  "git-gui-desktop.exe",
  "runtime\php\php.exe",
  "runtime\git\cmd\git.exe"
)
foreach ($rel in $required) {
  $full = Join-Path $SourceDir $rel
  if (-not (Test-Path $full)) {
    throw "Thieu file bat buoc trong goi nguon: $full"
  }
}

$isccCandidates = @(
  (Get-Command ISCC.exe -ErrorAction SilentlyContinue | Select-Object -ExpandProperty Source),
  (Join-Path ${env:ProgramFiles(x86)} "Inno Setup 6\ISCC.exe"),
  (Join-Path $env:ProgramFiles "Inno Setup 6\ISCC.exe"),
  (Join-Path $env:LOCALAPPDATA "Programs\Inno Setup 6\ISCC.exe")
) | Where-Object { $_ -and (Test-Path $_) }

$iscc = $isccCandidates | Select-Object -First 1
if (-not $iscc) {
  throw "Chua cai Inno Setup 6. Chay: winget install --id JRSoftware.InnoSetup -e"
}

Write-Host "SourceDir: $SourceDir" -ForegroundColor Gray
Write-Host "ISCC     : $iscc" -ForegroundColor Gray
& $iscc "/DSourceDir=$SourceDir" (Join-Path $PSScriptRoot "installer.iss")
if ($LASTEXITCODE -ne 0) { throw "Bien dich Inno Setup that bai (exit code $LASTEXITCODE)." }

$outFile = Join-Path $repoRoot "output\Git-GUI-Setup-x86_64.exe"
if (Test-Path $outFile) {
  $mb = [math]::Round((Get-Item $outFile).Length / 1MB, 2)
  Write-Host "`nXong! Da tao bo cai: $outFile ($mb MB)" -ForegroundColor Green
}
