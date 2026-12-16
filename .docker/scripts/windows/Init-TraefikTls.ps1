<#
.SYNOPSIS
Generates the local Chez Lea CA and the Traefik server certificate (Windows).
.DESCRIPTION
Mirrors .docker/scripts/init-api-tls.sh. Requires OpenSSL in PATH (Git for Windows,
WSL openssl.exe, or a native OpenSSL install). The CA is kept and reused; only the
leaf server certificate is renewed. Never distribute pki/ca.key.
.EXAMPLE
.\Init-TraefikTls.ps1 -Domain api.chezlea.test -ServerIp 192.168.1.90
#>
[CmdletBinding()]
param(
    [string]$ProjectDirectory = (Join-Path $PSScriptRoot '../../..'),
    [string]$Domain = 'api.chezlea.test',
    [string]$ServerIp = '127.0.0.1',
    [string]$OutputDirectory = ''
)

Set-StrictMode -Version Latest
$ErrorActionPreference = 'Stop'

$root = (Resolve-Path -LiteralPath $ProjectDirectory).Path
if ([string]::IsNullOrWhiteSpace($OutputDirectory)) {
    $OutputDirectory = Join-Path $root '.docker/traefik'
}
if (-not [System.IO.Path]::IsPathRooted($OutputDirectory)) {
    $OutputDirectory = Join-Path $root $OutputDirectory
}

if ($Domain -notmatch '^[a-zA-Z0-9]([a-zA-Z0-9.-]*[a-zA-Z0-9])?$' -or $Domain.Contains('..')) {
    throw 'Utilisez un nom DNS sans schema, port ni chemin.'
}
$ip = $null
if (-not [System.Net.IPAddress]::TryParse($ServerIp, [ref]$ip) -or $ip.AddressFamily -ne [System.Net.Sockets.AddressFamily]::InterNetwork) {
    throw 'Utilisez l''adresse IPv4 fixe du serveur.'
}

$openssl = Get-Command openssl -ErrorAction SilentlyContinue
if (-not $openssl) {
    throw 'OpenSSL est introuvable. Installez OpenSSL ou Git for Windows, puis relancez le script.'
}

$pkiDir = Join-Path $OutputDirectory 'pki'
$certsDir = Join-Path $OutputDirectory 'certs'
New-Item -ItemType Directory -Force -Path $pkiDir, $certsDir | Out-Null

$caKey = Join-Path $pkiDir 'ca.key'
$caCert = Join-Path $pkiDir 'ca.crt'
$tempDir = Join-Path $OutputDirectory ('.tls-' + [Guid]::NewGuid().ToString('N'))
New-Item -ItemType Directory -Force -Path $tempDir | Out-Null

try {
    $hasKey = Test-Path -LiteralPath $caKey -PathType Leaf
    $hasCert = Test-Path -LiteralPath $caCert -PathType Leaf
    if ($hasKey -or $hasCert) {
        if (-not $hasKey -or -not $hasCert) {
            throw 'Autorite locale incomplete. Restaurez la paire cle/certificat originale ; elle ne sera pas remplacee.'
        }
        & $openssl.Source x509 -in $caCert -checkend 86400 -noout | Out-Null
        if ($LASTEXITCODE -ne 0) { throw 'Le certificat de l''autorite locale est expire ou invalide.' }
        $certPub = Join-Path $tempDir 'cert.pub'
        $keyPub = Join-Path $tempDir 'key.pub'
        & $openssl.Source x509 -in $caCert -pubkey -noout | Set-Content -LiteralPath $certPub -NoNewline
        & $openssl.Source pkey -in $caKey -pubout | Set-Content -LiteralPath $keyPub -NoNewline
        if ((Get-FileHash -LiteralPath $certPub).Hash -ne (Get-FileHash -LiteralPath $keyPub).Hash) {
            throw 'La cle de l''autorite locale ne correspond pas au certificat.'
        }
        Write-Host 'Autorite locale existante conservee.'
    } else {
        $newKey = Join-Path $tempDir 'ca.key'
        $newCert = Join-Path $tempDir 'ca.crt'
        & $openssl.Source req -x509 -newkey rsa:3072 -sha256 -nodes -days 3650 `
            -subj '/CN=Chez Lea Local CA' `
            -addext 'basicConstraints=critical,CA:TRUE,pathlen:0' `
            -addext 'keyUsage=critical,keyCertSign,cRLSign' `
            -keyout $newKey -out $newCert 2>$null
        if ($LASTEXITCODE -ne 0) { throw 'Echec de generation de l''autorite locale.' }
        Move-Item -LiteralPath $newKey -Destination $caKey
        Move-Item -LiteralPath $newCert -Destination $caCert
        Write-Host 'Autorite locale creee.'
    }

    $serverKey = Join-Path $tempDir 'api.key'
    $serverCsr = Join-Path $tempDir 'api.csr'
    $serverCrt = Join-Path $tempDir 'api.crt'
    $extFile = Join-Path $tempDir 'extensions.cnf'

    & $openssl.Source req -new -newkey rsa:2048 -sha256 -nodes -subj "/CN=$Domain" `
        -keyout $serverKey -out $serverCsr 2>$null
    if ($LASTEXITCODE -ne 0) { throw 'Echec de generation de la cle serveur.' }

    @(
        'basicConstraints=critical,CA:FALSE',
        'keyUsage=critical,digitalSignature,keyEncipherment',
        'extendedKeyUsage=serverAuth',
        "subjectAltName=DNS:$Domain,DNS:localhost,IP:$ServerIp,IP:127.0.0.1"
    ) | Set-Content -LiteralPath $extFile -Encoding ascii

    $serial = (& $openssl.Source rand -hex 16).Trim()
    if ($LASTEXITCODE -ne 0 -or [string]::IsNullOrWhiteSpace($serial)) { throw 'Echec de generation du numero de serie.' }

    & $openssl.Source x509 -req -in $serverCsr -CA $caCert -CAkey $caKey `
        -set_serial "0x$serial" -days 365 -sha256 -extfile $extFile `
        -out $serverCrt 2>$null
    if ($LASTEXITCODE -ne 0) { throw 'Echec de signature du certificat serveur.' }

    & $openssl.Source verify -CAfile $caCert $serverCrt | Out-Null
    if ($LASTEXITCODE -ne 0) { throw 'Le certificat serveur genere n''est pas valide.' }

    Copy-Item -LiteralPath $serverKey -Destination (Join-Path $certsDir 'api.key') -Force
    Copy-Item -LiteralPath $serverCrt -Destination (Join-Path $certsDir 'api.crt') -Force

    Write-Host "Certificat pret pour https://$Domain et https://$ServerIp"
    Write-Host "Installez uniquement cette autorite sur les appareils autorises : $caCert"
    Write-Host 'Gardez pki/ca.key prive. Redemarrez Traefik apres renouvellement.'
} finally {
    if (Test-Path -LiteralPath $tempDir) {
        Remove-Item -LiteralPath $tempDir -Recurse -Force -ErrorAction SilentlyContinue
    }
}
