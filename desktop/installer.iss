#ifndef SourceDir
  #define SourceDir "..\output\git-gui-windows-x86_64"
#endif

[Setup]
AppId={{8B6E4A21-3C4F-4E91-9A7D-2F5B8C1D4E3A}
AppName=Git GUI
AppVersion=0.1.0
AppPublisher=Git-Gui Team
DefaultDirName={autopf}\Git GUI
DefaultGroupName=Git GUI
DisableProgramGroupPage=yes
PrivilegesRequired=lowest
OutputDir=..\output
OutputBaseFilename=Git-GUI-Setup-x86_64
SetupIconFile=..\src-tauri\icons\icon.ico
UninstallDisplayIcon={app}\git-gui-desktop.exe
ArchitecturesAllowed=x64compatible
ArchitecturesInstallIn64BitMode=x64compatible
Compression=lzma2
SolidCompression=yes
WizardStyle=modern
CloseApplications=yes
RestartApplications=no

[Languages]
Name: "english"; MessagesFile: "compiler:Default.isl"

[Tasks]
Name: "desktopicon"; Description: "{cm:CreateDesktopIcon}"; GroupDescription: "{cm:AdditionalIcons}"

[Files]
Source: "{#SourceDir}\*"; DestDir: "{app}"; Flags: ignoreversion recursesubdirs createallsubdirs

[Icons]
Name: "{autoprograms}\Git GUI"; Filename: "{app}\git-gui-desktop.exe"; WorkingDir: "{app}"
Name: "{autodesktop}\Git GUI"; Filename: "{app}\git-gui-desktop.exe"; WorkingDir: "{app}"; Tasks: desktopicon

[Run]
Filename: "{app}\git-gui-desktop.exe"; Description: "{cm:LaunchProgram,Git GUI}"; WorkingDir: "{app}"; Flags: nowait postinstall skipifsilent

[Code]
function HasWebView2(): Boolean;
var
  Ver: String;
begin
  Result := False;
  if RegQueryStringValue(HKLM32, 'SOFTWARE\Microsoft\EdgeUpdate\Clients\{F3017226-FE2A-4295-8BDF-00C3A9A7E4C5}', 'pv', Ver) and (Ver <> '') and (Ver <> '0.0.0.0') then
    Result := True
  else if RegQueryStringValue(HKLM64, 'SOFTWARE\Microsoft\EdgeUpdate\Clients\{F3017226-FE2A-4295-8BDF-00C3A9A7E4C5}', 'pv', Ver) and (Ver <> '') and (Ver <> '0.0.0.0') then
    Result := True
  else if RegQueryStringValue(HKCU, 'SOFTWARE\Microsoft\EdgeUpdate\Clients\{F3017226-FE2A-4295-8BDF-00C3A9A7E4C5}', 'pv', Ver) and (Ver <> '') and (Ver <> '0.0.0.0') then
    Result := True;
end;

procedure KillBundledProcesses();
var
  ResultCode: Integer;
  AppDir, PsArgs: String;
begin
  Exec(ExpandConstant('{sys}\taskkill.exe'), '/IM git-gui-desktop.exe /T /F', '', SW_HIDE, ewWaitUntilTerminated, ResultCode);
  AppDir := ExpandConstant('{app}');
  if DirExists(AppDir) then
  begin
    StringChangeEx(AppDir, '''', '''''', True);
    PsArgs := '-NoProfile -NonInteractive -WindowStyle Hidden -Command "Get-CimInstance Win32_Process | Where-Object { $_.Name -eq ''php.exe'' -and $_.ExecutablePath -and $_.ExecutablePath.StartsWith(''' + AppDir + '\'', [System.StringComparison]::OrdinalIgnoreCase) } | ForEach-Object { Stop-Process -Id $_.ProcessId -Force -ErrorAction SilentlyContinue }"';
    Exec(ExpandConstant('{sys}\WindowsPowerShell\v1.0\powershell.exe'), PsArgs, '', SW_HIDE, ewWaitUntilTerminated, ResultCode);
  end;
end;

function InitializeSetup(): Boolean;
var
  ErrCode: Integer;
begin
  if not HasWebView2() then
  begin
    if MsgBox('Microsoft Edge WebView2 Runtime was not detected on this PC.' + #13#10 +
              'Git GUI requires WebView2 Runtime to open its window.' + #13#10#13#10 +
              'Open the official Microsoft download page now?', mbConfirmation, MB_YESNO) = IDYES then
    begin
      ShellExec('open', 'https://go.microsoft.com/fwlink/p/?LinkId=2124703', '', '', SW_SHOWNORMAL, ewNoWait, ErrCode);
    end;
  end;
  Result := True;
end;

function PrepareToInstall(var NeedsRestart: Boolean): String;
begin
  KillBundledProcesses();
  Result := '';
end;

procedure CurUninstallStepChanged(CurUninstallStep: TUninstallStep);
begin
  if CurUninstallStep = usUninstall then
    KillBundledProcesses();
end;
