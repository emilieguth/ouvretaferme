#!/bin/bash
# La nuit de la démo : importe ce que la production a déposé dans /srv/otf-depot (`structure\DemoExportLib`), puis
# bascule la démo dessus d'un seul coup. Lancé par otf-demo-nuit.service, sous le compte www-data, quand le témoin
# manifest.json change (otf-demo-nuit.path) : aucun cron. Une copie root:root en /usr/local/sbin/otf-demo-nuit, jamais
# ce fichier de l'arbre : le commit qu'une nuit y détache changerait le script de la nuit suivante.
#
# Les étapes portent les noms de `structure\DemoWatchLib::STEPS`, et la première qui échoue s'écrit dans `failure` du
# fichier de nuit, que la production lit à 7 h 30. Jusqu'à l'étape switch, rien de ce que sert la démo n'a changé : une
# nuit ratée avant elle laisse la veille entière. Un arrêt pendant switch peut laisser les bases de la nuit sous le
# code de la veille, ce que la veille du matin dit par `failure` et par le commit. base/structure/test/DemoNightSentinel.t.php compare ce fichier au code PHP.
#
# Le dépôt commence par retirer le témoin, ce qui réveille aussi la nuit : un témoin absent, ou déjà importé, la fait
# sortir sans rien écrire.

set -Eeuo pipefail

umask 022

readonly DEPOT=/srv/otf-depot
readonly TREE=/var/www/otf-demo
readonly IMAGES=/var/lib/otf-nuit/images
readonly NIGHT_FILE=/var/lib/otf-nuit/night.json
readonly SEEN_FILE=/var/lib/otf-nuit/refus-vus
readonly REFUSALS_FILE=/run/otf-demo-pare-feu/refus
readonly IMPORT_CNF=/etc/otf-demo/import.cnf
readonly SWITCH_CNF=/etc/otf-demo/bascule.cnf

readonly MANIFEST_VERSION=1
readonly BASES='demo_ouvretaferme demo_structure_1'
readonly DATA_FILES='demo_ouvretaferme.sql.gz demo_structure_1.sql.gz images.tar.gz'
readonly IMAGE_TYPES='plant-vignette|product-vignette|tool-vignette|structure-banner'

# Les plafonds bornent le disque qu'un dépôt peut remplir une fois décompressé.
readonly DUMP_MAX=17179869184
readonly IMAGES_MAX=4294967296
readonly IMAGES_MEMBERS_MAX=500000

# Une ligne qui commence par une commande du client mysql. mysqldump n'en écrit aucune : une seule refuse le dump,
# en plus de --binary-mode, qui les coupe au client.
readonly CLIENT_COMMAND='^[[:space:]]*(\\|(\?|source|tee|notee|system|connect|use|delimiter|charset|pager|nopager|edit|ego|go|print|prompt|rehash|status|warnings|nowarning|exit|quit|help|resetconnection|query_attributes|ssl_session_data_print)([[:space:]]|;|$))'

# Un membre de l'archive des images : `<type>/<hash>.<ext>`, ses réglages en `.txt` et ses formats en
# `<type>/<format>/<hash>.<ext>` (`DemoExportLib::getImagePaths()`).
readonly IMAGE_MEMBER="^(${IMAGE_TYPES})/([0-9]+(x[0-9]+)?/)?[A-Za-z0-9]{19}[pjg]\\.(png|jpg|gif)(\\.txt)?$"

previous() {
	jq -r --arg field "$1" '.[$field] // empty' "$NIGHT_FILE" 2> /dev/null || true
}

previousBuiltAt=$(previous builtAt)
previousCommit=$(previous commit)
previousImportedAt=$(previous importedAt)

sql() {
	mysql --defaults-extra-file="$1" --batch --skip-column-names -e "$2"
}

countTables() {
	sql "$1" "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = '$2'"
}

# Les noms de tables viennent d'un dump : ils sont cités, accent grave doublé.
dropTables() {

	local statement

	statement=$(sql "$1" "SET SESSION group_concat_max_len = 1048576; SELECT CONCAT('DROP TABLE ', GROUP_CONCAT(CONCAT('\`', table_schema, '\`.\`', REPLACE(table_name, '\`', '\`\`'), '\`') SEPARATOR ', ')) FROM information_schema.tables WHERE table_schema = '$2'")

	if [ "$statement" != 'NULL' ]; then
		sql "$1" "SET FOREIGN_KEY_CHECKS = 0; $statement"
	fi

}

