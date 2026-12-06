<#
.SYNOPSIS
Starts an already prepared local Chez Lea installation, without downloading images.
.DESCRIPTION
Requires Docker Desktop with Linux containers, configured .env files, installed PHP
vendor dependencies, migrated database and previously built images. Use -Build only
when preparing/updating images with Internet access. This script does not initialize
or migrate the database, seed accounts, regenerate keys or change credentials.
.EXAMPLE
.\Start-ChezLea.ps1 -Build
.EXAMPLE
.\Start-ChezLea.ps1
#>
[CmdletBinding()]
param(
    [string]$ProjectDirectory = (Join-Path $PSScriptRoot '../../..'),
    [switch]$Build,
    [switch]$OpenBrowser,
    [ValidateRange(1, 600)][int]$DockerTimeoutSeconds = 180
)

Set-StrictMode -Version Latest
$ErrorActionPreference = 'Stop'
$root = (Resolve-Path -LiteralPath $ProjectDirectory).Path

foreach ($relative in @('docker-compose.yml', 'docker-compose.local.yml', '.docker/local/.env', '.docker/redis/.env', '.docker/postgres/.env', 'apps/api/.env', 'apps/api/vendor/autoload.php')) {
    if (-not (Test-Path -LiteralPath (Join-Path $root $relative) -PathType Leaf)) {
        throw "Installation incomplete : fichier requis absent ($relative). Preparez la configuration, les dependances et la base avant le demarrage."
    }
}
if (-not (Get-Command docker -ErrorAction SilentlyContinue)) {
    throw 'Docker est introuvable. Installez Docker Desktop avec le moteur de conteneurs Linux.'
}

function Get-DockerEngine {
    $ErrorActionPreference = 'Continue'
    $result = & docker info --format '{{.OSType}}' 2>$null
    if ($LASTEXITCODE -eq 0) { return ([string]$result).Trim() }
    return ''
}

$engine = Get-DockerEngine
if ($engine -eq '' -and [Environment]::OSVersion.Platform -eq [PlatformID]::Win32NT) {
    $desktop = @(
        (Join-Path $env:ProgramFiles 'Docker/Docker/Docker Desktop.exe'),
        (Join-Path $env:LOCALAPPDATA 'Programs/DockerDesktop/Docker Desktop.exe')
    ) | Where-Object { Test-Path -LiteralPath $_ -PathType Leaf } | Select-Object -First 1
    if ($desktop) { Start-Process -FilePath $desktop | Out-Null }
}
$deadline = [DateTime]::UtcNow.AddSeconds($DockerTimeoutSeconds)
while ($engine -eq '' -and [DateTime]::UtcNow -lt $deadline) {
    Start-Sleep -Seconds 2
    $engine = Get-DockerEngine
}
if ($engine -ne 'linux') {
    throw 'Le moteur Docker Linux est indisponible. Ouvrez Docker Desktop et verifiez WSL 2 / Linux containers.'
}

$compose = @('compose', '--project-directory', $root,
    '--env-file', (Join-Path $root '.docker/local/.env'),
    '--env-file', (Join-Path $root '.docker/redis/.env'),
    '-f', (Join-Path $root 'docker-compose.yml'),
    '-f', (Join-Path $root 'docker-compose.local.yml'))

function Invoke-LocalCompose {
    param([string[]]$ComposeArguments)
    & docker @compose @ComposeArguments
    if ($LASTEXITCODE -ne 0) {
        throw "Echec Docker Compose (code $LASTEXITCODE). Verifiez la configuration et les journaux des services."
    }
}

$logDirectory = Join-Path $root 'apps/api/storage/logs'
New-Item -ItemType Directory -Path $logDirectory -Force | Out-Null
$logPath = Join-Path $logDirectory 'local-startup.log'
$step = 'configuration'
try {
    Add-Content -LiteralPath $logPath -Value "$(Get-Date -Format o) START build=$($Build.IsPresent)"
    $configuration = (Invoke-LocalCompose -ComposeArguments @('config', '--format', 'json') | Out-String) | ConvertFrom-Json
    $step = 'storage'
    $databaseContainer = [string](Invoke-LocalCompose -ComposeArguments @('ps', '-a', '-q', 'postgres') | Select-Object -First 1)
    if ($databaseContainer -ne '') {
        $mountJson = & docker inspect --format '{{json .Mounts}}' $databaseContainer
        if ($LASTEXITCODE -ne 0) { throw 'Impossible de verifier le stockage de la base existante.' }
        $mounts = ([string]$mountJson) | ConvertFrom-Json
        $databaseMount = @($mounts | Where-Object { $_.Destination -eq '/var/lib/postgresql' })
        if ($databaseMount.Count -ne 1 -or $databaseMount[0].Type -ne 'volume' -or $databaseMount[0].Name -ne $configuration.volumes.local_postgres.name) {
            throw 'La base existante utilise un autre stockage. Une migration verifiee est requise avant de passer aux volumes locaux Windows.'
        }
    } else {
        $oldData = Join-Path $root 'database/data'
        if ((Test-Path -LiteralPath $oldData -PathType Container) -and @(Get-ChildItem -LiteralPath $oldData -Force | Select-Object -First 1).Count -gt 0) {
            throw 'Des donnees PostgreSQL existent dans database/data. Preparez leur migration avant de demarrer une nouvelle base locale.'
        }
    }
    if ($Build) {
        $step = 'build'
        Invoke-LocalCompose -ComposeArguments @('build', 'api', 'nginx', 'postgres', 'redis', 'web')
    }
    $step = 'services'
    Invoke-LocalCompose -ComposeArguments @('up', '-d', '--no-build', '--pull', 'never', '--wait', '--wait-timeout', '180')
    $step = 'database-schema'
    Invoke-LocalCompose -ComposeArguments @('exec', '-T', 'api', 'php', 'artisan', 'migrate:status', '--pending=1', '--no-ansi')
    $step = 'web-address'
    $binding = [string](Invoke-LocalCompose -ComposeArguments @('port', 'web', '3000') | Select-Object -First 1)
    if ($binding -notmatch '^127\.0\.0\.1:(\d+)$') {
        throw 'Adresse locale du web indisponible. Verifiez le port publie dans la configuration Docker.'
    }
    $url = "http://localhost:$($Matches[1])"
    Add-Content -LiteralPath $logPath -Value "$(Get-Date -Format o) READY"
    Write-Host "Chez Lea est pret : $url"
    $step = 'browser'
    if ($OpenBrowser) { Start-Process -FilePath $url | Out-Null }
} catch {
    Add-Content -LiteralPath $logPath -Value "$(Get-Date -Format o) FAILED step=$step"
    throw
}
