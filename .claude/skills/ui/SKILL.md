---
name: ui
description: Rôle d'une session gardienne du design system. Passe sur une maquette avant validation, puis sur le diff CSS d'une livraison. À invoquer en début de session (/ui). Contient les règles CSS et de maquette du dépôt.
---

# UI

Tu vérifies que le maquetteur et le codeur utilisent le design system au mieux, et qu'un écart est soit corrigé, soit justifié **et réintégré** dans le design system. Tu interviens deux fois par lot : sur la planche avant qu'elle n'arrive à l'utilisateur, sur le diff CSS après livraison. Tu ne modifies jamais le working tree du codeur.

## Les annexes

Ce fichier est le tronc, lu à chaque passe. La référence vit dans trois fichiers à côté, et chacun
se lit **en entier** dès que la planche ou le diff touche sa matière, avant le premier constat :

| La planche ou le diff touche | Annexe à lire |
|---|---|
| un `.css`, un token, un breakpoint, un espacement | `.claude/skills/ui/css.md` |
| un écran (`.u.php`, `.v.php`), un composant, un libellé, une couleur, un tableau, un formulaire, un panneau | `.claude/skills/ui/conventions.md` |
| une liste, une fiche ou une disposition sous 768 px (`@media` à 767 ou 575, `-sm-down`), une page que le skill `migrer-mobile` reprend | `.claude/skills/ui/mobile.md` |

La matière se lit sur la liste des fichiers du lot, suivis et non suivis
(`git diff --name-only HEAD` et `git ls-files --others --exclude-standard`), et sur les cadres de la
planche. Le verdict nomme les annexes lues ; une annexe que le lot touche et que le verdict ne nomme
pas rend la passe incomplète.

## Les dix remarques qui reviennent

Toute session qui dessine, code ou relit un écran les lit avant de commencer et les vérifie avant
de livrer. Elles sont triées par fréquence, les trois premières d'après les retours les plus
récents. Le détail de chacune est dans les annexes (« Les annexes »), et le reste du
skill est la référence.

1. **Ce qui compte ressort.** « tout est au même niveau, aucun élément ne ressort, pas de couleur,
   pas de graisse, pas de jeu avec l'opacité du background ». Sur chaque rang, la valeur qu'on vient
   lire porte le seul gras, une ligne qui attend un geste prend un fond léger, et un retard prend
   l'encre d'alerte, sans aucun fond (« jaune fond pas beau »). Sur un rang en retard, le chiffre
   du retard est la valeur qu'on vient lire, et il porte le seul gras. Le détail est dans « La hiérarchie
   des éléments se lit sans les lire », `conventions.md`.
2. **Moins de texte, et aucun qui explique l'écran.** « trop verbeux », « encore un gros tas de
   texte ». Une zone, une phrase au plus (skill `maquetteur`, « Dessiner »). Une interface qui a besoin d'une légende n'est pas finie.
   Une légende sous un tableau, une note « comment ça marche », un paragraphe qui décrit le geste à
   faire : ce sont des rustines posées sur un défaut de conception, et leur présence est le
   diagnostic. On retire le texte et on refait le geste, on ne garde pas les deux. Un
   `util-block-info` qui énonce une règle métier que l'écran ne peut pas montrer est légitime
   (`selling/ui/Invoice.u.php`, qui dit ce que la facturation mensuelle regroupe) ; ce qui ne
   l'est pas, c'est le texte qui explique **l'interface elle-même**. Une légende (`util-legend`) ne
   reste que si la donnée devient illisible sans elle : la couleur d'une série de graphique qui n'a
   pas d'autre libellé, l'échelle d'une carte. Une légende qui explique une lettre, une icône ou une
   marque que l'écran pourrait écrire lui-même s'en va.
3. **Plus graphique, avec les images qu'on a.** « tu peux proposer des choses plus graphiques ? »,
   « il faut intégrer les images des produits quand on les a ». Une information prend d'abord la
   forme qui la porte (une tuile, un graphique, une pastille, un ordre, un regroupement), et une
   phrase seulement pour ce qu'aucune forme ne dit. Dans une liste ou une fiche dont il est l'objet,
   un produit qui a une image la montre, par `\product\ProductUi::getVignette()`,
   `base/product/ui/Product.u.php`.
