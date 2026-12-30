# TrustedPanamaStays - copia de seguridad semanal
# Guarda todas las tablas, la estructura de la base de datos y todos los archivos
# (fotos y documentos) en OneDrive\TPS-Backup. No modifica nada en Supabase.
# Lo instala y programa INSTALAR.cmd. Compatible con Windows PowerShell 5.1.
param([string]$ConfigDir = (Join-Path $env:LOCALAPPDATA 'TPS-Backup'), [switch]$SinVentana)

$ErrorActionPreference = 'Stop'
$ProgressPreference = 'SilentlyContinue'
[Net.ServicePointManager]::SecurityProtocol = [Net.ServicePointManager]::SecurityProtocol -bor [Net.SecurityProtocolType]::Tls12
$utf8 = New-Object System.Text.UTF8Encoding($false)
$inicio = Get-Date
$destino = $null
$temp = $null

function Invoke-Tps([string]$Ruta, [string]$ArchivoSalida, [hashtable]$Extra) {
    $h = @{ apikey = $script:clave; Authorization = "Bearer $($script:clave)" }
    if ($Extra) { foreach ($k in $Extra.Keys) { $h[$k] = $Extra[$k] } }
    for ($intento = 1; ; $intento++) {
        try {
            $p = @{ Uri = $script:url + $Ruta; Headers = $h; UserAgent = 'TPS-Backup/1.0'; UseBasicParsing = $true; TimeoutSec = 120 }
            if ($ArchivoSalida) { Invoke-WebRequest @p -OutFile $ArchivoSalida; return }
            return (Invoke-WebRequest @p)
        } catch {
            if ($intento -ge 5) { throw "No se pudo leer $($Ruta.Split('?')[0]): $($_.Exception.Message)" }
            Start-Sleep -Seconds ($script:espera * $intento)
        }
    }
}
function Get-Texto($Respuesta) { $utf8.GetString($Respuesta.RawContentStream.ToArray()) }

