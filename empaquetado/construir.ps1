# Arma el instalador de TV UMSA Lab a partir del proyecto, el XAMPP y el Node.js de este equipo.
# Solo LEE de XAMPP y de la base de datos; todo lo nuevo se escribe en $Destino.
#
#   powershell -ExecutionPolicy Bypass -File empaquetado\construir.ps1
#   ... -SinCookies     instalador sin las cookies de Facebook (el que se puede compartir con menos riesgo)
#
# Requisitos: XAMPP con MySQL encendido, Node.js 22 o posterior, Inno Setup y git.
param(
    [switch]$SinCookies,
    [string]$Destino = 'D:\TVUMSALab_build',
    [string]$Xampp = 'C:\xampp',
    [string]$Node = 'C:\Program Files\nodejs\node.exe',
    [string]$Iscc = 'D:\TVUMSALab_build\inno\ISCC.exe',
    [int]$PuertoMysql = 3307,
    [string]$BaseDatos = 'tvumsa_tiktok'
)
$ErrorActionPreference = 'Stop'
$proyecto = Split-Path -Parent $PSScriptRoot
$csc = "$env:WINDIR\Microsoft.NET\Framework64\v4.0.30319\csc.exe"

foreach ($necesario in @($Iscc, $Node, $csc, "$Xampp\php\php.exe", "$Xampp\apache\bin\httpd.exe", "$Xampp\mysql\bin\mysqld.exe")) {
    if (-not (Test-Path -LiteralPath $necesario)) { throw "Falta: $necesario" }
}

# Carpeta nueva en cada armado; al final se borra, porque puede contener las cookies.
$etapa = Join-Path $Destino ('etapa_' + (Get-Date -Format 'yyyyMMdd_HHmmss'))
$salida = Join-Path $Destino 'salida'
New-Item -ItemType Directory -Force $etapa, $salida | Out-Null

function Copiar-Archivo([string]$origen, [string]$destinoArchivo) {
    New-Item -ItemType Directory -Force (Split-Path -Parent $destinoArchivo) | Out-Null
    Copy-Item -LiteralPath $origen -Destination $destinoArchivo -Force
}

function Reemplazar([string]$archivo, [string]$viejo, [string]$nuevo) {
    $texto = [IO.File]::ReadAllText($archivo)
    if (-not $texto.Contains($viejo)) { throw "No encuentro en $archivo : $viejo" }
    [IO.File]::WriteAllText($archivo, $texto.Replace($viejo, $nuevo), (New-Object Text.UTF8Encoding($false)))
}

