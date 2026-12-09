; Instalador de TV UMSA Lab (Inno Setup). Lo compila construir.ps1, que define Etapa, Salida y Nombre.
[Setup]
AppId={{6E2C1B7A-3F54-4C0E-9B6D-7A1E5D2F8C41}
AppName=TV UMSA Lab
AppVersion=1.0
AppPublisher=TV UMSA
DefaultDirName={sd}\TVUMSALab
DisableDirPage=no
DisableProgramGroupPage=yes
DefaultGroupName=TV UMSA Lab
PrivilegesRequired=lowest
ArchitecturesAllowed=x64compatible
ArchitecturesInstallIn64BitMode=x64compatible
MinVersion=10.0
OutputDir={#Salida}
OutputBaseFilename={#Nombre}
Compression=lzma2/max
SolidCompression=yes
WizardStyle=modern
UninstallDisplayIcon={app}\TVUMSALab.exe
SetupIconFile={#Icono}

[Languages]
Name: "es"; MessagesFile: "compiler:Languages\Spanish.isl"

[Tasks]
Name: "escritorio"; Description: "Crear un icono en el escritorio"

[Files]
Source: "{#Etapa}\paquete\*"; DestDir: "{app}"; Flags: ignoreversion recursesubdirs createallsubdirs
; Datos recolectados y cookies: una reinstalación no los pisa y desinstalar no los borra.
Source: "{#Etapa}\datos_app\*"; DestDir: "{app}\app"; Flags: onlyifdoesntexist uninsneveruninstall recursesubdirs createallsubdirs

[Icons]
Name: "{group}\TV UMSA Lab"; Filename: "{app}\TVUMSALab.exe"
Name: "{userdesktop}\TV UMSA Lab"; Filename: "{app}\TVUMSALab.exe"; Tasks: escritorio

[Run]
Filename: "{app}\TVUMSALab.exe"; Description: "Abrir TV UMSA Lab ahora"; Flags: nowait postinstall skipifsilent

[UninstallRun]
Filename: "{app}\TVUMSALab.exe"; Parameters: "--detener"; RunOnceId: "detener"

[Code]
// Antes de actualizar una instalación abierta, se apaga bien la base de datos.
function PrepareToInstall(var NeedsRestart: Boolean): String;
var
  Codigo: Integer;
begin
  Result := '';
  if FileExists(ExpandConstant('{app}\TVUMSALab.exe')) then
    Exec(ExpandConstant('{app}\TVUMSALab.exe'), '--detener', '', SW_HIDE, ewWaitUntilTerminated, Codigo);
end;

procedure CurUninstallStepChanged(Paso: TUninstallStep);
begin
  if (Paso = usPostUninstall) and not UninstallSilent then
    MsgBox('Tus datos y respaldos se conservaron en la carpeta de instalación.' + #13#10 +
      'Bórrala a mano solo si ya no los necesitas.', mbInformation, MB_OK);
end;