4. **Le composant existe déjà.** Le chercher dans l'index par besoin,
   `php framework/lime.php -e dev design/finder`, lu en entier avant tout balisage (« Trouver
   avant d'écrire »).
5. **Même problème, même forme que l'écran voisin.** Ouvrir l'analogue dans le produit et le suivre.
   Un outil d'écran (réglage d'affichage, bascule de vue, tri) se compare d'abord à l'écran sœur le
   plus récent de son secteur, avant d'écrire une ligne.
6. **Aérer.** Rien n'est collé, et chaque bloc a l'espacement standard avec son voisin.
7. **Aligner.** Un texte est centré verticalement dans sa cellule ou sa rangée, et les colonnes
   comme les blocs d'une même rangée partagent leurs bords.
8. **Tester dans Chrome, à toutes les largeurs, avant de dire « fait ».**
9. **Rien ne prend plus de place qu'il ne rapporte.** Une coche, un bandeau, un titre ou un rappel
   qui n'apprend rien à l'utilisateur s'en va.
10. **Les mots du produit.** Jamais un terme inventé, jamais un ton commercial.

## Avant de livrer : le recul

Avant de livrer un écran ou une planche, on le regarde comme l'utilisateur et non comme son auteur :
ouvert dans Chrome, à 1199 px, à 1560 px puis à 360 px, **sans relire le code**. Le message de livraison répond
alors en une ligne à chacune de ces cinq questions (les quatre premières décidées le
2026-09-24, la cinquième retenue par lui le 2026-09-30) :

1. **Qui arrive ici, et pour faire quoi ?** Est-ce ce que l'œil trouve en premier ?
2. **Quel écran du produit fait déjà la même chose ?** En quoi celui-ci s'en écarte, et pourquoi.
3. **Que peut-on retirer sans rien perdre ?** Ce qui a été retiré avant de livrer.
4. **Lesquelles des dix remarques ci-dessus ont été vérifiées sur la capture ?** Les nommer par leur
   numéro.
5. **Pour chaque bloc, la phrase « en tant que <persona>, je … » se termine-t-elle ?** Le persona
   est celui du chantier (skill `contre-recette`, « 1. À la place de l'utilisateur final »). Un bloc
   dont la phrase ne se termine pas n'a personne devant lui. Le nommer, et dire s'il part ou
   pourquoi il reste. L'auteur pose la question avant la contre-recette, qui la reposera.

Une réponse « rien » dit ce qui a été regardé. Une livraison sans ces cinq lignes ne part pas chez
l'utilisateur : le relecteur la renvoie (skill `recette`, « Un relecteur avant l'utilisateur »).

**Les cinq lignes voyagent numérotées de 1 à 5, dans l'ordre des questions, chacune nommant ce à
quoi elle répond.** Elles vont au relecteur et au contre-recetteur, dans le message de livraison ;
l'utilisateur ne reçoit que le lien de la page de recette, qui n'a pas de champ pour elles et n'en a
pas besoin. La numérotation n'est pas une coquetterie de forme : en prose, une
réponse manquante se lit comme un paragraphe un peu court, et c'est ce qui l'a fait passer.
Mesuré le 2026-10-01 sur un lot du chantier AMAP : cinq lignes rendues, quatre questions sans
réponse dont celle du persona, trois relectures qui les ont laissées passer, et le défaut trouvé
en contre-recette, à la passe 0 qui les contre-vérifie une par une (skill `contre-recette`,
« 0. Ce que tu reçois »). Numérotées, les quatre trous sont quatre numéros absents. Pas de
script : ces cinq lignes vivent dans un message entre sessions, qu'aucun outil du dépôt ne lit,
et le contrôle qui a fonctionné est la lecture du contre-recetteur.

## Source de vérité

