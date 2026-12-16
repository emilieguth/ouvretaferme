#!/bin/sh
# Le seul pas de la nuit de la démo qui tourne en root (`ExecStartPre=+` de otf-demo-nuit.service), parce que lire un
# compteur de nftables et remplir un de ses ensembles le demandent. Une copie root:root en
# /usr/local/sbin/otf-demo-pare-feu, jamais ce fichier de l'arbre, que possède www-data, le compte qui joue la nuit.
#
# 1. Il pose dans l'ensemble `github` de la table `inet otf_demo` les adresses de github.com, seule destination de
#    www-data : une adresse que GitHub change entre deux nuits ferait échouer l'étape commit.
# 2. Il écrit le compteur cumulé des refus en sortie et l'heure du dernier refus journalisé, que la nuit réduit à ce
#    qui est neuf depuis la précédente. Il ne remet rien à zéro : il joue aussi au réveil que provoque le
#    `rm -f manifest.json` du début d'un dépôt, et un compteur remis à zéro là perdrait la journée.
#
# Le fichier rendu vit dans un dossier de root : www-data le lit, il ne peut pas y poser un lien.

set -eu

# Le pare-feu de la machine est facultatif (décidé le 2026-11-15) : il peut être tenu hors d'elle, et son absence
# n'arrête pas la nuit. Sans la table, le pas ne rend aucun fichier, et c'est à cette absence que la nuit reconnait
# une machine sans pare-feu : un compteur resté d'un pare-feu retiré passerait pour celui d'un pare-feu chargé.
#
# Le fichier de règles, que root pose en installant le pare-feu, sépare « jamais posé » de « tombé » : avec lui, une
# table qui manque (nftables en échec au démarrage, table renommée, nft cassé par une mise à jour) arrête le pas, donc
# la nuit, que la veille du matin signale non importée. Sortir en 0 écrirait zéro refus sous un pare-feu qui ne filtre
# plus rien. Renoncer au pare-feu, c'est retirer ce fichier.
if ! command -v nft > /dev/null 2>&1 || ! nft list table inet otf_demo > /dev/null 2>&1; then

	if [ -e /etc/otf-demo/pare-feu.nft ]; then
		echo 'pare-feu de la démo, fichier de règles présent mais nft ou la table inet otf_demo manque' >&2
		exit 1
	fi

	rm -f /run/otf-demo-pare-feu/refus
	exit 0

fi

# Une résolution ratée laisse l'ensemble de la veille : la nuit échouera à l'étape commit si l'adresse a changé, et la
# veille du matin le dira sous ce nom.
addresses=$(getent ahostsv4 github.com | awk '{ print $1 }' | sort -u | paste -s -d , -) || addresses=''

if [ -n "$addresses" ]; then
	nft flush set inet otf_demo github
	nft add element inet otf_demo github "{ $addresses }"
fi

# La table est chargée : un compteur illisible arrête le pas, donc la nuit, parce qu'un zéro écrit à sa place ferait
# taire la veille du matin sur un pare-feu qui refuse. sh n'a pas de pipefail, d'où la lecture en deux temps.
counter=$(nft -j list counter inet otf_demo refus)
blocked=$(printf '%s' "$counter" | jq -e '[.nftables[] | select(.counter) | .counter.packets] | first') || blocked=''

case "$blocked" in
	'' | *[!0-9]*)
		echo 'pare-feu de la démo, compteur refus illisible' >&2
		exit 1
		;;
esac

blockedAt=$(journalctl -k -q --no-pager -o short-iso -n 1 -g 'otf-demo-out ' | cut -d ' ' -f 1)

install -d -o root -g root -m 0755 /run/otf-demo-pare-feu

printf '%s\n%s\n' "$blocked" "$blockedAt" > /run/otf-demo-pare-feu/refus.tmp
mv -f /run/otf-demo-pare-feu/refus.tmp /run/otf-demo-pare-feu/refus
