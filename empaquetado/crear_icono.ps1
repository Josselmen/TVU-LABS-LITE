# Convierte el logo (PNG cuadrado) en el icono del programa (TVUMSALab.ico) con varios tamanos.
# Lo que queda fuera del circulo del logo se deja transparente para que el icono se vea redondo.
#
#   powershell -ExecutionPolicy Bypass -File empaquetado\crear_icono.ps1
param(
    [string]$Logo = "$PSScriptRoot\logo_tvu.png",
    [string]$Salida = "$PSScriptRoot\TVUMSALab.ico"
)
$ErrorActionPreference = 'Stop'
Add-Type -AssemblyName System.Drawing

$origen = [Drawing.Image]::FromFile($Logo)
if ($origen.Width -ne $origen.Height) { throw 'El logo debe ser cuadrado.' }

# Radio del circulo visible del logo (el anillo llega casi hasta el borde de la imagen).
$radio = $origen.Width * 0.496

function Nuevo-Cuadro([int]$lado) {
    $bmp = New-Object Drawing.Bitmap $lado, $lado, ([Drawing.Imaging.PixelFormat]::Format32bppArgb)
    $g = [Drawing.Graphics]::FromImage($bmp)
    $g.SmoothingMode = 'AntiAlias'
    $g.InterpolationMode = 'HighQualityBicubic'
    $g.PixelOffsetMode = 'HighQuality'
    $g.CompositingQuality = 'HighQuality'
    $g.Clear([Drawing.Color]::Transparent)
    $centro = $origen.Width / 2.0
    $camino = New-Object Drawing.Drawing2D.GraphicsPath
    # El recorte se hace sobre el logo ampliado/reducido: se calcula en coordenadas del cuadro final.
    $escala = $lado / [double]$origen.Width
    $camino.AddEllipse([single](($centro - $radio) * $escala), [single](($centro - $radio) * $escala), [single]($radio * 2 * $escala), [single]($radio * 2 * $escala))
    $g.SetClip($camino)
    $g.DrawImage($origen, 0, 0, $lado, $lado)
    $g.Dispose()
    return $bmp
}

$tamanos = 16, 24, 32, 48, 64, 128, 256
$cuadros = foreach ($t in $tamanos) {
    $bmp = Nuevo-Cuadro $t
    $ms = New-Object IO.MemoryStream
    $bmp.Save($ms, [Drawing.Imaging.ImageFormat]::Png)
    $bmp.Dispose()
    , @{ Lado = $t; Datos = $ms.ToArray() }
}
$origen.Dispose()

# Archivo .ico: cabecera, un registro por tamano y luego las imagenes (PNG, valido desde Windows Vista).
$flujo = New-Object IO.MemoryStream
$w = New-Object IO.BinaryWriter $flujo
$w.Write([uint16]0); $w.Write([uint16]1); $w.Write([uint16]$cuadros.Count)
$desplazamiento = 6 + 16 * $cuadros.Count
foreach ($c in $cuadros) {
    $lado = if ($c.Lado -ge 256) { 0 } else { $c.Lado }
    $w.Write([byte]$lado); $w.Write([byte]$lado); $w.Write([byte]0); $w.Write([byte]0)
    $w.Write([uint16]1); $w.Write([uint16]32)
    $w.Write([uint32]$c.Datos.Length); $w.Write([uint32]$desplazamiento)
    $desplazamiento += $c.Datos.Length
}
foreach ($c in $cuadros) { $w.Write($c.Datos) }
$w.Flush()
[IO.File]::WriteAllBytes($Salida, $flujo.ToArray())
'{0}: {1:N0} KB, tamanos {2}' -f $Salida, ((Get-Item $Salida).Length / 1KB), ($tamanos -join ', ')