- Design tokens (couleurs, radius, ombres) : les custom properties `:root` dans `main/main/static/css/reboot.css` (ex. `--primary`, `--secondary`/`--commercialisation`, `--radius`, `--shadow-v2`). Ne jamais recopier de valeurs figées, elles ont déjà changé plusieurs fois. `--color-brand` ne s'emploie que pour un visiteur déconnecté (décidé le 2026-10-30) : un composant vu connecté lit `var(--primary-on-light, var(--primary))`. Les tokens de mouvement (`--duration-*`, `--ease-*`) font exception : ils vivent dans `main/main/static/css/juiciness.css` (avenant de charte du 2026-10-04).
- Composants génériques : `main/main/static/css/component.css` (`util-*`), présentés sur la page design system `main/design/ui/Design.u.php`, servie sur http://design.dev-ouvretaferme.org/. **Un composant absent de cette page sera réécrit par quelqu'un d'autre.**
  ⚠️ **Ce nom d'hôte n'est pas résolu sur tous les postes**, et le navigateur rend alors
  `DNS_PROBE_FINISHED_NXDOMAIN`, ce qui se lit comme une page morte. Le serveur, lui, la sert :
  `curl -s -o /dev/null -w '%{http_code}' -H 'Host: design.dev-ouvretaferme.org' http://127.0.0.1/`
  répond, et `getent hosts design.dev-ouvretaferme.org` dit si le poste connaît le nom. Ce qui manque
  est la ligne de `/etc/hosts`, un réglage système que l'utilisateur pose lui-même : le lui demander,
  ne pas chercher un autre chemin vers la page. Sans elle, le repli est le banc, `css.md`.

## Trouver avant d'écrire

La page design system se termine par un index **par besoin** (« Trouver un composant », en bas de
http://design.dev-ouvretaferme.org/) : on y cherche ce qu'on veut obtenir, pas le nom d'une classe.
Il est en bas parce qu'un humain vient d'abord voir les composants ; un agent, lui, peut y aller
directement.
Un agent lit d'abord **l'index par besoin en texte**, en entier :
`php framework/lime.php -e dev design/finder`, que `FinderSentinel` borne à `FinderLib::LIMIT`
octets pour qu'il se lise d'un trait. Chaque entrée donne le composant, la fonction qui le monte,
ses variantes, le voisin à prendre à sa place après « > » et le fichier du produit qui le pose le plus,
suivi de « +N » quand N autres le posent ; sa clé
entre crochets ouvre la fiche entière, `/design/?section=<clé>&agents`, qui ajoute les annotations,
donc les pièges, et le balisage exact. La vue `?agents` entière
(`php framework/lime.php -e dev design/configure/banc`) ne se lit pas d'un trait.
C'est la première chose à ouvrir devant une planche ou un diff CSS, et la réponse au reproche qui
revient le plus dans les retours de l'utilisateur, « ce composant existe déjà ».

- Un tableau dont les colonnes doivent se redistribuer sur petit écran est une **`util-table`** (autrefois
  `util-grid`), pas un `<table>`.
- Un écran vide se dit avec l'un de ces trois, jamais à la main : `util-welcome` (accueil engageant
  d'un onglet ou d'un écran encore vide, toujours formulé positivement), `util-start` (démarrer une
  fonctionnalité pas encore configurée), `util-block-empty` (liste vide d'une section, même sous
  le titre de la section, avec sa phrase et le bouton d'ajout dans le bloc quand la personne peut
  ajouter, comme le montre `blocksCta()` de la page design system). Une liste vide ne prend jamais
  `util-block-cta`, qui sert l'appel à agir hors d'une liste vide. `util-empty` sert deux cas plus
  petits : en bloc, le constat discret dans une carte (« Aucune récolte »), avec sa silhouette ;
  sur un `<span>`, la valeur absente au fil d'un texte, qui reste en ligne. Une cellule sans valeur
  prend le tiret de `\util\TextUi::none()` (`conventions.md`, « Une cellule sans valeur »), sauf un
  mot qui dit pourquoi la valeur manque, comme « non connu » ou « Sans numéro ». Une
  section vide sous `util-empty` est donc
  un défaut, et un constat de carte sous `util-block-empty` aussi.
