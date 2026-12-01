#!/usr/bin/env bash
set -e

PLUGIN_SLUG="gvn-checkout"
PLUGIN_VERSION="$(sed -nE "s/.*define\('GVN_CHECKOUT_VERSION',[[:space:]]*'([^']+)'.*/\1/p" gvn-checkout.php | head -n 1)"
if [ -z "$PLUGIN_VERSION" ]; then
    echo "Não foi possível ler GVN_CHECKOUT_VERSION em gvn-checkout.php." >&2
    exit 1
fi
BUILD_DIR="/tmp/${PLUGIN_SLUG}-build"
OUTPUT_DIR="./dist"
ZIP_FILE="${OUTPUT_DIR}/${PLUGIN_SLUG}-${PLUGIN_VERSION}.zip"

echo "==> Gerando pacote de release reprodutível do ${PLUGIN_SLUG}..."

rm -rf "$BUILD_DIR"
mkdir -p "$BUILD_DIR/${PLUGIN_SLUG}"
mkdir -p "$OUTPUT_DIR"

# Copia apenas arquivos de runtime (incluindo src/, excludes dev/tests)
cp -r assets html includes plugin-update-checker src templates languages gvn-checkout.php readme.txt readme.md uninstall.php "$BUILD_DIR/${PLUGIN_SLUG}/" 2>/dev/null || true

if [ ! -f "$BUILD_DIR/${PLUGIN_SLUG}/plugin-update-checker/plugin-update-checker.php" ]; then
    echo "Biblioteca obrigatória ausente no pacote: plugin-update-checker/plugin-update-checker.php." >&2
    exit 1
fi

# Remove artefatos temporários e ocultos
find "$BUILD_DIR" -name ".DS_Store" -delete 2>/dev/null || true
find "$BUILD_DIR" -name "Thumbs.db" -delete 2>/dev/null || true
find "$BUILD_DIR" -name "*~" -delete 2>/dev/null || true
find "$BUILD_DIR" -name "*.bak" -delete 2>/dev/null || true
find "$BUILD_DIR" -name "*.log" -delete 2>/dev/null || true

# Empacotamento via PHP ZipArchive (portátil e determinístico)
php -r "
\$zip = new ZipArchive();
\$zipFile = '$ZIP_FILE';
if (\$zip->open(\$zipFile, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
    fwrite(STDERR, 'Falha ao criar arquivo ZIP' . PHP_EOL);
    exit(1);
}
\$sourceDir = '$BUILD_DIR';
\$files = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator(\$sourceDir, RecursiveDirectoryIterator::SKIP_DOTS),
    RecursiveIteratorIterator::LEAVES_ONLY
);
foreach (\$files as \$file) {
    if (!\$file->isDir()) {
        \$filePath = \$file->getRealPath();
        \$relativePath = substr(\$filePath, strlen(\$sourceDir) + 1);
        \$zip->addFile(\$filePath, str_replace('\\\\', '/', \$relativePath));
    }
}
\$zip->close();
"

rm -rf "$BUILD_DIR"

echo "==> Pacote gerado com sucesso em: ${ZIP_FILE}"
sha256sum "$ZIP_FILE"
ls -lh "$ZIP_FILE"
