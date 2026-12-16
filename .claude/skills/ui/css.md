# UI, annexe : les règles CSS

Annexe du skill `ui` (`.claude/skills/ui/SKILL.md`), qui dit quand la lire. Elle porte les règles d'écriture d'une feuille : réutiliser avant d'écrire, le sujet d'une feuille de package, la variante au socle, `:has()`, les breakpoints, l'échelle d'espacements, le style calculé, et les bancs de mesure (`.claude/recette/banc.py`). Elle se lit en entier dès qu'un diff touche un `.css`, ou qu'une planche introduit une règle, un token ou un breakpoint.

## Règles CSS

**Réutiliser avant d'écrire.** Chercher d'abord une classe existante dans `reboot.css` (tokens, `color-*`/`bg-*`, `mb-*`, tableaux, boutons) et `component.css` (`util-*`), et regarder ce que font les autres packages : le même bloc a souvent déjà été écrit ailleurs sous un nom métier. Le CSS d'un package ne doit contenir que ce qui lui est **vraiment** spécifique (une grille interne, un état métier), pas le châssis (fond blanc, bordure, ombre, radius, grille responsive de cartes).

- Un motif réutilisable va dans `component.css` sous un nom `util-*`, avec le conteneur, les modificateurs et les sous-éléments nécessaires (modèle : `util-cards` + `util-cards-1|2|3` + `util-deck` + `util-deck-head`/`-body`/`-aside`/`-band-*`). Le package s'y raccroche en cumulant les classes : `class="util-deck website-menu-editor-entry"`.
- Tout composant générique nouveau apparaît dans `Design.u.php`, dans le même lot.
- **Le lot qui migre une page vide les feuilles de son package de toute règle qui contredit le
  socle**. Sans ce ménage, la page pose ses composants et sa feuille les redessine à côté, et
  l'écart grossit page après page sans que personne le voie. Une règle contredit le socle quand son
  sujet, le composé le plus à droite, est un élément ou un composant que le socle stylise, et
  qu'elle y pose une autre valeur sur une propriété qu'il pose ; reprendre sa valeur ou ajouter une
  propriété ne compte pas, la borne du sélecteur non plus. Un écart qui doit rester devient une
  variante du composant dans `component.css`, présentée sur `Design.u.php`.
  `main/design/test/SocleContradictionSentinel.t.php` tient le compte et son chiffre fait foi :
  `DECLARED` porte les règles contraires par feuille et ne fait que baisser, `PAGES` liste les pages
  à migrer avec leurs feuilles. Dans le même commit, l'entrée de la page passe « migrée » et les
  déclarations de ses feuilles descendent à zéro ; la sentinelle refuse une page « migrée » dont
  une feuille reste déclarée.
- **Une feuille de package ne stylise que ses propres classes**.
  Une règle dont le sujet, au sens de la puce précédente, est un élément ou un composant du socle
  dit que le composant est incomplet, qu'elle le contredise ou qu'elle le complète : l'écart entre
  en variante comme ci-dessus, ou la règle passe sur une classe du package. Une règle qui ne pose
  que des propriétés personnalisées qu'un composant expose (`--btn-height`) reste permise.
  `main/design/test/PackageSubjectSentinel.t.php` gèle l'existant par feuille et refuse une règle
  neuve ; une feuille dont le support n'est pas l'écran du produit, gabarit que la structure choisit
  ou document imprimé, sort de la règle, déclarée dans `EXEMPT` par son rôle, et reste comptée par
  `SocleContradictionSentinel`. La sentinelle ne voit pas une classe du package posée sur un
  composant dans le balisage (`class="util-deck website-menu-editor-entry"`) : la passe sur un diff
  la relève par la commande « Classe du package posée sur un composant » de la passe sur un diff CSS (`SKILL.md`).
- **Une même retouche d'un composant dans une deuxième feuille fait entrer sa variante au socle**
. Deux feuilles qui retouchent le même composant sur la même propriété, par une règle
  de package ou par une classe posée sur lui, demandent la même chose : la variante entre dans
  `component.css` et sur `Design.u.php` dans le lot qui pose la seconde, et les deux feuilles
  baissent ensemble, déclarations des sentinelles comprises. Aucune sentinelle ne compare deux
  retouches, dont l'égalité est un sens : la passe sur un diff relève les candidates par la commande
  « Retouche d'un composant déjà retouchée ailleurs » de la passe sur un diff CSS (`SKILL.md`), qui ne lit que les classes ; une
  retouche d'un élément (`> a`, `input[type="file"]`) se cherche à la lecture, sous le même
  composant, dans les autres feuilles.