# Le fichier de nuit, réduit aux champs de `DemoWatchLib::FIELDS` que la nuit connait : `head` se lit dans le dépôt
# par la démo elle-même. Les refus du pare-feu sont ceux comptés depuis la nuit précédente ; un compteur plus bas que
# le dernier vu dit un redémarrage, et compte alors en entier. Sans pare-feu sur la machine, `blocked` vaut zéro : la
# veille du matin attend un entier.
writeNight() {

	local cumulative='0' at='' seen blocked blockedAt=''

	seen=$(cat "$SEEN_FILE" 2> /dev/null || true)
	[[ "$seen" =~ ^[0-9]+$ ]] || seen='0'

	# Un compteur présent et illisible arrête la nuit à l'étape manifest. Le dernier vu reste alors ce qu'il était :
	# remis à zéro, il ferait compter une seconde fois, la nuit suivante, des refus déjà signalés.
	if [ -e "$REFUSALS_FILE" ]; then
		cumulative=$(sed -n 1p "$REFUSALS_FILE" 2> /dev/null || true)
		at=$(sed -n 2p "$REFUSALS_FILE" 2> /dev/null || true)
		[[ "$cumulative" =~ ^[0-9]+$ ]] || cumulative=$seen
	fi

	if [ "$cumulative" -ge "$seen" ]; then
		blocked=$((cumulative - seen))
	else
		blocked=$cumulative
	fi

	if [ "$blocked" -gt 0 ] && [ -n "$at" ]; then
		blockedAt=$(date -d "$at" '+%Y-%m-%d %H:%M:%S' 2> /dev/null || true)
	fi

	jq -n \
		--arg builtAt "$1" --arg commit "$2" --arg importedAt "$3" --arg failure "$4" \
		--argjson blocked "$blocked" --arg blockedAt "$blockedAt" \
		'def nullable: if . == "" then null else . end; {builtAt: ($builtAt | nullable), commit: ($commit | nullable), importedAt: ($importedAt | nullable), failure: ($failure | nullable), blocked: $blocked, blockedAt: ($blockedAt | nullable)}' \
		> "$NIGHT_FILE.tmp"

	mv -f "$NIGHT_FILE.tmp" "$NIGHT_FILE"

	printf '%s\n' "$cumulative" > "$SEEN_FILE.tmp"
	mv -f "$SEEN_FILE.tmp" "$SEEN_FILE"

}

# Une étape qui échoue garde la dernière nuit réussie dans le fichier, et y pose son nom.
fail() {

	trap - ERR

	echo "nuit de la démo, arrêt à l'étape ${STEP}${1:+ : $1}" >&2

	writeNight "$previousBuiltAt" "$previousCommit" "$previousImportedAt" "$STEP"

	exit 1

}

STEP=manifest

trap 'fail' ERR

if [ ! -f "$DEPOT/verrou" ]; then
	exit 0
fi

exec 9< "$DEPOT/verrou"
flock 9

readonly MANIFEST="$DEPOT/manifest.json"

if [ ! -f "$MANIFEST" ]; then
	exit 0
fi

builtAt=$(jq -r '.builtAt | strings' "$MANIFEST")

if [ "$builtAt" = "$previousBuiltAt" ]; then
	exit 0
fi

# Le pare-feu de la machine est facultatif (décidé le 2026-11-15) : le pas root de l'unité ne rend ce fichier que si
# la table est chargée, et son absence n'arrête pas la nuit. Présent, il doit se lire : un zéro mis à la place d'un
# compteur illisible ferait taire la veille du matin sur un pare-feu qui refuse.
if [ -e "$REFUSALS_FILE" ]; then
	[[ "$(sed -n 1p "$REFUSALS_FILE" 2> /dev/null || true)" =~ ^[0-9]+$ ]] || fail 'compteur du pare-feu illisible'
fi

[ "$(jq -r '.version' "$MANIFEST")" = "$MANIFEST_VERSION" ] || fail 'version du témoin'
[[ "$builtAt" =~ ^[0-9]{4}-[0-9]{2}-[0-9]{2}\ [0-9]{2}:[0-9]{2}:[0-9]{2}$ ]] || fail 'builtAt'

commit=$(jq -r '.commit | strings' "$MANIFEST")
[[ "$commit" =~ ^[0-9a-f]{40}$ ]] || fail 'commit'

[ "$(jq -r '[.files[].name] | join(" ")' "$MANIFEST")" = "$DATA_FILES" ] || fail 'fichiers du témoin'
[ "$(jq -r '.bases | keys_unsorted | join(" ")' "$MANIFEST")" = "$BASES" ] || fail 'bases du témoin'

STEP=fingerprint

while read -r name sha256 size; do

	file="$DEPOT/$name"

	if [ ! -f "$file" ] || [ -L "$file" ]; then
		fail "$name absent"
	fi

	[ "$(stat -c %s "$file")" = "$size" ] || fail "$name, taille"
	[ "$(sha256sum < "$file" | cut -d ' ' -f 1)" = "$sha256" ] || fail "$name, empreinte"

done < <(jq -r '.files[] | "\(.name) \(.sha256) \(.size)"' "$MANIFEST")