try {
    Write-Host '1. PHP, Apache, MariaDB y Node.js'
    $php = "$etapa\paquete\motor\php"
    foreach ($f in 'php.exe', 'php8ts.dll', 'php8apache2_4.dll', 'libcrypto-1_1-x64.dll', 'libssl-1_1-x64.dll', 'libssh2.dll', 'nghttp2.dll', 'libsasl.dll', 'license.txt') {
        Copiar-Archivo "$Xampp\php\$f" "$php\$f"
    }
    foreach ($x in 'curl', 'fileinfo', 'mbstring', 'openssl', 'pdo_mysql') { Copiar-Archivo "$Xampp\php\ext\php_$x.dll" "$php\ext\php_$x.dll" }

    $apache = "$etapa\paquete\motor\apache"
    Copiar-Archivo "$Xampp\apache\bin\httpd.exe" "$apache\bin\httpd.exe"
    Get-ChildItem "$Xampp\apache\bin\*.dll" | Where-Object { $_.Name -notlike 'icu*' } | ForEach-Object { Copiar-Archivo $_.FullName "$apache\bin\$($_.Name)" }
    Copiar-Archivo "$Xampp\apache\bin\curl-ca-bundle.crt" "$apache\bin\curl-ca-bundle.crt"
    foreach ($m in 'access_compat', 'alias', 'authz_core', 'authz_host', 'dir', 'env', 'headers', 'log_config', 'mime', 'rewrite', 'setenvif') {
        Copiar-Archivo "$Xampp\apache\modules\mod_$m.so" "$apache\modules\mod_$m.so"
    }
    Copiar-Archivo "$Xampp\apache\conf\mime.types" "$apache\conf\mime.types"
    Copiar-Archivo "$Xampp\apache\LICENSE.txt" "$apache\LICENSE.txt"
    New-Item -ItemType Directory -Force "$apache\logs" | Out-Null

    $maria = "$etapa\paquete\motor\mariadb"
    foreach ($f in 'mysqld.exe', 'mysql.exe', 'mysqldump.exe', 'mysqladmin.exe', 'mysql_install_db.exe') { Copiar-Archivo "$Xampp\mysql\bin\$f" "$maria\bin\$f" }
    Get-ChildItem "$Xampp\mysql\bin\*.dll" | ForEach-Object { Copiar-Archivo $_.FullName "$maria\bin\$($_.Name)" }
    foreach ($carpeta in 'english', 'charsets') {
        New-Item -ItemType Directory -Force "$maria\share\$carpeta" | Out-Null
        Copy-Item "$Xampp\mysql\share\$carpeta\*" "$maria\share\$carpeta" -Recurse -Force
    }
    Get-ChildItem "$Xampp\mysql\share\*" -Include *.sql, errmsg-utf8.txt | ForEach-Object { Copiar-Archivo $_.FullName "$maria\share\$($_.Name)" }
    Copiar-Archivo "$Xampp\mysql\COPYING" "$maria\COPYING"

    Copiar-Archivo $Node "$etapa\paquete\motor\node\node.exe"

    # Bibliotecas de Visual C++ junto a cada programa, para equipos que no las tengan instaladas.
    foreach ($dll in 'vcruntime140.dll', 'vcruntime140_1.dll', 'msvcp140.dll') {
        Copiar-Archivo "$env:WINDIR\System32\$dll" "$php\$dll"
        Copiar-Archivo "$env:WINDIR\System32\$dll" "$apache\bin\$dll"
    }

    Write-Host '2. Aplicacion (solo los archivos del proyecto que estan en git)'
    $datos = @(
        'recursos/videos_info.json', 'recursos/video_ids_completo.txt', 'recursos/video_ids_meta.json', 'recursos/recoleccion_estado.json',
        'recursos/youtube/videos_info.json', 'recursos/youtube/canal.json', 'recursos/youtube/video_ids_completo.txt',
        'recursos/youtube/video_ids_meta.json', 'recursos/youtube/video_ids_fallidos.txt', 'recursos/youtube/recoleccion_estado.json',
        'recursos/facebook/posts_info.json', 'recursos/facebook/pagina.json', 'recursos/facebook/recoleccion_estado.json'
    )
    $app = "$etapa\paquete\app"
    # Los archivos de git más los nuevos que aún no se han agregado (sin los ignorados: cookies, volcados, informes).
    $archivos = & git -C $proyecto ls-files --cached --others --exclude-standard
    foreach ($a in $archivos) {
        if ($a -match '^(pruebas/|empaquetado/|\.gitignore$)' -or $datos -contains $a) { continue }
        if (Test-Path -LiteralPath "$proyecto\$a") { Copiar-Archivo "$proyecto\$a" "$app\$a" }
    }

    # Datos que se instalan solo si no existen (una actualizacion del programa no los pisa).
    foreach ($a in $datos) {
        if (Test-Path -LiteralPath "$proyecto\$a") { Copiar-Archivo "$proyecto\$a" "$etapa\datos_app\$a" }
    }
    if (-not $SinCookies) {
        Copiar-Archivo "$proyecto\recursos\facebook\cookies_fb.txt" "$etapa\datos_app\recursos\facebook\cookies_fb.txt"
    }

    Reemplazar "$app\configuracion.php" "'puerto' => 3307," "'puerto' => (int)(getenv('TVU_DB_PUERTO') ?: 3390),"
    # El mensaje de error de la base menciona XAMPP, que en el equipo del usuario no existe.
    $indice = [IO.File]::ReadAllText("$app\index.php")
    $nuevoIndice = [regex]::Replace($indice, "'No se pudo usar la base de datos .*?crear_base_datos\.sql\. %s'", "'No se pudo usar la base de datos %s (puerto %d). Cierra TV UMSA Lab y vuelve a abrirlo. %s'")
    if ($nuevoIndice -eq $indice) { throw 'No encuentro el mensaje de error de la base en index.php' }
    [IO.File]::WriteAllText("$app\index.php", $nuevoIndice, (New-Object Text.UTF8Encoding($false)))

    Write-Host '3. Datos iniciales de la base'
    $sql = "$etapa\paquete\datos_iniciales\tvumsa.sql"
    New-Item -ItemType Directory -Force (Split-Path -Parent $sql) | Out-Null
    & "$Xampp\mysql\bin\mysqldump.exe" '--host=127.0.0.1' "--port=$PuertoMysql" -uroot --single-transaction --default-character-set=utf8mb4 "--result-file=$sql" $BaseDatos
    if ($LASTEXITCODE -ne 0) { throw 'No se pudo exportar la base de datos. Enciende MySQL en XAMPP.' }
    # En la copia, ninguna actualizacion puede quedar marcada como "en curso".
    $cierre = "`n" + (@('actualizaciones', 'yt_actualizaciones', 'fb_actualizaciones' | ForEach-Object { "UPDATE $_ SET estado = 'error' WHERE estado = 'ejecutando';" }) -join "`n") + "`n"
    [IO.File]::AppendAllText($sql, $cierre, (New-Object Text.UTF8Encoding($false)))

    Write-Host '4. Programa de arranque'
    $icono = "$PSScriptRoot\TVUMSALab.ico"
    if (-not (Test-Path -LiteralPath $icono)) { throw 'Falta TVUMSALab.ico: ejecuta empaquetado\crear_icono.ps1' }
    & $csc /nologo /target:winexe /platform:x64 /codepage:65001 "/win32icon:$icono" "/out:$etapa\paquete\TVUMSALab.exe" `
        /r:System.dll /r:System.Drawing.dll /r:System.Windows.Forms.dll "$PSScriptRoot\Lanzador.cs"
    if ($LASTEXITCODE -ne 0) { throw 'No se pudo compilar el programa de arranque.' }
    Copiar-Archivo "$PSScriptRoot\LEEME.txt" "$etapa\paquete\LEEME.txt"

    Write-Host '5. Instalador'
    $nombre = if ($SinCookies) { 'Instalar_TVUMSALab_sin_cookies' } else { 'Instalar_TVUMSALab' }
    & $Iscc /Qp "/DEtapa=$etapa" "/DSalida=$salida" "/DNombre=$nombre" "/DIcono=$icono" "$PSScriptRoot\instalador.iss"
    if ($LASTEXITCODE -ne 0) { throw 'Inno Setup fallo.' }

    $exe = Get-Item "$salida\$nombre.exe"
    Write-Host ('Listo: {0} ({1:N0} MB)' -f $exe.FullName, ($exe.Length / 1MB))
}
finally {
    # Solo se borra la carpeta que este mismo armado creo.
    if (Test-Path -LiteralPath $etapa) { Remove-Item -LiteralPath $etapa -Recurse -Force }
}
