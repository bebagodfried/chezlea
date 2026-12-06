<#
.SYNOPSIS
Registers (or removes) the current user's local Chez Lea logon task.
.DESCRIPTION
Docker Desktop starts with a Windows user session. This is not a Windows Server
service and does not start before user logon. Images must be prepared beforehand.
This task stores no password and runs without administrator elevation.
.EXAMPLE
.\Register-ChezLeaStartup.ps1
.EXAMPLE
.\Register-ChezLeaStartup.ps1 -Remove
#>
[CmdletBinding()]
param(
    [string]$ProjectDirectory = (Join-Path $PSScriptRoot '../../..'),
    [ValidatePattern('^ChezLea-[a-zA-Z0-9_-]+$')][string]$TaskName = 'ChezLea-Local',
    [switch]$Remove
)

Set-StrictMode -Version Latest
$ErrorActionPreference = 'Stop'
if ([Environment]::OSVersion.Platform -ne [PlatformID]::Win32NT) {
    throw 'Cette commande doit etre executee sur le poste Windows du restaurant.'
}
$root = (Resolve-Path -LiteralPath $ProjectDirectory).Path
$startScript = Join-Path $root '.docker/scripts/windows/Start-ChezLea.ps1'
$shortcutPath = Join-Path ([Environment]::GetFolderPath('Desktop')) 'Chez Lea.lnk'
if (-not (Test-Path -LiteralPath $startScript -PathType Leaf)) {
    throw 'Script de demarrage introuvable dans le projet.'
}
$existing = Get-ScheduledTask -TaskName $TaskName -TaskPath '\' -ErrorAction SilentlyContinue
if ($existing) {
    $owned = @($existing.Actions | Where-Object { $_.Arguments.IndexOf("`"$startScript`"", [StringComparison]::OrdinalIgnoreCase) -ge 0 })
    if ($owned.Count -ne 1) {
        throw 'Ce nom de tache appartient a une autre installation. Choisissez un autre TaskName.'
    }
}
if ($Remove) {
    if ($existing) { Unregister-ScheduledTask -TaskName $TaskName -TaskPath '\' -Confirm:$false }
    if (Test-Path -LiteralPath $shortcutPath -PathType Leaf) {
        $shell = New-Object -ComObject WScript.Shell
        $shortcut = $shell.CreateShortcut($shortcutPath)
        if ($shortcut.Arguments.IndexOf("`"$startScript`"", [StringComparison]::OrdinalIgnoreCase) -ge 0) {
            Remove-Item -LiteralPath $shortcutPath
        }
    }
    Write-Host 'Demarrage automatique retire. Les services et les donnees sont conserves.'
    return
}
$user = [Security.Principal.WindowsIdentity]::GetCurrent().Name
$executable = Join-Path $env:SystemRoot 'System32/WindowsPowerShell/v1.0/powershell.exe'
$arguments = "-NoLogo -NoProfile -NonInteractive -File `"$startScript`" -ProjectDirectory `"$root`""
$action = New-ScheduledTaskAction -Execute $executable -Argument "-WindowStyle Hidden $arguments" -WorkingDirectory $root
$trigger = New-ScheduledTaskTrigger -AtLogOn -User $user
$principal = New-ScheduledTaskPrincipal -UserId $user -LogonType Interactive -RunLevel Limited
$settings = New-ScheduledTaskSettingsSet -StartWhenAvailable -MultipleInstances IgnoreNew -RestartCount 3 -RestartInterval (New-TimeSpan -Minutes 1) -ExecutionTimeLimit (New-TimeSpan -Minutes 15)
Register-ScheduledTask -TaskName $TaskName -TaskPath '\' -Action $action -Trigger $trigger -Principal $principal -Settings $settings -Description 'Demarre Chez Lea apres ouverture de session Windows, avec les images locales et sans migration automatique.' -Force | Out-Null
$shell = New-Object -ComObject WScript.Shell
$shortcut = $shell.CreateShortcut($shortcutPath)
if (Test-Path -LiteralPath $shortcutPath -PathType Leaf) {
    if ($shortcut.Arguments.IndexOf("`"$startScript`"", [StringComparison]::OrdinalIgnoreCase) -lt 0) {
        throw 'Le raccourci Chez Lea existe pour une autre installation. La tache a ete enregistree mais ce raccourci est conserve.'
    }
}
$shortcut.TargetPath = $executable
$shortcut.Arguments = "$arguments -OpenBrowser"
$shortcut.WorkingDirectory = $root
$shortcut.Description = 'Ouvrir Chez Lea apres verification des services locaux'
$shortcut.Save()
Write-Host "Tache $TaskName installee pour $user. Testez le demarrage manuel avant de rouvrir la session."
Write-Host 'Raccourci Chez Lea ajoute sur le bureau.'