try {
    $cfg = [IO.File]::ReadAllText((Join-Path $ConfigDir 'config.json')) | ConvertFrom-Json
    $url = $cfg.url; $destino = $cfg.destino
    $espera = 15; if ($cfg.PSObject.Properties['espera']) { $espera = $cfg.espera }
    $segura = [IO.File]::ReadAllText((Join-Path $ConfigDir 'clave.txt')).Trim() | ConvertTo-SecureString
    $clave = (New-Object System.Management.Automation.PSCredential('x', $segura)).GetNetworkCredential().Password

    $dirBase = Join-Path $destino 'base-de-datos'
    $dirArch = Join-Path $destino 'archivos'
    New-Item -ItemType Directory -Force -Path $dirBase, $dirArch | Out-Null
    $temp = Join-Path ([IO.Path]::GetTempPath()) ('tps-backup-' + [Guid]::NewGuid().ToString('N'))
    New-Item -ItemType Directory -Force -Path (Join-Path $temp 'tablas') | Out-Null

    # 1. Lista de tablas, estructura y archivos
    $textoManifiesto = Get-Texto (Invoke-Tps '/rest/v1/rpc/tps_backup_manifest')
    $m = $textoManifiesto | ConvertFrom-Json
    if (-not $m.tables -or @($m.tables).Count -lt 1) { throw 'Supabase no devolvio ninguna tabla.' }
    [IO.File]::WriteAllText((Join-Path $temp '1_estructura.sql'), $m.schema_before, $utf8)
    [IO.File]::WriteAllText((Join-Path $temp '3_reglas_e_indices.sql'), $m.schema_after, $utf8)

    # 2. Datos de cada tabla, en paginas, comprobando el numero de filas
    $datos = New-Object System.IO.StreamWriter((Join-Path $temp '2_datos.sql'), $false, $utf8)
    $totalFilas = 0; $resumen = @()
    try {
        foreach ($t in $m.tables) {
            $sb = New-Object System.Text.StringBuilder
            $leidas = 0
            while ($true) {
                $r = "/rest/v1/$([Uri]::EscapeDataString($t.name))?select=*&limit=1000&offset=$leidas"
                if ($t.pk) { $r += '&order=' + $t.pk }
                $resp = Invoke-Tps $r $null @{ Prefer = 'count=exact' }
                $rango = [string]($resp.Headers['Content-Range'])
                if ($rango -notmatch '^(?:(\d+)-(\d+)|\*)/(\d+)$') { throw "Respuesta inesperada en la tabla $($t.name): '$rango'" }
                $total = [int]$Matches[3]
                if ($Matches[2]) {
                    $n = [int]$Matches[2] - [int]$Matches[1] + 1
                    $cuerpo = (Get-Texto $resp).Trim()
                    if (-not ($cuerpo.StartsWith('[') -and $cuerpo.EndsWith(']'))) { throw "Datos incompletos en la tabla $($t.name)" }
                    if ($leidas -gt 0) { [void]$sb.Append(",`n") }
                    [void]$sb.Append($cuerpo.Substring(1, $cuerpo.Length - 2))
                    $leidas += $n
                } else { $n = 0 }
                if ($leidas -ge $total) { break }
                if ($n -eq 0) { throw "La tabla $($t.name) quedo incompleta: $leidas de $total filas" }
            }
            $json = '[' + $sb.ToString() + ']'
            [IO.File]::WriteAllText((Join-Path $temp "tablas/$($t.name).json"), $json, $utf8)
            if ($leidas -gt 0) {
                if ($json.Contains('$tpsbk$')) { throw "La tabla $($t.name) contiene el separador reservado" }
                $datos.Write("insert into public.`"$($t.name)`" ($($t.columns)) overriding system value`nselect $($t.columns) from jsonb_populate_recordset(null::public.`"$($t.name)`", `$tpsbk`$$json`$tpsbk`$::jsonb);`n`n")
            }
            $totalFilas += $leidas
            $resumen += ('{0,-28} {1,7}' -f $t.name, $leidas)
        }
    } finally { $datos.Close() }
    if ($totalFilas -lt 1) { throw 'La base de datos aparece vacia. No se guardo esta copia.' }

    # 3. Archivos: solo se descargan los nuevos o cambiados. Nunca se borra ninguno.
    $nuevos = 0; $bytes = [long]0; $lista = @($m.files | Where-Object { $_ })
    $raiz = [IO.Path]::GetFullPath($dirArch) + [IO.Path]::DirectorySeparatorChar
    foreach ($f in $lista) {
        $rel = "$($f.bucket)/$($f.name)"
        $local = [IO.Path]::GetFullPath((Join-Path $dirArch $rel))
        if (-not $local.StartsWith($raiz)) { throw "Nombre de archivo no permitido: $rel" }
        $fecha = (New-Object DateTime(1970, 1, 1, 0, 0, 0, [DateTimeKind]::Utc)).AddSeconds([double]$f.updated)
        $bytes += [long]$f.size
        if (Test-Path -LiteralPath $local) {
            $i = Get-Item -LiteralPath $local
            if ($i.Length -eq $f.size -and [Math]::Abs(($i.LastWriteTimeUtc - $fecha).TotalSeconds) -le 3) { continue }
        }
        New-Item -ItemType Directory -Force -Path (Split-Path $local) | Out-Null
        $parcial = Join-Path $temp 'descarga.tmp'
        $ruta = (($rel -split '/') | ForEach-Object { [Uri]::EscapeDataString($_) }) -join '/'
        Invoke-Tps "/storage/v1/object/authenticated/$ruta" $parcial
        if ((Get-Item -LiteralPath $parcial).Length -ne $f.size) { throw "Archivo incompleto: $rel" }
        Move-Item -LiteralPath $parcial -Destination $local -Force
        (Get-Item -LiteralPath $local).LastWriteTimeUtc = $fecha
        $nuevos++
    }
    [IO.File]::WriteAllText((Join-Path $temp 'lista_de_archivos.json'), (ConvertTo-Json $lista -Depth 4), $utf8)

    # 4. Comprimir, comprobar el ZIP y solo entonces colocarlo en su sitio
    $nombre = 'TPS_' + $inicio.ToString('yyyy-MM-dd_HHmm') + '.zip'
    $zipTemp = $temp + '.zip'
    Add-Type -AssemblyName System.IO.Compression.FileSystem
    [IO.Compression.ZipFile]::CreateFromDirectory($temp, $zipTemp)
    $z = [IO.Compression.ZipFile]::OpenRead($zipTemp)
    try { $entradas = $z.Entries.Count } finally { $z.Dispose() }
    if ($entradas -lt (@($m.tables).Count + 4)) { throw 'El archivo ZIP quedo incompleto.' }
    Move-Item -LiteralPath $zipTemp -Destination (Join-Path $dirBase $nombre) -Force

    # 5. Conservar las 12 copias mas recientes y ademas una por mes durante 12 meses
    $copias = @(Get-ChildItem -LiteralPath $dirBase -File | Where-Object { $_.Name -match '^TPS_\d{4}-\d{2}-\d{2}_\d{4}\.zip$' } | Sort-Object Name -Descending)
    $conservar = @{}
    $copias | Select-Object -First 12 | ForEach-Object { $conservar[$_.Name] = 1 }
    $limite = $inicio.AddMonths(-12).ToString('yyyy-MM')
    $copias | Group-Object { $_.Name.Substring(4, 7) } | Where-Object { $_.Name -ge $limite } | ForEach-Object { $conservar[($_.Group | Sort-Object Name | Select-Object -First 1).Name] = 1 }
    $copias | Where-Object { -not $conservar.ContainsKey($_.Name) } | Remove-Item -Force

    $mb = [Math]::Round((Get-Item (Join-Path $dirBase $nombre)).Length / 1MB, 1)
    $texto = @("ULTIMA COPIA CORRECTA: $($inicio.ToString('dd/MM/yyyy HH:mm'))", '',
        "Base de datos: $(@($m.tables).Count) tablas, $totalFilas filas ($nombre, $mb MB)",
        "Archivos: $($lista.Count) en Supabase ($([Math]::Round($bytes / 1MB, 1)) MB), $nuevos nuevos o cambiados", '', 'Filas por tabla:') + $resumen
    [IO.File]::WriteAllText((Join-Path $destino 'ESTADO.txt'), ($texto -join "`r`n"), (New-Object System.Text.UTF8Encoding($true)))
    Write-Output ($texto[0..3] -join "`n")
    $codigo = 0
} catch {
    $codigo = 1
    $msg = $_.Exception.Message
    Write-Output "ERROR: $msg"
    try { [IO.File]::AppendAllText((Join-Path $ConfigDir 'errores.log'), "$($inicio.ToString('dd/MM/yyyy HH:mm'))  $msg`r`n", $utf8) } catch { }
    if (-not $SinVentana) {
        $aviso = "La copia de seguridad semanal de TrustedPanamaStays FALLÓ.`n`n$msg`n`nLas copias anteriores siguen guardadas. Si este aviso se repite la próxima semana, pide ayuda a Claude con este mensaje."
        try { [void](New-Object -ComObject WScript.Shell).Popup($aviso, 0, 'TPS - Copia de seguridad', 48) } catch { }
    }
} finally {
    if ($temp) { Remove-Item -LiteralPath $temp, ($temp + '.zip') -Recurse -Force -ErrorAction SilentlyContinue }
}
exit $codigo
