<#
.SYNOPSIS
    Gera o pacote de release do GVN Checkout (equivalente Windows de build-zip.sh).

.DESCRIPTION
    Empacota apenas os arquivos de runtime em dist/gvn-checkout-{versão}.zip,
    com a pasta gvn-checkout/ como raiz (estrutura exigida pelo instalador do WP).
    Exclui dev/tests/.git/dist como o script .sh oficial.
    Usa 7-Zip (7z.exe) em vez de Compress-Archive, que falha/gera zips
    inválidos neste projeto.

.EXAMPLE
    powershell -ExecutionPolicy Bypass -File scripts/build-zip.ps1
#>
[CmdletBinding()]
param(
    [string]$OutputDir = '',
    [string]$ZipName = '',
    [string]$SevenZipPath = ''
)

$ErrorActionPreference = 'Stop'

function Find-SevenZip {
    $cmd = Get-Command 7z.exe, 7z -ErrorAction SilentlyContinue | Select-Object -First 1
    if ($cmd) {
        return $cmd.Source
    }
    $candidates = @()
    if ($env:ProgramFiles) {
        $candidates += Join-Path $env:ProgramFiles '7-Zip\7z.exe'
    }
    if (${env:ProgramFiles(x86)}) {
        $candidates += Join-Path ${env:ProgramFiles(x86)} '7-Zip\7z.exe'
    }
    $candidates += 'C:\Program Files\7-Zip\7z.exe'
    foreach ($candidate in $candidates) {
        if (Test-Path -LiteralPath $candidate) {
            return $candidate
        }
    }
    return ''
}

$PluginSlug = 'gvn-checkout'
$PluginRoot  = Split-Path -Parent $PSScriptRoot
$VersionFile = Join-Path $PluginRoot 'gvn-checkout.php'
$VersionMatch = [regex]::Match(
    (Get-Content -Raw -LiteralPath $VersionFile),
    "define\('GVN_CHECKOUT_VERSION',\s*'([^']+)'\)"
)
if (!$VersionMatch.Success) {
    throw "Não foi possível ler GVN_CHECKOUT_VERSION em '$VersionFile'."
}
$PluginVersion = $VersionMatch.Groups[1].Value
if ([string]::IsNullOrWhiteSpace($ZipName)) {
    $ZipName = "$PluginSlug-$PluginVersion.zip"
}
if ([string]::IsNullOrWhiteSpace($OutputDir)) {
    $OutputDir = Join-Path $PluginRoot 'dist'
}
$BuildRoot  = Join-Path ([System.IO.Path]::GetTempPath()) "$PluginSlug-build"
$Stage      = Join-Path $BuildRoot $PluginSlug
$ZipPath    = Join-Path $OutputDir $ZipName

$RuntimePaths = @(
    'assets',
    'html',
    'includes',
    'plugin-update-checker',
    'src',
    'templates',
    'languages',
    'gvn-checkout.php',
    'readme.txt',
    'readme.md',
    'uninstall.php'
)

$JunkPatterns = @(
    '.DS_Store',
    'Thumbs.db',
    '*~',
    '*.bak',
    '*.log'
)

Write-Host "==> Gerando pacote de release do ${PluginSlug}..."

if (Test-Path -LiteralPath $BuildRoot) {
    Remove-Item -LiteralPath $BuildRoot -Recurse -Force
}
if (!(Test-Path -LiteralPath $OutputDir)) {
    New-Item -ItemType Directory -Path $OutputDir | Out-Null
}
New-Item -ItemType Directory -Path $Stage | Out-Null

foreach ($path in $RuntimePaths) {
    $source = Join-Path $PluginRoot $path
    if (Test-Path -LiteralPath $source) {
        Copy-Item -LiteralPath $source -Destination $Stage -Recurse -Force
    } else {
        Write-Warning "Ignorado (ausente): $path"
    }
}

$junk = Get-ChildItem -LiteralPath $Stage -Recurse -Force -File | Where-Object {
    $name = $_.Name
    foreach ($pattern in $JunkPatterns) {
        if ($name -like $pattern) { return $true }
    }
    return $false
}
if ($junk) {
    $junk | Remove-Item -Force
}

$stagedFiles = @(Get-ChildItem -LiteralPath $Stage -Recurse -Force -File)
if (!(Test-Path -LiteralPath (Join-Path $Stage 'plugin-update-checker/plugin-update-checker.php') -PathType Leaf)) {
    throw 'Biblioteca obrigatória ausente no pacote: plugin-update-checker/plugin-update-checker.php.'
}
if ($stagedFiles.Count -eq 0) {
    throw "Nada para empacotar: nenhum arquivo de runtime encontrado em '$PluginRoot'. Abortando em vez de gerar um zip vazio."
}

if (Test-Path -LiteralPath $ZipPath) {
    Remove-Item -LiteralPath $ZipPath -Force
}

if ([string]::IsNullOrWhiteSpace($SevenZipPath)) {
    $SevenZipPath = Find-SevenZip
}
if ([string]::IsNullOrWhiteSpace($SevenZipPath) -or !(Test-Path -LiteralPath $SevenZipPath)) {
    throw '7-Zip (7z.exe) não encontrado. Instale o 7-Zip (https://www.7-zip.org/) ou informe o caminho via -SevenZipPath "C:\Program Files\7-Zip\7z.exe".'
}

# Compacta a partir de $BuildRoot para que o zip tenha gvn-checkout/ como raiz.
Push-Location -LiteralPath $BuildRoot
try {
    & $SevenZipPath a -tzip $ZipPath $PluginSlug
    if ($LASTEXITCODE -ne 0) {
        throw "7-Zip falhou com código de saída $LASTEXITCODE."
    }
} finally {
    Pop-Location
}

Remove-Item -LiteralPath $BuildRoot -Recurse -Force

$zip = Get-Item -LiteralPath $ZipPath
Write-Host "==> Pacote gerado com sucesso em: $($zip.FullName) ($([math]::Round($zip.Length / 1KB)) KB)"