- **Un `:has()` se pose sur le sujet de sa règle, et un `:has()` d'ancêtre laisse un sujet filtré par
  une classe**. Porté par un ancêtre,
  il fait revoir par le navigateur, à chaque nœud ajouté dessous, tout ce que la règle peut viser :
  un sujet sans classe ni id hors de `:is()`, `:where()` et `:not()` (`> *`, `> div`,
  `:where(td, th)`) n'en écarte rien. Le coût explose quand un `:has()` d'un ancêtre de la page
  (`html`, `body`, `main`, `.container`, `[data-template]`, tête d'un gabarit) descend dans le
  contenu : un tel catalyseur ne s'écrit pas. Les formes qui tiennent, dans l'ordre : une classe
  posée au rendu par le helper (`tbody-group-head`) ; un jeton posé par le composé qui porte le
  `:has()`, devenu sujet, et lu par ses descendants ; un sujet filtré par une classe ; la condition
  posée sur le sujet lui-même (`.util-card-title > a:has(~ .util-card-info)`).
  `main/design/test/HasSubjectSentinel.t.php` tient les deux règles en cliquet par feuille, et dit
  ce qu'elle ne voit pas : un tbody dont la tête vient d'un appel de méthode reste à la relecture.
  Un `:has()` neuf se mesure dans Chrome sur une mutation de la page qui le charge, et le chiffre
  part dans le message de commit.
- **Une variante bornée au téléphone se nomme `-sm-down`**, comme `hide-sm-down` (`reboot.css`,
  `not all and (min-width: 768px)`), jamais `-phone` ni `-mobile`. Un composant
  qui échoue à 360 sur toutes les pages qui l'emploient se corrige au socle, sans variante. Un
  composant partagé qui déborde sur une page part en lot du design system, à part du lot qui le
  constate.
- **Une démonstration se monte avec la donnée la plus dure que le produit lui donnera**, pas avec la
  plus commode : le libellé le plus long, le plus grand nombre d'éléments, l'état qui n'a rien
  derrière lui. À donnée commode, l'annotation promet ce qu'aucune planche ne montre, et la promesse
  sert alors de preuve à qui n'a pas mesuré. Aucune sentinelle ne peut le voir, le critère étant la
  représentativité de la donnée.
- Quand on factorise un style existant, vérifier visuellement toutes ses pages d'origine avant de conclure : une propriété oubliée (un `gap`, un `align-items`) ne se voit pas dans le diff.
- **Une déclaration se juge sur le style calculé de l'élément, pas sur la règle qu'on édite.** Ce
  qui s'affiche est le résultat de toutes les règles qui atteignent l'élément : une règle plus
  spécifique ailleurs, une autre au même poids plus bas dans la feuille, et pour ce qui coupe ou
  positionne, un ancêtre en `overflow` autre que `visible`. Retirer ou poser une déclaration sans
  les lire laisse un défaut que le diff ne montre pas. Avant d'écrire, et de nouveau après, lire
  dans Chrome par `javascript_tool` `getComputedStyle(el)` sur les propriétés touchées, dans chaque
  état que la règle vise (courant, coché, ouvert), et pour un contenu qui sort de sa boîte, la
  liste des ancêtres dont `overflow` n'est pas `visible`. Côté feuilles,
  `grep -n "<sélecteur ou propriété>" main/main/static/css/*.css` nomme les règles
  concurrentes du châssis.
- Aucun `!important` nouveau sans justification dans le message de livraison : c'est le symptôme d'une échelle de couches éclatée.
- **Jamais de `<th>` sur la première colonne d'une ligne de contenu.** `table th` (`reboot.css`) dessine
  **toute** cellule d'en-tête en petites capitales, 550 de graisse et `--text-intermediate` : c'est
  le dessin d'une étiquette de colonne, pas celui du sujet d'une ligne. Un `<th>` en tête de ligne
  oblige alors le package à contre-braquer `text-transform`, `font-size`, `color`, `font-weight`,
  `text-align` et les `padding` — c'est-à-dire à réécrire le châssis, ce que la règle ci-dessus
  interdit. La première cellule d'une ligne est un `<td>`. Et quand les colonnes doivent se
  redistribuer sous une media query, ce n'est pas un `<table>` qu'il faut mais **`util-table`**
  (`reboot.css`, présenté sur la page design system), dont les lignes ne sont pas des cellules
  d'en-tête et n'ont donc rien à annuler.
- **`.container` ne s'imbrique pas.** Il vaut `width: var(--screen-width)` (`reboot.css`),
  donc la largeur de la fenêtre où qu'il soit posé : un rendu réutilisé dans une page qui a déjà son
  conteneur ne s'enveloppe pas une seconde fois, la vue pose `$t->mainContainer = FALSE`
  (`main/main/view/Root.php:62`). Sur l'écran, `document.querySelectorAll('.container
  .container').length` rend 0, et un débordement se cherche par le nœud que la sonde nomme, jamais
  par les pixels.
- **Un libellé substitué ne se pose pas dans un conteneur en `display: flex`.** Un `s()` avec
  `{value}` rend un texte, un élément et un texte : en flex, ce sont trois éléments, que
  `justify-content` écarte. Envelopper le libellé entier dans un seul élément, ou ne pas mettre le
  conteneur en flex. Un libellé qui s'écarte tout seul est une affaire de nombre d'éléments, pas
  d'alignement.
- **`display: flex` se pose sur un `div` dans la cellule, jamais sur le `<td>`** : il sort la cellule
  du calcul des colonnes, et un `width: 1%` (`.td-min-content`, `reboot.css`) n'y a plus
  d'effet. Une largeur de colonne se vérifie par `scrollWidth > clientWidth` sur toutes ses cellules,
  et deux largeurs de tableau ne se comparent que dans la même fenêtre, le tableau redistribuant la
  place libre à ses colonnes souples.
- **Une illustration `friends` se choisit contre le fond qu'elle aura.** Ses contours sont dessinés
  dans des teintes du produit : lire ses `fill`, vérifier qu'aucun ne se confond avec le fond, puis
  regarder la capture. Une liste d'illustrations utilisables sans son fond se retourne sur le fond
  suivant. Un détourage serré, au `viewBox` sans marge (`feuille-vert-clair.svg`), rend une masse
  pleine dès qu'on l'agrandit.
- **Un remède de mise en page se mesure sur le cas courant, avant et après**, pas seulement sur le
  cas qu'il corrige : deux chiffres identiques au pixel prouvent qu'il ne le fait pas payer. Deux
  variantes se comparent à valeur égale, chacune mesurée l'autre retirée.
- Commentaires : même régime que le PHP (`.claude/rules/code.md`, section « Commentaires »).
- Pas de `aria-` dans le code.

**Breakpoints.** S'en tenir à l'échelle déjà utilisée dans le repo, dans cet ordre de fréquence : `767px`, `575px`, `991px`, `1199px`, `449px`, `399px`. Le côté haut d'un palier s'écrit `min-width: N+1`, et son côté bas `not all and (min-width: N+1)` (`not all and (min-width: 768px)` pour le palier 767), jamais autrement : pas de valeur intermédiaire (`400px`), et plus de `max-width: N` neuve, qui laisse une largeur fractionnaire entre N et N+1, comme 767,2 px sous un affichage à 125 %, hors des deux côtés à la fois (modèle : le commentaire de tête de `main/main/static/css/reboot.css`). Le socle est converti, les feuilles de package suivent par lots, et une `max-width: N` existante se convertit sur une ligne qu'on réécrit. Contrôle : `CssSentinel`, règle `maxWidth`, cliquet par feuille dans `MAX_WIDTH` (`framework/dev/test/CssSentinel.t.php`), qui refuse toute nouvelle ligne d'`@media` en `max-width` ou en `width <=` ; ni les `@container` ni les `matchMedia` du JS n'y passent, son docblock dit comment les relire. Une condition à deux axes garde sa forme, `not all and (min-width: N+1) and (min-height: M+1)`, jamais `(max-width: N), (max-height: M)` (modèle : `Structure.BAR`, `base/structure/static/js/structure.js:118`) ; ce demi-pixel se mesure en passant une largeur fractionnaire à `widthsProbe()`, `{widths: [767.5]}`. Le rendu doit rester correct **jusqu'à 360px de large**, et se contrôle aux largeurs que passe `widthsProbe()` (`.claude/recette/widths.js`, `options.widths`), plus les bornes des `@media` propres à l'écran. Un palier de plus pour le très grand écran a été **refusé** le 2026-09-11 : ce qu'il doit déplier se règle au-dessus de 1199px. `1599px` est le palier du socle pour `.hide-xxl-up` et le retrait de `util-table` ; une feuille de package ne le cite que pour s'aligner sur l'une de ces deux règles (`CssSentinel`, `findBreakpoint()`). `1400px` est un palier du socle dans `reboot.css` : la taille de la racine, le remplissage des cellules d'un tableau et `stick-xl`. Une feuille de package ne le cite pas, et l'existant est déclaré par feuille dans le cliquet `BREAKPOINT` de `CssSentinel`.

**Espacements.** Une marge, un remplissage ou un écart de grille prend l'un des sept pas de l'échelle, par son token : `--space-xxs` 0,25 rem, `--space-xs` 0,5, `--space-sm` 0,75, `--space-md` 1, `--space-lg` 1,5, `--space-xl` 2, `--space-xxl` 3 (`reboot.css`, démonstration `#design-spaces` ; retenue le 2026-10-01, les noms suivent ceux des largeurs d'écran). On écrit `var(--space-md)`, jamais `1rem`, et jamais une valeur entre deux pas (`1.25rem`, `0.4rem`) : un écart qui ne tombe sur aucun pas se ramène au plus proche. Le test `dev/test package=design file=SpaceScaleSentinel` déclare par feuille les valeurs en rem hors de l'échelle, en nombre qui ne peut que baisser : une feuille neuve n'en porte aucune. Il ne voit ni les px, ni les em, ni un attribut `style`. L'existant ne se remplace pas en masse : 3 959 valeurs sont sur l'échelle sans token et 1 331 hors échelle sur `origin/main` à `7b706d728`, et une valeur passe au token sur une ligne qu'on réécrit.

- Une largeur ne se teste jamais en redimensionnant la fenêtre Chrome, qui est à la personne du poste : **lancer `.claude/recette/widths.js`** dans `javascript_tool` (`widthsProbe('<adresse>')`, `window.__widths` au second appel), qui pose l'iframe par largeur, lit `innerWidth` dedans et relève ce qui déborde. Ne pas réécrire ce geste à la main : la sonde porte les distinctions qui font qu'une mesure veut dire quelque chose, et elle les a apprises des erreurs de ceux qui l'ont réécrite. ⚠️ **Un débordement de page se lit sur `pageOverflow` seul**, c'est-à-dire `scrollWidth > clientWidth` du document : la largeur d'un élément ne prouve rien, l'enfant d'un volet qui défile sortant légitimement de la fenêtre. Mesuré le 2026-09-26, le fil d'Ariane du socle affiche des liens jusqu'à 638 px dans une fenêtre de 360 px sans faire déborder quoi que ce soit, ses catégories étant en `overflow-x: auto` (`documentElement.scrollWidth` 345 pour `clientWidth` 345).
- ⚠️ **Une coupe se lit sur `clipped`, jamais sur `pageOverflow`.** Un ancêtre en `overflow-x: hidden` ou `clip` tronque son contenu sans pousser le document, donc `pageOverflow` reste faux et seul `clipped` nomme la coupe (mesuré le 2026-11-03 sur `/ferme/92/factures` à 767 px, tableau de 849 px dans un `main` en `clip` de 740).
- **La taille racine suit la largeur et la hauteur de la fenêtre, et n'est pas monotone** (paliers
  de `html` dans `reboot.css`) : un chiffre en px se cite avec son viewport, largeur et hauteur, et ne
  se compare qu'à viewport identique. Une iframe de mesure choisit son palier par sa propre hauteur.
  Un px ne se convertit pas en `rem` sans lire la racine effective, et quand les deux grandeurs
  comparées sont en `rem`, la racine n'entre pas dans le calcul et ne se cite pas. L'unité se choisit
  d'après ce à quoi la grandeur se compare : au doigt, en px (`var(--touch-target)`) ; à du texte, en
  `rem`, comme le pas d'une frise qui doit contenir le nom du mois.
- **Une interface se teste dans Chrome, jamais en headless**.
  **Quand l'extension Chrome ne répond pas**, le dire à
  l'utilisateur et attendre qu'il la relance : un Chrome headless piloté par puppeteer n'est plus un
  repli admis pour vérifier un écran. Il reste admis pour mesurer (largeur, nombre de rangs) et pour
  rendre une planche avant validation (`.claude/recette/banc.py`). Pour la page design system, qui exige une
  session, `php framework/lime.php -e dev design/configure/banc` la rend en HTML plat
  sur la sortie standard : la rediriger **hors du dépôt**, dans le scratchpad de la session, puis
  passer le fichier à `banc.py`, qui le pose sous un nom temporaire, capture et supprime. Ne jamais
  rediriger dans `main/design/static/` : tout fichier qui y est posé est servi en ligne, et
  une redirection écrase le fichier suivi par git qui porterait le même nom. Pour un écran
  authentifié, **ne pas fabriquer de jeton de connexion soi-même** : la permission a été refusée à ce
  rôle, et la demander à un pair serait la contourner. La demander à l'utilisateur.
  Une page trop haute ne se capture pas entière : garder une section à la fois
  (`container.replaceChildren(section)`) avant la capture.

⚠️ **Tout fichier posé dans `<package>/static/` est servi sur le web du serveur de dev**, et pas
seulement les feuilles et les scripts qu'un `\Asset::` déclare, même quand aucune ligne de code ne
le référence. Un banc oublié n'est donc pas un fichier mort dans un dossier, c'est une page en
ligne.

⚠️ **Et le risque n'est pas seulement le web : les bancs entrent dans l'historique git**, ramassés
par un `git add` large et commités. Une suppression après capture ne protège pas d'un
commit lancé pendant la capture ; c'est pour ça que `banc.py` pose sous `bancTemporaireAi-<aléa>.html`,
le seul nom que `.gitignore` retienne. Un nom choisi à la main n'est pas couvert.

⚠️ **Un banc n'a pas besoin d'être commité par son auteur pour entrer dans l'historique** : il suffit
qu'un `git add` large d'une autre session passe pendant qu'il est posé. C'est ce qui rend la consigne
insuffisante même pour quelqu'un de discipliné, et donc ce qui justifie l'outil plutôt que la règle.

**Employer `python3 .claude/recette/banc.py <fichier.html> [largeurs]`** plutôt que de poser le
fichier soi-même : elle pose, capture et **supprime dans un `finally`**, donc aussi quand le rendu
lève ou qu'on interrompt. Elle relève les erreurs de rendu avec l'URL des ressources manquantes, ce
que la console ne donne pas, et elle nomme les bancs posés à la main qui traînent encore.

Deux conséquences pour qui pose un banc sans elle. **Ne jamais y poser une capture qui porte des données de structure** : on la
publie sans le vouloir. Et **supprimer le banc dans le même tour que la capture**, jamais « après » :
le seul moment où l'on est sûr de le faire est celui où l'on tient encore la commande. Un banc se
régénère en une ligne, sa source étant une page du produit ; rien n'est perdu à le supprimer trop tôt.

**Un banc de document paginé (A4, PDF) se mesure fenêtre large et feuille libérée** : en
`--window-size=1400,2400`, sans quoi les règles étroites replient la maquette ; le `min-height` de la
feuille levé dans la copie mesurée, sans quoi toute feuille courte mesure exactement sa hauteur ; la
police vérifiée chargée par `document.fonts.check` sur une graisse employée ; une taille de texte
posée en px, un `rem` se résolvant sur la racine du document hôte ; `?b=<Date.now()>` sur chaque
`<link>` écrit à la main, que le cache servirait sinon ; un texte relu par `textContent`, jamais par
`innerText`, qui rend le `text-transform`. `pdfinfo` compte les pages, sauf pour une feuille de
hauteur fixe en `overflow: hidden`, qui sort en une page en perdant son pied.
