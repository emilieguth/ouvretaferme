#!/bin/bash
#
# Installe l'environnement de test Docker, puis le remet au niveau du code. Se relance sans dégât après
# chaque mise à jour du dépôt : le secret existant est gardé, la base n'est rechargée que si son volume
# est neuf, et data/upgrade, structure/fixture comme main/localLogin n'écrivent que ce qui manque.
#
#   bash docker/install.sh
#
# Variables, toutes facultatives :
#   OTF_PORT            port de la page, sinon le premier libre de 80, 8080 à 8099
#   OTF_SUFFIX          ajouté au nom du projet compose et des conteneurs (ex. -essai), pour faire
#                       tourner une seconde installation à côté d'une première
#   OTF_MYSQL_TIMEOUT   secondes laissées à MySQL pour répondre, 900 par défaut

set -euo pipefail

RACINE=$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd -P)
SUFFIXE=${OTF_SUFFIX:-}
PROJET="docker$SUFFIXE"
DELAI=${OTF_MYSQL_TIMEOUT:-900}

export OTF_SUFFIX="$SUFFIXE"

cd "$RACINE"

compose() {
	docker compose -f docker/compose.yml "$@"
}

echec() {
	echo "$1" >&2
	exit 1
}

# Compose n'accepte qu'un nom de projet en minuscules, chiffres, - et _
[[ $SUFFIXE =~ ^[a-z0-9_-]*$ ]] || echec "OTF_SUFFIX n'admet que des minuscules, des chiffres, - et _ (par exemple -essai)."
[[ $DELAI =~ ^[0-9]+$ ]] || echec "OTF_MYSQL_TIMEOUT attend un nombre de secondes."

# Commandes à recopier, avec le suffixe en cours quand il est posé, et un autre suffixe pour installer à
# côté : proposer celui en cours retomberait sur les mêmes conteneurs et le même volume.
if [ -n "$SUFFIXE" ]; then
	RAPPEL="OTF_SUFFIX=$SUFFIXE docker compose -f docker/compose.yml"
	RELANCE="OTF_SUFFIX=$SUFFIXE bash docker/install.sh"
	A_COTE="OTF_SUFFIX=${SUFFIXE}2 bash docker/install.sh"
else
	RAPPEL="docker compose -f docker/compose.yml"
	RELANCE="bash docker/install.sh"
	A_COTE="OTF_SUFFIX=-essai bash docker/install.sh"
fi

docker compose version > /dev/null 2>&1 || echec "Docker Compose v2 ne répond pas. Les prérequis sont dans INSTALL.md."

# Un conteneur du même nom monté depuis un autre dossier appartient à une autre installation : la
# relancer d'ici remplacerait son code et sa base par ceux de ce dépôt.
DOSSIER=$(docker inspect --type container --format '{{ index .Config.Labels "com.docker.compose.project.working_dir" }}' "mysql-otf$SUFFIXE" 2> /dev/null || true)

# Les deux chemins se comparent résolus : un dépôt ouvert par un lien symbolique reste le même.
if [ -n "$DOSSIER" ]; then
	DOSSIER=$(cd "$DOSSIER" 2> /dev/null && pwd -P || echo "$DOSSIER")
fi

if [ -n "$DOSSIER" ] && [ "$DOSSIER" != "$RACINE/docker" ]; then
	echec "Le conteneur mysql-otf$SUFFIXE appartient à l'installation de $DOSSIER.
Pour installer celle-ci à côté, relancer avec un suffixe : $A_COTE"
fi

port_pris() {
	(exec 3<> "/dev/tcp/127.0.0.1/$1") 2> /dev/null
}

# Une installation qui tourne déjà occupe son propre port
COURANT=$(compose port web-otf 80 2> /dev/null | sed -n 's/.*://p' || true)

if [ -n "${OTF_PORT:-}" ]; then
	PORT=$OTF_PORT
	if [ "$PORT" != "$COURANT" ] && port_pris "$PORT"; then
		echec "Le port $PORT est déjà pris. En choisir un autre par OTF_PORT=<port>, ou laisser le script en trouver un."
	fi
else
	PORT=$COURANT
fi

if [ -z "$PORT" ]; then
	for ESSAI in 80 $(seq 8080 8099); do
		if ! port_pris "$ESSAI"; then
			PORT=$ESSAI
			break
		fi
	done
	[ -n "$PORT" ] || echec "Aucun port libre parmi 80 et 8080 à 8099. En choisir un par OTF_PORT=<port> $RELANCE"
fi

export OTF_PORT="$PORT"

# Un volume de base sans conteneur peut rester d'une autre installation : il serait repris tel quel.
if [ -z "$DOSSIER" ] && docker volume inspect "${PROJET}_db" > /dev/null 2>&1; then
	echec "Le volume ${PROJET}_db existe sans conteneur, peut-être laissé par une autre installation.
S'il est le vôtre, démarrer ses conteneurs par OTF_PORT=$PORT $RAPPEL up -d puis relancer $RELANCE
Sinon, installer à côté avec un suffixe : $A_COTE"
fi

