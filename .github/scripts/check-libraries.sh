#!/usr/bin/env bash
# Gleicht die Bibliotheken von easychurch und den öffentlichen Plugins mit den bekannten Sicherheitslücken ab.
# Quellen: Packagist (PHP, über «composer audit») und npm (Bootstrap im Beamer-Plugin).
# Neue Versionen ohne Sicherheitsbezug stehen nur zur Information im Ergebnis.
set -uo pipefail

owner=easychurch-ch
tmp="$(mktemp -d)"
trap 'rm -rf "$tmp"' EXIT
summary="${GITHUB_STEP_SUMMARY:-/dev/null}"
failed=0

note() { echo "$1"; echo "$1" >> "$summary"; }

retry() {   # kurze Störungen sollen keinen Alarm auslösen
  local n
  for n in 1 2 3; do "$@" && return 0; [ "$n" -lt 3 ] && sleep "${RETRY_WAIT:-20}"; done
  return 1
}

fetch() {   # repo ref datei ziel
  gh api -H 'Accept: application/vnd.github.raw+json' "repos/$owner/$1/contents/$3?ref=$2" > "$4"
}

latest() { gh api "repos/$owner/$1/releases/latest" --jq .tag_name; }

audit() {   # repo ref
  local dir="$tmp/$1-$2" code n
  mkdir -p "$dir"
  if ! retry fetch "$1" "$2" composer.json "$dir/composer.json" || ! retry fetch "$1" "$2" composer.lock "$dir/composer.lock"; then
    note "- ❌ $1 ($2): Liste der Bibliotheken nicht lesbar"; failed=1; return
  fi
  # Rückgabewert 1 = Lücke gefunden, alles andere ausser 0 = Abfrage fehlgeschlagen
  for n in 1 2 3; do
    composer audit --locked --abandoned=report --working-dir="$dir" --no-interaction; code=$?
    [ "$code" -le 1 ] && break
    [ "$n" -lt 3 ] && sleep "${RETRY_WAIT:-20}"
  done
  case "$code" in
    0) note "- ✅ $1 ($2): keine bekannte Lücke" ;;
    1) note "- ❌ $1 ($2): bekannte Lücke, Einzelheiten im Protokoll"; failed=1 ;;
    *) note "- ❌ $1 ($2): Abfrage nicht gelungen"; failed=1 ;;
  esac
}

bootstrap() {   # repo ref datei
  local file="$tmp/bootstrap.css" out="$tmp/npm.json" version
  retry fetch "$1" "$2" "$3" "$file" || { note "- ❌ $1 ($2): $3 nicht lesbar"; failed=1; return; }
  version="$(head -c 400 "$file" | grep -oE 'v[0-9]+\.[0-9]+\.[0-9]+' | head -1 | tr -d v)"
  if [ -z "$version" ] || ! retry curl -fsS -m 30 -H 'Content-Type: application/json' -d "{\"bootstrap\":[\"$version\"]}" \
      -o "$out" https://registry.npmjs.org/-/npm/v1/security/advisories/bulk || ! jq -e 'type == "object"' "$out" >/dev/null; then
    note "- ❌ $1 ($2): Abfrage zu Bootstrap nicht gelungen"; failed=1; return
  fi
  if [ "$(jq length "$out")" -eq 0 ]; then
    note "- ✅ $1 ($2): Bootstrap $version ohne bekannte Lücke"
  else
    jq . "$out"; note "- ❌ $1 ($2): Bootstrap $version mit bekannter Lücke, Einzelheiten im Protokoll"; failed=1
  fi
}

note '### Bekannte Sicherheitslücken'
for repo in easychurch easychurch-contactcards easychurch-beamer; do
  if ! tag="$(retry latest "$repo")" || [ -z "$tag" ]; then
    note "- ❌ $repo: veröffentlichte Version nicht lesbar"; failed=1; tag=''
  fi
  for ref in main $tag; do
    if [ "$repo" = easychurch-beamer ]; then bootstrap "$repo" "$ref" css/bootstrap.min.css; else audit "$repo" "$ref"; fi
  done
done

note ''
note '### Neue Versionen (nur zur Information)'
for repo in easychurch easychurch-contactcards; do
  note "$repo:"
  note '```'
  note "$(composer outdated --direct --locked --working-dir="$tmp/$repo-main" --no-interaction 2>/dev/null || echo 'nicht abrufbar')"
  note '```'
done

exit "$failed"
