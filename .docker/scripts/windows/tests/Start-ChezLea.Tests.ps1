Set-StrictMode -Version Latest
$ErrorActionPreference = 'Stop'
$scriptDirectory = Split-Path -Parent $PSScriptRoot
$root = Join-Path ([IO.Path]::GetTempPath()) ('chezlea startup test ' + [Guid]::NewGuid())
$global:Calls = [Collections.Generic.List[object]]::new()
$global:FailUp = $false
$global:Engine = 'linux'
$global:DatabaseContainer = ''
$global:DatabaseMount = '[{"Destination":"/var/lib/postgresql","Type":"volume","Name":"chezlea_local_postgres"}]'
$global:LASTEXITCODE = 0
$global:AssertCount = 0

function Assert-True {
    param([bool]$Condition, [string]$Message)
    if (-not $Condition) { throw $Message }
    $global:AssertCount++
}
function global:docker {
    $commandArguments = @($args)
    $global:Calls.Add($commandArguments)
    $global:LASTEXITCODE = 0
    if ($commandArguments[0] -eq 'info') { return $global:Engine }
    if ($commandArguments[0] -eq 'inspect') { return $global:DatabaseMount }
    if ($commandArguments -contains 'config') { return '{"volumes":{"local_postgres":{"name":"chezlea_local_postgres"}}}' }
    if ($commandArguments -contains 'ps') { return $global:DatabaseContainer }
    if ($commandArguments -contains 'port') { return '127.0.0.1:8080' }
    if ($global:FailUp -and $commandArguments -contains 'up') { $global:LASTEXITCODE = 7 }
}

try {
    foreach ($script in @('Start-ChezLea.ps1', 'Register-ChezLeaStartup.ps1')) {
        $tokens = $null
        $errors = $null
        [Management.Automation.Language.Parser]::ParseFile((Join-Path $scriptDirectory $script), [ref]$tokens, [ref]$errors) | Out-Null
        Assert-True ($errors.Count -eq 0) "Syntax error in $script"
    }
    foreach ($relative in @('docker-compose.yml', 'docker-compose.local.yml', '.docker/local/.env', '.docker/redis/.env', '.docker/postgres/.env', 'apps/api/.env', 'apps/api/vendor/autoload.php')) {
        $path = Join-Path $root $relative
        New-Item -ItemType Directory -Path (Split-Path -Parent $path) -Force | Out-Null
        Set-Content -LiteralPath $path -Value 'sentinel-config'
    }
    $configurationHash = (Get-FileHash -LiteralPath (Join-Path $root 'apps/api/.env')).Hash
    $start = Join-Path $scriptDirectory 'Start-ChezLea.ps1'
    & $start -ProjectDirectory $root
    $up = @($global:Calls | Where-Object { $_ -contains 'up' })
    Assert-True ($up.Count -eq 1) 'Exactly one startup command is expected.'
    Assert-True ($up[0] -contains '--no-build') 'Normal startup must not build.'
    Assert-True ($up[0] -contains 'never') 'Normal startup must never pull.'
    Assert-True ($up[0] -contains '--wait') 'Startup must wait for healthy services.'
    Assert-True (@($global:Calls | Where-Object { $_ -contains 'build' }).Count -eq 0) 'No image build is expected by default.'
    Assert-True (@($global:Calls | Where-Object { $_ -contains 'migrate' -or $_ -contains 'migrate:fresh' -or $_ -contains 'key:generate' }).Count -eq 0) 'Startup must preserve data and encryption keys.'
    Assert-True ((Get-FileHash -LiteralPath (Join-Path $root 'apps/api/.env')).Hash -eq $configurationHash) 'Configuration was changed.'
    Assert-True ((Get-Content -LiteralPath (Join-Path $root 'apps/api/storage/logs/local-startup.log') -Raw) -match 'READY') 'Successful startup must be logged.'

    $global:Calls.Clear()
    & $start -ProjectDirectory $root -Build
    Assert-True (@($global:Calls | Where-Object { $_ -contains 'build' }).Count -eq 1) 'Explicit build mode must build images.'

    $global:FailUp = $true
    $failed = $false
    try { & $start -ProjectDirectory $root } catch { $failed = $_.Exception.Message -match 'code 7' }
    Assert-True $failed 'Compose failure must propagate to the scheduled task.'
    Assert-True ((Get-Content -LiteralPath (Join-Path $root 'apps/api/storage/logs/local-startup.log') -Tail 1) -match 'FAILED') 'Failure must be logged.'
    $global:FailUp = $false

    $global:Engine = 'windows'
    $failed = $false
    try { & $start -ProjectDirectory $root } catch { $failed = $_.Exception.Message -match 'Linux' }
    Assert-True $failed 'Windows containers must be rejected.'
    $global:Engine = 'linux'

    $global:DatabaseContainer = 'fixture-container'
    & $start -ProjectDirectory $root
    $global:DatabaseMount = '[{"Destination":"/var/lib/postgresql","Type":"bind"}]'
    $global:Calls.Clear()
    $failed = $false
    try { & $start -ProjectDirectory $root } catch { $failed = $_.Exception.Message -match 'migration verifiee' }
    Assert-True $failed 'Existing bind-mounted databases must never be replaced automatically.'
    Assert-True (@($global:Calls | Where-Object { $_ -contains 'up' }).Count -eq 0) 'No service may change after a storage mismatch.'
    $global:DatabaseMount = '[{"Destination":"/var/lib/postgresql","Type":"volume","Name":"another_database"}]'
    $failed = $false
    try { & $start -ProjectDirectory $root } catch { $failed = $_.Exception.Message -match 'migration verifiee' }
    Assert-True $failed 'Existing volumes with a different name must never be replaced automatically.'
    $global:DatabaseContainer = ''

    $oldData = Join-Path $root 'database/data'
    New-Item -ItemType Directory -Path $oldData -Force | Out-Null
    Set-Content -LiteralPath (Join-Path $oldData 'PG_VERSION') -Value '18'
    $global:Calls.Clear()
    $failed = $false
    try { & $start -ProjectDirectory $root } catch { $failed = $_.Exception.Message -match 'donnees PostgreSQL existent' }
    Assert-True $failed 'Existing data directories must not be hidden by a new empty database volume.'
    Assert-True (@($global:Calls | Where-Object { $_ -contains 'up' }).Count -eq 0) 'Existing data must block service changes.'
    Remove-Item -LiteralPath $oldData -Recurse -Force

    Remove-Item -LiteralPath (Join-Path $root '.docker/local/.env') -Force
    $global:Calls.Clear()
    $failed = $false
    try { & $start -ProjectDirectory $root } catch { $failed = $_.Exception.Message -match 'fichier requis absent' }
    Assert-True $failed 'Incomplete installations must be rejected before Docker commands.'
    Assert-True ($global:Calls.Count -eq 0) 'No service should start with missing configuration.'
    Write-Host "PASS: $global:AssertCount assertions. PowerShell syntax, offline startup, explicit build, unchanged configuration, failure propagation, storage protection and prerequisites."
} finally {
    Remove-Item Function:/docker
    if (Test-Path -LiteralPath $root) { Remove-Item -LiteralPath $root -Recurse -Force }
}
