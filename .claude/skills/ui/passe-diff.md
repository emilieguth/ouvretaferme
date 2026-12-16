# Passe sur un diff CSS (après livraison)

Annexe du skill `ui` (`.claude/skills/ui/SKILL.md`), lue en entier avant la première commande de la passe.

**Cette passe est obligatoire avant toute livraison d'écran, et la session qui livre la joue
elle-même quand aucune session `ui` ne tient le chantier** (protocole, « La passe `ui` est
obligatoire »). Elle commence par la sonde d'aération `.claude/recette/spacing.js`, aux six
largeurs et sur chaque panneau ouvert, puis enchaîne les commandes ci-dessous.

**Les annexes que le diff touche se lisent en entier avant la première commande** (« Les annexes ») :

| Le diff touche | Annexe obligatoire |
|---|---|
| un `.css` | `css.md` |
| un `.u.php`, un `.v.php`, `Design.u.php`, un libellé | `conventions.md` |
| un `@media` à 767 ou 575 px, une classe `-sm-down`, une page de `PAGES` (`SocleContradictionSentinel`) | `mobile.md` |

Le verdict nomme chaque annexe lue. Une annexe que le diff touche et que le verdict ne nomme pas
renvoie la passe.

**L'équilibre de la place se juge sur l'écran livré comme sur une planche**, qu'il y ait eu
planche ou non. Le contrôle est celui du skill `maquetteur` (« Une direction se juge aussi sur la
place qu'elle répartit entre voisins ») : colonne par colonne, sur chaque ligne d'un tableau et
chaque rangée de blocs, avec les données réelles, aucun texte tassé ni contenu repoussé contre un
bord à côté d'un grand vide. Il se joue à 1199, à 360 **et à 1560**, parce qu'un tableau qui tient à
1199 peut s'ouvrir en vide au-delà, et c'est là que travaille l'utilisateur.

⚠️ **`git diff HEAD` ne voit pas un fichier non suivi.** Une feuille neuve, qui n'existait pas au
commit précédent, sortait verte de chacune des quatre commandes de
cette passe, sans que rien ne le signale : la passe ne disait pas « rien trouvé », elle n'avait
rien lu. Les commandes ci-dessous construisent donc
d'abord la liste des feuilles, suivies et non suivies, et lisent une feuille neuve **en entier**.

```bash
# La liste, une bonne fois : modifiées (diff) ET neuves (non suivies).
git diff --name-only HEAD -- '*.css' > /tmp/css-lot.txt
git ls-files --others --exclude-standard -- '*.css' >> /tmp/css-lot.txt
sort -u /tmp/css-lot.txt | tee /tmp/css-lot-final.txt

# Les lignes à examiner : les « + » du diff pour une feuille modifiée, tout le fichier pour une
# feuille neuve. `git diff --no-index /dev/null <fichier>` rend une feuille neuve sous la même
# forme que le diff, donc une seule expression suffit ensuite.
xargs -a /tmp/css-lot-final.txt -I {} sh -c 'git diff HEAD -- "{}" | grep -q . && git diff HEAD -- "{}" || git diff --no-index /dev/null "{}"' > /tmp/css-lignes.txt
wc -l /tmp/css-lignes.txt

# !important nouveaux : à justifier un par un
grep -n '^+.*!important' /tmp/css-lignes.txt

# Valeurs figées là où un token existe
grep -nE '^\+.*(#[0-9a-fA-F]{3,6}|border-radius:\s*[0-9]|box-shadow:)' /tmp/css-lignes.txt

# Espacements écrits en rem : chacun passe au token de son pas, var(--space-md). Étalon :
# `printf '+\tgap: 1.25rem;\n' | grep -cE '^\+.*(margin|padding|gap)[a-z-]*\s*:[^;]*[0-9]rem'` rend 1.
grep -nE '^\+.*(margin|padding|gap)[a-z-]*\s*:[^;]*[0-9]rem' /tmp/css-lignes.txt

# Breakpoints hors échelle
grep -nE '^\+.*@media' /tmp/css-lignes.txt | grep -vE '(767|575|991|1199|449|399|1599|768|576|992|1200|450|400|1600)px'

# Sélecteurs non bornés dans une feuille de package : le CSS s'accumule en navigation ajax
grep -nE '^\+\s*\[data-wrapper|^\+\s*\.(btn|card|title|list|row|item)[ ,{:]' /tmp/css-lignes.txt

# Classes util-* inventées : posées dans le lot (PHP ou CSS) sans règle dans aucune feuille du dépôt.
# Contrôle du contrôle : la liste des définies doit rendre plusieurs centaines de lignes, jamais
# zéro ni une poignée, seule façon de voir que la commande a lu le dépôt (287 le 2026-09-11,
# 389 le 2026-09-24 : le nombre monte à chaque lot, le comparer à celui d'hier ne prouve rien), et
# `printf 'class="util-invente"' | grep -ohE 'util-[a-z0-9-]+[a-z0-9]' | comm -23 - /tmp/util-defined.txt` doit rendre util-invente.
git grep --untracked -ohE '\.util-[a-z0-9-]+' -- '*.css' ':!main/main/nodejs' | sed 's/^\.//' | sort -u > /tmp/util-defined.txt
wc -l < /tmp/util-defined.txt
git diff HEAD --name-only; git ls-files --others --exclude-standard
# (remplacer <fichiers du lot> par la liste ci-dessus)
grep -ohE 'util-[a-z0-9-]+[a-z0-9]' <fichiers du lot> | sort -u | comm -23 - /tmp/util-defined.txt

# Châssis du design system redéfini dans une feuille de package : un sélecteur qui vise un util-*
# ou un th depuis une feuille qui n'est ni reboot.css ni component.css. Chaque ligne se justifie
# ou se retire.
grep -nE '^\+.*(\.util-[a-z0-9-]+|\bth\b)[^{]*\{' /tmp/css-lignes.txt

# Retouche d'un composant déjà retouchée ailleurs : les feuilles de package qui visent un composant
# que les lignes ajoutées visent, celles du lot comprises. La même propriété dans une autre feuille
# fait entrer la variante au socle dans le lot. Les préfixes sont les COMPONENT_PREFIXES de
# SocleContradictionSentinel. Étalon : printf ' .ctx .badge {\n+.x .util-deck {\n' passé aux deux
# premiers grep rend .util-deck seul, et `.tab` ne ramène pas `.table`.
grep '^+' /tmp/css-lignes.txt | grep -ohE '\.(util-|btn|badge|form-|field-|input-|dropdown|tab|panel|tr-|td-|tbody-|thead-|autocomplete|pagination|nav)[a-z0-9-]*' | sort -u | sed 's/^\./[.]/' | xargs -I{} git grep -nE '{}([^a-z0-9_-]|$)' -- '*/static/css/*.css' ':!main/main/static/css' ':!framework/util/static/css'

# Classe du package posée sur un composant : les attributs class ajoutés au PHP du lot, sous les
# deux formes du dépôt (class="…" et 'class' => '…'), qui cumulent un composant et une autre classe.
# Une autre classe stylisée par la feuille du package retouche le composant sans que
# PackageSubjectSentinel le voie : elle se juge comme une règle sur le composant. Les fichiers neufs
# s'y ajoutent par git diff --no-index /dev/null <fichier>. Étalon : les trois lignes
# +<div class="util-deck website-x">, +<a class="btn btn-primary"> et +['class' => 'util-block shop-x']
# passées au grep et à awk rendent la première et la troisième.
git diff -U0 HEAD -- '*.php' | grep '^+' | grep -oE "class(=\"|' => ')[^\"']*" | awk -F'\n' '{ n = split($NF, c, /[^A-Za-z0-9_-]+/); k = 0; o = 0; for(i = 2; i <= n; i++) { if(c[i] ~ /^(util-|btn|badge|form-|field-|input-|dropdown|tab|panel|tr-|td-|tbody-|thead-|autocomplete|pagination|nav)/) k = 1; else if(c[i] != "") o = 1 } if(k && o) print }'

# Le sujet des règles neuves, dès qu'une feuille de package est touchée
php framework/lime.php -e dev dev/test package=design file=PackageSubjectSentinel

# Le test-sentinelle du design system, dès que component.css, reboot.css ou Design.u.php est touché
php framework/lime.php -e dev dev/test package=design file=DesignSystemSentinel

# L'échelle d'espacements, dès qu'une feuille est touchée
php framework/lime.php -e dev dev/test package=design file=SpaceScaleSentinel

```

**Chaque commande rend sa sortie collée dans le verdict, y compris le `0`.** Une commande écrite ici
n'est pas une commande exécutée.

⚠️ **Et prouver que la passe sait trouver avant de la croire verte** : introduire un `!important`
dans une feuille neuve du lot, relancer, vérifier qu'elle le nomme, l'enlever. Sans ce geste, un vert
ne distingue pas « rien à signaler » de « rien lu ».

- ⚠️ **Cette preuve ne se joue pas dans l'arbre, qui est partagé** : on la joue sur `/tmp/css-lignes.txt`,
  la copie des lignes ajoutées que la passe vient d'extraire. La commande est prouvée sans qu'une
  autre session voie passer un `!important` dans un fichier qu'elle relit au même moment.
- **La sonde d'aération se colle sans ses commentaires** dans `javascript_tool`, sinon l'appel
  devient énorme pour rien ; elle marche telle quelle en `spacingProbe(iframe.contentWindow)` pour
  chaque largeur suivante.

Puis lecture : châssis réécrit dans le package (fond, bordure, ombre, radius, grille de cartes) alors qu'un `util-*` existe ; composant nouveau absent de `Design.u.php` ; rendu à 360 px.
