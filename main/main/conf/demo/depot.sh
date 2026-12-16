#!/bin/sh
# La seule commande que la clé de publication de la production peut jouer sur le serveur de la démo, sous le compte
# www-data (`command=` de sa ligne dans /var/www/.ssh/authorized_keys). Ce compte sert aussi la démo, joue la nuit et
# possède l'arbre et les images : ce `case` est donc tout ce qui sépare la clé de la production du code que sert la
# démo. Une copie root:root en /usr/local/sbin/otf-demo-depot, jamais ce fichier de l'arbre, que ce même compte peut
# réécrire.
#
# Chaque connexion porte une commande de `structure\DemoExportLib::getRemoteCommands()`, comparée ici caractère pour
# caractère et jamais évaluée : tout le reste est refusé. base/structure/test/DemoNightSentinel.t.php compare les
# motifs du `case` à ces chaines.
#
# Le verrou est celui que la nuit tient du début à la fin : aucun fichier ne change entre ses empreintes et son import.
# L'attente reste sous SEND_TIMEOUT de la production, qui coupe l'envoi entier au-delà.
#
# Rien n'est écrit sur la sortie : la production ne lit que le code de retour.

set -eu

umask 027

cd /srv/otf-depot

# Une écriture suit un lien, et ce compte possède aussi l'arbre et les images que sert la démo : un nom du dépôt qui
# est un lien arrête la connexion, pour le verrou comme pour chaque fichier reçu. Le nom reçu est retiré avant d'être
# écrit, ce qui détache aussi un lien physique, et `mv -T` remplace le nom final au lieu d'entrer dans un dossier lié.
if [ -L /srv/otf-depot/verrou ]; then
	exit 1
fi

exec 9>>/srv/otf-depot/verrou
flock -w 1500 9

# Écrit l'entrée dans le fichier nommé, sous un plafond : un octet de plus que le plafond dit un envoi trop gros, et
# le fichier est retiré. Le dossier et le fichier sont à www-data, et fermés aux autres comptes (umask).
receive() {

	if [ -L "$1" ]; then
		exit 1
	fi

	rm -f "$1"

	head -c "$(($2 + 1))" > "$1"

	if [ "$(stat -c %s "$1")" -gt "$2" ]; then
		rm -f "$1"
		exit 1
	fi

}

# Les dumps et l'archive tiennent bien en dessous de 4 Gio, le témoin en quelques kilo-octets. Huit noms fixes, les quatre
# fichiers et leur `.tmp` : le dossier ne peut pas dépasser deux fois la somme des plafonds.
readonly DATA_MAX=4294967296
readonly MANIFEST_MAX=65536

case "${SSH_ORIGINAL_COMMAND:-}" in
	'rm -f manifest.json')
		rm -f manifest.json
		;;
	'cat > demo_ouvretaferme.sql.gz.tmp')
		receive demo_ouvretaferme.sql.gz.tmp "$DATA_MAX"
		;;
	'mv demo_ouvretaferme.sql.gz.tmp demo_ouvretaferme.sql.gz')
		mv -f -T demo_ouvretaferme.sql.gz.tmp demo_ouvretaferme.sql.gz
		;;
	'cat > demo_structure_1.sql.gz.tmp')
		receive demo_structure_1.sql.gz.tmp "$DATA_MAX"
		;;
	'mv demo_structure_1.sql.gz.tmp demo_structure_1.sql.gz')
		mv -f -T demo_structure_1.sql.gz.tmp demo_structure_1.sql.gz
		;;
	'cat > images.tar.gz.tmp')
		receive images.tar.gz.tmp "$DATA_MAX"
		;;
	'mv images.tar.gz.tmp images.tar.gz')
		mv -f -T images.tar.gz.tmp images.tar.gz
		;;
	'cat > manifest.json.tmp')
		receive manifest.json.tmp "$MANIFEST_MAX"
		;;
	'mv manifest.json.tmp manifest.json')
		mv -f -T manifest.json.tmp manifest.json
		;;
	*)
		exit 1
		;;
esac