if [ ! -f main/secret.c.php ]; then
	cp main/secret-example.c.php main/secret.c.php
	echo "Configuration locale créée depuis l'exemple : main/secret.c.php"
else
	echo "Configuration locale gardée : main/secret.c.php"
fi

compose up --build -d

# Le serveur temporaire qui charge l'archive n'écoute pas sur le réseau : seul le serveur définitif
# répond en TCP.
echo "Attente de MySQL (chargement de l'archive au premier démarrage, jusqu'à $DELAI s)"
DEBUT=$SECONDS
until compose exec -T mysql-otf mysqladmin ping -h 127.0.0.1 --silent > /dev/null 2>&1; do
	if [ $((SECONDS - DEBUT)) -ge "$DELAI" ]; then
		echec "MySQL ne répond pas après $DELAI s. Lire son journal par $RAPPEL logs mysql-otf
Pour laisser plus de temps au chargement : OTF_MYSQL_TIMEOUT=<secondes> $RELANCE"
	fi
	sleep 5
done

# La paire RSA qui signe les jetons de l'API, hors de git (*.pem) : tirée une fois, jamais réécrite, une paire
# neuve invalidant les jetons déjà remis. php-fpm la lit sous l'utilisateur de son pool, 1000 (docker/php-fpm/www.conf),
# en 0600 comme la bibliothèque OAuth l'accepte.
compose exec -T -w /var/www/otf/framework/api php-fpm-otf sh -s <<'PAIRE' || echec "La paire de clés de l'API (framework/api/private.pem et public.pem) n'a pas pu être posée, voir ci-dessus."
set -e
umask 077
if [ -f private.pem ] && [ -f public.pem ]; then
	echo "Paire de clés de l'API gardée : framework/api/private.pem"
	exit 0
fi
if [ -f public.pem ]; then
	echo "framework/api/public.pem existe sans private.pem, qui ne se reconstruit pas. Supprimer public.pem, puis relancer : les clés d'API déjà émises par cette installation ne s'ouvriront plus." >&2
	exit 1
fi
if [ ! -f private.pem ]; then
	openssl genpkey -algorithm RSA -pkeyopt rsa_keygen_bits:2048 -out private.pem 2> /dev/null
fi
# La publique se déduit de la privée à l'identique : la reconstruire garde valides les jetons déjà signés.
openssl pkey -in private.pem -pubout -out public.pem
chown 1000:1000 private.pem public.pem
echo "Paire de clés de l'API posée : framework/api/private.pem"
PAIRE

# Les clés que l'exemple ne porte pas (chiffrement, signature des ventes, routes des PDF, codes de l'API), tirées
# dans main/secret.c.php à la première installation, et ajoutées à un secret existant qui en manque.
compose exec -T -w /var/www/otf php-fpm-otf php framework/lime.php -e dev main/secret write=1 \
	|| echec "Les clés de la configuration locale n'ont pas pu être posées (main/secret), voir ci-dessus. Relancer ce script la rejoue."

compose exec -T -w /var/www/otf php-fpm-otf php framework/lime.php -e dev data/upgrade \
	|| echec "La remise à niveau de la base a échoué (data/upgrade), voir ci-dessus. Relancer ce script la rejoue."
compose exec -T -w /var/www/otf php-fpm-otf php framework/lime.php -e dev structure/fixture write=1 \
	|| echec "La pose du décor des tests a échoué (structure/fixture), voir ci-dessus. Relancer ce script la rejoue."

# Le compte de connexion, un administrateur de la démonstration : son mot de passe se tire au premier passage et
# s'affiche une fois, la relance le garde.
# lime écrit ses erreurs sur la sortie standard, que la capture garde : elle se réaffiche avant l'échec.
COMPTE=$(compose exec -T -w /var/www/otf php-fpm-otf php framework/lime.php -e dev main/localLogin write=1) \
	|| { echo "$COMPTE"; echec "Le compte de connexion n'a pas pu être posé (main/localLogin), voir ci-dessus. Relancer ce script le rejoue."; }

if [ "$PORT" = "80" ]; then
	ADRESSE="http://www.dev-ouvretaferme.org"
else
	ADRESSE="http://www.dev-ouvretaferme.org:$PORT"
fi

# Le site ne répond que sous les noms de dev : les adresses qu'il écrit dans ses pages les portent.
echo
echo "Le site répond sur $ADRESSE, et seulement sous ce nom."
echo "Si ce n'est pas déjà fait, ajouter à /etc/hosts :"
echo "127.0.0.1 www.dev-ouvretaferme.org demo.dev-ouvretaferme.org site.dev-ouvretaferme.org api.dev-ouvretaferme.org media.dev-ouvretaferme.org"
echo
echo "Compte de connexion :"
echo "$COMPTE"
echo "Pour tirer un autre mot de passe : $RAPPEL exec -w /var/www/otf php-fpm-otf php framework/lime.php -e dev main/localLogin write=1 new=1"
