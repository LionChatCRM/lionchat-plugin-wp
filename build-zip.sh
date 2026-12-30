#!/usr/bin/env bash
# Monta o zip do plugin com a lista do que ENTRA (nunca com a lista do que sai).
# Confere que todo arquivo carregado pelo plugin esta dentro do zip.
set -euo pipefail
cd "$(dirname "$0")"
OUT="${1:-lionchat-lead-integrator.zip}"
ENTRA=(lionchat-lead-integrator.php plugin-update-checker)
for extra in uninstall.php includes assets; do [ -e "$extra" ] && ENTRA+=("$extra"); done

TMP="$(mktemp -d)"
trap 'rm -rf "$TMP"' EXIT
mkdir "$TMP/lionchat-lead-integrator"
for item in "${ENTRA[@]}"; do cp -R "$item" "$TMP/lionchat-lead-integrator/"; done
find "$TMP" -name '.DS_Store' -delete

# Todo require/include com __DIR__ precisa existir no pacote
while IFS= read -r alvo; do
  [ -e "$TMP/lionchat-lead-integrator/$alvo" ] || { echo "ERRO: $alvo e carregado pelo plugin e nao entrou no zip"; exit 1; }
done < <(grep -hoE "(require|include)(_once)?[[:space:](]+__DIR__[[:space:]]*\.[[:space:]]*'/[^']+'" lionchat-lead-integrator.php | grep -oE "'/[^']+'" | tr -d "'" | sed 's|^/||')

DESTINO="$PWD/$OUT"; rm -f "$DESTINO"
(cd "$TMP" && zip -qr "$DESTINO" lionchat-lead-integrator)
echo "$OUT: $(unzip -l "$DESTINO" | tail -1 | awk '{print $2}') arquivos"
