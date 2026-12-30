# Instala la copia de seguridad semanal de TrustedPanamaStays (ejecutar con INSTALAR.cmd)
$ErrorActionPreference = 'Stop'
try {
    $dir = Join-Path $env:LOCALAPPDATA 'TPS-Backup'
    $od = $env:OneDriveConsumer; if (-not $od) { $od = $env:OneDrive }
    if (-not $od -or -not (Test-Path -LiteralPath $od)) { throw 'No se encontró la carpeta de OneDrive en este equipo.' }
    $destino = Join-Path $od 'TPS-Backup'
    New-Item -ItemType Directory -Force -Path $dir, $destino | Out-Null

    Write-Host ''
    Write-Host 'COPIA DE SEGURIDAD SEMANAL DE TRUSTEDPANAMASTAYS' -ForegroundColor Cyan
    Write-Host ''
    Write-Host '1. Copia la clave SUPABASE_SERVICE_KEY (hPanel de Hostinger, variables de entorno).'
    Write-Host '2. No la pegues aquí: basta con tenerla copiada.'
    Write-Host ''
    [void](Read-Host 'Cuando la hayas copiado, pulsa Enter')
    $clave = ([string](Get-Clipboard -Raw)).Trim().Trim('"', "'")
    if ($clave -notmatch '^(eyJ[\w\-\.]{80,}|sb_secret_[\w\-]{20,})$') { throw 'Lo copiado no parece la clave SUPABASE_SERVICE_KEY. Cópiala y vuelve a ejecutar INSTALAR.cmd.' }

    # La clave se guarda cifrada: solo este usuario de Windows en este equipo puede leerla
    $cifrada = ConvertTo-SecureString $clave -AsPlainText -Force | ConvertFrom-SecureString
    [IO.File]::WriteAllText((Join-Path $dir 'clave.txt'), $cifrada)
    $clave = $null
    Set-Clipboard -Value ' '
    $cfg = @{ url = 'https://caqdkxukezpckqphogwl.supabase.co'; destino = $destino } | ConvertTo-Json
    [IO.File]::WriteAllText((Join-Path $dir 'config.json'), $cfg)
    Copy-Item -LiteralPath (Join-Path $PSScriptRoot 'tps-backup.ps1') -Destination $dir -Force
    Copy-Item -LiteralPath (Join-Path $PSScriptRoot 'LEEME.txt') -Destination $destino -Force

    Write-Host ''
    Write-Host 'Haciendo la primera copia. Puede tardar unos minutos...'
    $script = Join-Path $dir 'tps-backup.ps1'
    & powershell.exe -NoProfile -ExecutionPolicy Bypass -File $script -SinVentana
    if ($LASTEXITCODE -ne 0) { throw 'La primera copia falló (ver el error de arriba). No se programó nada.' }

    $accion = New-ScheduledTaskAction -Execute 'powershell.exe' -Argument "-NoProfile -WindowStyle Hidden -ExecutionPolicy Bypass -File `"$script`""
    $cuando = New-ScheduledTaskTrigger -Weekly -DaysOfWeek Monday -At '10:00'
    $opciones = New-ScheduledTaskSettingsSet -StartWhenAvailable -AllowStartIfOnBatteries -DontStopIfGoingOnBatteries -MultipleInstances IgnoreNew
    Register-ScheduledTask -TaskName 'TPS Copia de seguridad semanal' -Action $accion -Trigger $cuando -Settings $opciones -Description 'Copia semanal de TrustedPanamaStays en OneDrive\TPS-Backup' -Force | Out-Null

    Write-Host ''
    Write-Host 'LISTO. La copia se hará cada lunes a las 10:00.' -ForegroundColor Green
    Write-Host 'Si el equipo está apagado a esa hora, se hará al encenderlo.'
    Write-Host "Las copias están en: $destino"
} catch {
    Write-Host ''
    Write-Host ('ERROR: ' + $_.Exception.Message) -ForegroundColor Red
}
