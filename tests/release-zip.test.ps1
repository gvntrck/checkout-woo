param(
    [Parameter(Mandatory = $true)]
    [string]$ZipPath
)

$ErrorActionPreference = 'Stop'
Add-Type -AssemblyName System.IO.Compression.FileSystem
$zip = [System.IO.Compression.ZipFile]::OpenRead((Resolve-Path -LiteralPath $ZipPath).Path)
try {
    $libraryRoot = Join-Path (Split-Path -Parent $PSScriptRoot) 'plugin-update-checker'
    foreach ($file in Get-ChildItem -LiteralPath $libraryRoot -Recurse -File) {
        $relativePath = $file.FullName.Substring($libraryRoot.Length + 1).Replace('\', '/')
        $entry = "gvn-checkout/plugin-update-checker/$relativePath"
        if (!$zip.GetEntry($entry)) {
            throw "Arquivo da biblioteca ausente no ZIP: $entry"
        }
    }
    if (!$zip.GetEntry('gvn-checkout/plugin-update-checker/plugin-update-checker.php')) {
        throw 'Biblioteca obrigatoria ausente no ZIP.'
    }
    Write-Host 'OK: biblioteca de atualizacao completa no ZIP.'
} finally {
    $zip.Dispose()
}