while read -r base; do

	dump="$DEPOT/$base.sql.gz"

	[ "$(zcat -- "$dump" | head -c "$((DUMP_MAX + 1))" | wc -c)" -le "$DUMP_MAX" ] || fail "$base, taille décompressée"

	clientLines=$(zcat -- "$dump" | grep -c -i -E "$CLIENT_COMMAND" || true)
	[ "$clientLines" = '0' ] || fail "$base, $clientLines commandes du client"

done < <(printf '%s\n' $BASES)

STEP=commit

git -C "$TREE" fetch --quiet origin
git -C "$TREE" cat-file -e "$commit^{commit}"
git -C "$TREE" merge-base --is-ancestor "$commit" origin/main

STEP=import

# Chaque base passe par sa base de transit, que seul le compte d'import peut écrire : la démo sert encore la veille.
while read -r base; do

	transit="demotoday_${base#demo_}"

	tables=$(jq -r --arg base "$base" '.bases[$base]' "$MANIFEST")
	[[ "$tables" =~ ^[0-9]+$ ]] || fail "$base, nombre de tables du témoin"

	dropTables "$IMPORT_CNF" "$transit"

	zcat -- "$DEPOT/$base.sql.gz" | head -c "$DUMP_MAX" | mysql --defaults-extra-file="$IMPORT_CNF" --binary-mode --system-command=OFF --local-infile=0 "$transit"

	[ "$(countTables "$IMPORT_CNF" "$transit")" = "$tables" ] || fail "$base, $tables tables attendues"

done < <(printf '%s\n' $BASES)

STEP=images

archive="$DEPOT/images.tar.gz"

members=$(tar -tzf "$archive" | wc -l)
[ "$members" -le "$IMAGES_MEMBERS_MAX" ] || fail "$members membres"

# tar cite un caractère de contrôle dans un nom (\n), qui sort donc du motif.
unexpected=$(tar -tzf "$archive" | grep -c -v -E "$IMAGE_MEMBER" || true)
[ "$unexpected" = '0' ] || fail "$unexpected membres hors des types publiés"

notRegular=$(tar -tvzf "$archive" | grep -c -v '^-' || true)
[ "$notRegular" = '0' ] || fail "$notRegular membres qui ne sont pas des fichiers"

size=$(tar -tvzf "$archive" | awk '{ total += $3 } END { print total + 0 }')
[ "$size" -le "$IMAGES_MAX" ] || fail 'taille des images'

# Les images de la veille restent servies par le lien `actuel` jusqu'à la bascule.
if [ "$(readlink "$IMAGES/actuel" || true)" = 'a' ]; then
	next='b'
else
	next='a'
fi

mkdir -p -- "$IMAGES"
rm -rf -- "${IMAGES:?}/$next"
mkdir -- "$IMAGES/$next"

tar -xzf "$archive" -C "$IMAGES/$next" --no-same-owner --no-same-permissions --no-overwrite-dir

STEP=switch

# Un seul RENAME TABLE pour les deux bases : la démo passe de la veille à la nuit sans état intermédiaire. Chaque
# table servie part dans la base de la veille, vidée avant, puis chaque table de transit prend sa place.
renames=''

while read -r base; do

	suffix=${base#demo_}

	dropTables "$SWITCH_CNF" "demoyesterday_$suffix"

	part=$(sql "$SWITCH_CNF" "SET SESSION group_concat_max_len = 1048576; SELECT GROUP_CONCAT(CONCAT('\`', table_schema, '\`.\`', REPLACE(table_name, '\`', '\`\`'), '\` TO \`', IF(table_schema = 'demo_$suffix', 'demoyesterday_$suffix', 'demo_$suffix'), '\`.\`', REPLACE(table_name, '\`', '\`\`'), '\`') ORDER BY table_schema = 'demo_$suffix' DESC SEPARATOR ', ') FROM information_schema.tables WHERE table_schema IN ('demo_$suffix', 'demotoday_$suffix')")

	if [ "$part" != 'NULL' ]; then
		renames="${renames:+$renames, }$part"
	fi

done < <(printf '%s\n' $BASES)

sql "$SWITCH_CNF" "RENAME TABLE $renames"

git -C "$TREE" checkout --quiet --detach "$commit"

ln -s -f -n "$next" "$IMAGES/actuel.tmp"
mv -T -f "$IMAGES/actuel.tmp" "$IMAGES/actuel"

# Le cache de la démo porte les données de la veille, sous le préfixe que main/Lime.s.php pose d'après `MainSetting::REDIS_PREFIX`.
redis-cli --scan --pattern 'demo:*' | xargs -r -d '\n' redis-cli del > /dev/null

trap - ERR

writeNight "$builtAt" "$commit" "$(date '+%Y-%m-%d %H:%M:%S')" ''