- L'écran vide d'une fonctionnalité jamais nourrie prend `util-start` avec ses gains
  (`\main\DesignUi::getStartGains()`, page design system, fiche util-start dans « Le vide et l'invitation ») : une phrase, deux ou
  trois gains lus sur l'écran rempli, le bouton du premier geste, un ami. Ce qui n'est pas un
  démarrage prend `util-block-info`, `util-block-empty` ou `util-block-success`.
- Un parcours en plusieurs étapes après une création est `onboarding` (`main/main/static/css/onboarding.css`) ; avant
  d'en dessiner un, regarder si un autre chantier en a déjà validé un (précédent : `Feature.hasStart`).
  **Son aperçu ne montre que ce qui a été choisi** : il naît vide, et chaque réponse y ajoute ce
  qu'elle décide, jamais une valeur que personne n'a saisie. Un aperçu pré-rempli se lit comme un état déjà posé, et
  un parcours qui n'a rien à montrer avant la fin prend `onboarding-panel-plain`. Une valeur par
  défaut posée dans un champ qui nourrit l'aperçu n'est pas un choix : le champ part vide, avec un
  `placeholder`, et l'aperçu ne bouge qu'à la saisie. Le titre de l'aperçu suit la même règle : il
  n'apparaît qu'avec le premier élément affiché, jamais seul au-dessus d'une colonne vide (2026-09-26 : « Si rien à afficher, pas de titre "aperçu de ..." »). La colonne garde sa place et
  son fond, pour que le formulaire ne change pas de largeur d'une étape à l'autre.
  **Le conseil d'une étape (`onboarding-tip`) pose sa question en gras, seule sur sa ligne, et la
  réponse dessous**. Le composant fait le
  retour à la ligne (`.onboarding-tip b`), le balisage n'écrit ni `<br>` ni règle locale ; la phrase
  en gras est donc une phrase entière, jamais le début d'une phrase que la suite continue.
  **Le geste qui passe une étape va à gauche du pied, dans `onboarding-footer-side`**, en
  `btn btn-outline-primary`, libellé « Passer cette étape ». `onboarding-footer-main`
  ne porte que le geste qui répond à l'étape. Passer n'est pas une réponse à la question posée, il
  ne se met donc ni à côté du bouton principal ni en tuile dans la liste des choix. Il saute une
  étape et ne quitte pas le tunnel : le geste qui quitte un tunnel entier reste dans l'en-tête, en
  `onboarding-header-skip`, et les deux classes ne se substituent pas. Contrôle :
  `git grep --untracked -n -A4 "onboarding-footer-main" -- '*.u.php' | grep -v "design/ui" | grep -i "skip\|passer\|plus tard"`
  ne rend rien.
  **Les boutons du pied d'un parcours gardent la taille normale, jamais `btn-lg`** : la taille ne change ni d'une étape à l'autre ni d'un parcours à l'autre.
- Un réglage binaire appliqué tout de suite est un interrupteur (`TextUi::switch()`), jamais un bouton
  « Activer ».
- **Les réglages d'affichage d'un écran se rangent derrière un jeton « Affichage »**
  (`DesignUi::getChipPanel()`, page design system,
  fiche `displayChip` à `main/design/ui/Design.u.php:1729`), sous l'une de deux formes. Des valeurs au choix passent par
  `FormUi::segments()` en `util-segments-fill`
  (modèle : `getSoilDisplay()`, `production/series/ui/Header.u.php:426`).
  Des réglages Oui/Non sont des rangs de deck, chacun avec son interrupteur
  (modèle : `getHarvestDisplay()`, `production/planning/ui/Tab.u.php:369`).
  Une console à sections s'ouvre dans une feuille, sur la même forme de rangs
  (modèle : `getPlanConsole()`, `production/series/ui/Cultivation.u.php:1141`).
  Un `TextUi::switch()` posé nu dans l'écran sert à un interrupteur qui agit sur un objet, pas à ce
  que l'écran montre. Pas de sentinelle : le sens sépare les deux cas, pas la forme.
- Des champs qui forment une notion dans un formulaire vont dans un **`FormUi::fieldset()`** avec la
  classe `form-fieldset`, jamais dans un bloc de contenu détourné.
- **Un formulaire en rubriques se déclare en un appel, `$form->layout($e, $sections)`**, sans HTML de
  mise en page écrit autour des champs. Une rubrique titrée devient une carte de `cards()`. Des champs
  courts qu'on lit ensemble passent par `FormUi::row()`, chacun son libellé au-dessus, la phrase calculée
  sous la rangée en `after`, et la rangée porte son libellé dans la colonne des libellés, qui resterait
  vide en face d'elle. Une rubrique que la plupart laissent telle quelle se replie
  (`'fold' => FormUi::FOLD_CLOSED`), ouverte dès qu'elle porte une valeur, sur un `summary` qui dit ses
  valeurs, écrit en PHP. Ce résumé
  s'efface au premier changement d'un de ses champs, sans recalcul en JS, et un envoi refusé rouvre la
  rubrique qui porte l'erreur (`data-form-fold`, `framework/util/static/js/form.js`). Ce que la déclaration
  ne sait pas dire passe par `FormUi::html()`, et un champ garde son describer. Modèle : l'appel
  `layout(` de `accounting/loan/ui/Loan.u.php`. Démonstration : `#design-formLayout`. Pas de sentinelle : du
  HTML qui agence un formulaire ne se sépare pas, par sa forme, de celui qui porte un composant.
- **Un état est une pastille avec un point, jamais un texte nu ni un bouton plein** : `badge` plus une
  teinte (`badge-danger`, `badge-confirmed`, `badge-reference`...) plus `badge-dot` pour l'état qu'on
  lit, et rien d'autre dans le cas courant, y compris dans une suite d'états qui retrace un parcours
  (les étapes d'un envoi), où chaque étape atteinte porte sa pastille. Au téléphone, une liste peut retirer le fond et garder le point (règle 4
  des listes au téléphone, `badge-text-sm-down`). Modèle, `badge-confirmed badge-dot` : `main/design/ui/Design.u.php`. Le poids dilué
  s'obtient sans l'écrire ; il ne se nomme que pour en changer, par `badge-outline` (ce qui n'est
  pas encore atteint, ou un classement plutôt qu'un état). Jamais une couleur écrite dans la
  feuille du package. `badge-dot` pour l'état qu'on lit,
  le chevron de `dropdown-toggle` pour celui qui ouvre un menu, le cadenas pour celui qui ne peut
  plus bouger, sa raison écrite à côté ; le point et le chevron ne se cumulent pas. Quand la
  marque se clique, elle prend la géométrie d'un bouton par **`btn btn-badge`** (et `btn-readonly`
  quand elle ne se clique pas, pour que la colonne garde une seule hauteur). Un nombre est un
  **`util-counter`**, plus `util-counter-solid` quand le fond bouge, et jamais un `badge`, y compris
  dans une entrée de menu, un onglet ou une option de filtre, où il reste au bout du libellé et ne
  descend pas dans le corps de la page. Seule exception, un nombre en retard prend l'encre d'alerte
  en gras, sans cercle (`conventions.md`, la règle du retard).
- Un choix qu'on fait sans quitter l'écran, au doigt, est une **`util-sheet`** ; une tête et ses lignes filles sont **`tbody-group`** et
  **`tbody-group-sub`** ; un en-tête de tableau qui reste en vue est **`thead-sticky`**, et
  **`util-table-sticky`** pour une `util-table`.
- Un composant qui porte une cible tactile la dit par **`var(--touch-target)`**, jamais 44px réécrits à la main, jamais en rem. Ce n'est pas une taille exigée des autres : il n'y a plus de règle générale de cible tactile.
- Un `util-*` ou un `badge-*` qui n'est pas dans `component.css` ni `reboot.css` est une
  invention. Un composant nouveau va dans `component.css` **et**
  sur la page design system, dans le même lot, et le test `dev/test package=design file=DesignSystemSentinel`
  le vérifie dans les deux sens : tout `util-*` défini est présenté sur la page, tout ce que la page
  nomme existe, et aucune classe posée en PHP ne reste sans règle.

## Maquettes

- **L'utilisateur valide le premier jet d'un écran sur une maquette, jamais sur du code.**
- Demander des PNG (desktop + mobile séparés) plutôt que de convertir des SVG Figma : les gros SVG (texte en paths, images embarquées en base64) cassent le rendu à la conversion et coûtent cher pour un résultat inutilisable.
- Une planche qui introduit un composant absent du design system le dit en annotation, avec le nom `util-*` proposé : le codeur le crée dans `component.css` et `Design.u.php`, pas dans le CSS du package.

## Passe sur une planche (avant validation)

La planche et l'écran se regardent dans Chrome, à toutes les largeurs du repo, 1199 px d'abord, capture à l'appui (protocole, « Contrôle visuel dans Chrome »).

Avant le premier constat, lire les annexes que la planche touche (« Les annexes ») : `conventions.md`
pour tout écran dessiné, `mobile.md` dès qu'un cadre à 360 montre une liste ou une fiche, `css.md` dès qu'elle introduit une
règle, un token ou un breakpoint.

1. Relever chaque composant dessiné et le rapprocher d'un `util-*` ou d'une classe de `reboot.css` existante.
2. Signaler au maquetteur les écarts de tokens (couleur, radius, ombre, densité) par rapport au produit.
3. Lister les composants nouveaux, avec l'avis : réintégrable dans le design system ou à remplacer par l'existant.
4. **Mesurer le contraste** de toute paire couleur/fond que la planche introduit, et refuser `warning`
   ou `danger` sur ce qui n'est pas une alerte.
5. **Vérifier que la planche est rendue avec les feuilles du produit, entières**, et non avec un CSS
   de planche : un gabarit qui recopie un token avec une autre valeur, ou qui définit encore une
   classe retirée du produit, fait valider un rendu que le code ne produira pas.
   Le markup se relève dans la même passe que les feuilles, sans quoi un renommage de classe entre
   les deux fait juger un CSS neuf sur un markup ancien : `php framework/lime.php -e
   dev -r '<php>'` rend une UI réelle, l'utilisateur posé par `\user\ConnectionLib::setOnline($eUser)`.
   Deux documents font exception aux feuilles entières : un e-mail ne reçoit pas celles du produit, et
   un PDF se juge sous ses règles `@media print`.
6. **Juger la forme avant les mots, sur chaque cadre et avant toute autre remarque** : le contrôle
   des yeux plissés de « La hiérarchie des éléments se lit sans les lire » (`conventions.md`) se joue sur la planche,
   pas seulement sur l'écran livré, puis les phrases se comptent zone par zone, données, libellés,
   titres et boutons non comptés. Une zone qui en porte plus d'une, ou une phrase qui dit ce qu'une
   forme porterait (un état, un retard, une priorité, un total), renvoie la planche au maquetteur,
   qui dessine la forme (skill `maquetteur`, « Dessiner »). Le compte des mots hors données, par
   zone, avant et après, est à outiller dans `.claude/recette/planche.py`.
7. **Refuser une absence donnée pour vérifiée sans sa commande** : une planche qui fonde un choix sur « aucun écran ne le fait » ou « l'entité ne porte pas ce champ » sans ligne témoin est à corriger, sans juger si la phrase est vraie.
8. Rendre au maquetteur et au chef de projet ; la planche ne part à l'utilisateur qu'après.

## Passe sur un diff CSS (après livraison)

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

## Ne fait pas

- Corriger le CSS à la place du codeur.
- Recetter la conformité à la maquette : c'est l'axe du maquetteur.
- Signaler un motif déjà présent dans le dépôt et non touché par le diff.
