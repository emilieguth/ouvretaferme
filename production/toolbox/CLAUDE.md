# CLAUDE.md · package `toolbox`

## Le haut d'un outil ne porte que sa roue

Décidé le 2026-09-28 : « Le haut d'un outil ne porte que ses options (la roue). L'ajout d'une nouvelle instance, la recherche et l'export partagent une ligne à eux, sous les onglets quand l'outil en a. »

Précisé le 2026-10-02 et le 2026-10-03 : la roue fait deux choses de plus que régler l'outil, **ajouter une catégorie** et **tout télécharger**.

- **Une catégorie** est ce par quoi l'outil se range, et qui porte ses propres saisies : un compteur d'eau, un pluviomètre, un produit de traitement. « Nouveau compteur » et « Nouveau pluviomètre » sont dans la roue, gardés par `canPlanning()`.
- **Le téléchargement global** sort toutes les données de l'outil, toutes catégories et toutes périodes réunies : « Télécharger les relevés » de l'eau et de la pluie, gardé par `canManage()`.

L'en-tête construit ce menu lui-même (`WaterReadingUi::getHeader()`, `RainUi::getHeader()`) avant de le passer à `ToolUi::getHeader()`.

Ce qu'on saisit **dans** une catégorie, la recherche et l'export d'une partie restent hors de la roue, dans le rang de la catégorie ou dans une ligne `util-action` sous les onglets. Modèle : `TreatmentUi::getYears()`, qui pose sous les onglets des années « Nouveau traitement » à gauche, la loupe et « Télécharger » l'année affichée à droite.

## Qui écrit dans la Boîte

Tout outil, présent ou à venir, se lit par tout membre et ne s'écrit qu'avec un droit choisi geste par geste. L'observateur est le cas qui le vérifie : il voit tout ce que l'outil montre et ne change rien, sauf ce qui n'appartient qu'à lui. Le défaut inverse est parti en production, relevé le 29/09 sur la 368 : un observateur voyait « Il a plu ? » et pouvait l'enregistrer.

### `Structure::canWrite()` ne garde aucune écriture

Il répond « est membre » (`base/structure/module/Structure.e.php:1111`), observateur compris. Son nom promet un droit d'écriture qu'il ne donne pas, et chaque outil de la Boîte l'avait pris au mot. Il ne sert ici qu'à ce que tout membre fait, l'étoile des favoris.

### Le droit se choisit sur ce que le geste change

La question est la même pour chaque geste de chaque outil : qui verra le changement, et de quel ordre est-il ?

| Le geste | Le droit | Exemples |
|---|---|---|
| consulte, calcule sans rien enregistrer, télécharge ce qu'il voit | `canRead()` | le calcul de densité et son image, le PDF du registre, une fiche du catalogue |
| consigne ce qui s'est passé sur les cultures, comme une intervention | `canPlanning()`, le droit de `series\Task::canWrite()` | un relevé de pluie, un pluviomètre posé, un traitement saisi |
| change ce que la structure possède ou règle : matériel, référentiel, outils de l'équipe | `canManage()` si le geste règle la structure, `canPlanning()` s'il suit le travail des cultures | un produit de traitement créé (`canManage()`), « Ne plus utiliser cet outil » (`canPlanning()`) |
| fait entrer ou sortir des données en masse | `canManage()`, la règle des imports du 14/09 | l'import de relevés, l'export CSV |
| ne change que ce que voit la personne | tout membre | l'étoile, un filtre retenu |

Un outil neuf range chacun de ses gestes dans ce tableau avant d'écrire la première garde. Un geste qui ne s'y range pas se pose à l'équipe, il ne se tranche pas par le droit le plus large.

### Le droit vit à un seul endroit, et tout le reste le lit

- **L'élément porte le droit** dans son `canWrite()` (`Rain::canWrite()`, `Gauge::canWrite()`), que `ModulePage` valide seul sur `doCreate`/`doUpdate`/`doDelete`. Une action écrite à la main valide le même, par `validate:` ou `$data->eStructure->validate()`.
- **L'écran lit ce même droit**, par l'élément ou par la même méthode de `Structure`, jamais par un droit voisin : un geste affiché sur un droit plus large que celui que l'action valide est un bouton qui échoue au clic.
- **Une écriture de fond se garde comme un geste.** Ouvrir un outil l'inscrit parmi ceux de la structure (`CatalogLib::open()`, `DensityLib::open()`) : sans garde, un observateur changeait les outils de l'équipe en consultant une page (`page/catalog.p.php:23`, `page/density.p.php:25`). Tout ce qu'un GET écrit passe la même porte.

### L'écran de l'observateur est un écran à part entière

Il n'est pas l'écran complet moins ses boutons. Ce qui disparaît ne laisse pas sa place vide (une colonne de cases, une ligne d'actions, une roue sans entrée), et un appel à agir que l'observateur ne peut pas suivre ne s'affiche pas. Modèle : `treatment-row-read`, la ligne du registre sans la colonne des cases (`ui/Treatment.u.php:413`). Chaque outil se regarde une fois sous un compte observateur avant d'être livré.

### Contrôle

`test/Rights.t.php` fait jouer les actions à un observateur (`NotAllowedAction` attendu). Un outil neuf y ajoute ses gestes dans le même commit.

## Le référentiel de fertilisation se met à jour depuis ses sources

Demandé le 2026-10-03 : « pour cette fonctionnalité consigne quelque part la méthodologie à utiliser pour mettre à jour les données et les garder fiables ».

Le calculateur de fertilisation lit quatre tables du package `reference` (`ToolboxFertilizationSource`, `…Crop`, `…Yield`, `…Material`) qu'aucun écran ne saisit. Une valeur fausse y donne une dose fausse à toutes les structures, sans que rien ne le signale : la méthode est la seule garde.

- **Une seule source de vérité, `lib/fertilizationData.php`.** `page/configure/fertilizationReference.p.php` en réécrit les quatre tables. Une valeur se corrige là puis le script se rejoue, en dev puis en production par un fichier de `migration/`. C'est un outil permanent : `migration/2026-10-03-toolbox-fertilisation.md` porte « Outil permanent, ne se retire pas », et `/enprod` ne le retire pas.
- **Une valeur n'entre que lue dans le document qui la publie** : PDF ouvert, page ou tableau noté. Une valeur reprise par un document tiers ne suffit pas, il faut remonter à la source primaire ou s'abstenir. Rien d'estimé, rien d'extrapolé, rien de pris d'une espèce voisine.
- **L'unité se vérifie avant le chiffre.** Le référentiel est en kg par tonne de **produit brut** pour les matières, en kg/ha pour le mobilisé, en kg par tonne récoltée pour l'exporté. Une source en matière sèche ne s'emploie pas. Les seules conversions admises sont mécaniques et écrites sur la ligne : % vers kg/t (× 10), kg/a vers t/ha (÷ 10), kg/dt vers kg/t (× 10, la LfL de Bavière). Un volume vers une masse demande une densité et ne s'admet pas : une teneur publiée par m³ n'entre pas.
- **Une valeur absente reste NULL, jamais 0.** 0 est une valeur publiée.
- **Chaque valeur porte sa source** : libellé avec l'année (« RMT 2019 ») et adresse du document lui-même, pas d'une page d'accueil. Une nouvelle édition est une nouvelle source, et l'ancienne reste tant qu'une valeur la cite.
- **Une deuxième source contrôle l'ordre de grandeur.** Un écart de plus de 30 % entre deux sources sérieuses ne se tranche pas seul : il se pose à l'équipe avec les deux valeurs.
- **Une mise à jour se relit par quelqu'un qui n'a pas saisi**, qui rouvre chaque document et compare valeur par valeur la valeur, la ligne de la source et l'unité. La relecture se note dans le fichier de migration : qui, quand, combien de valeurs, combien d'écarts.
- **Puis `test/Fertilization.t.php`**, dont les mesures de référence (planche de 36 m², carotte de garde et compost de fumier de bovins…) doivent rester vraies, ou être recalculées à la main avant d'être changées dans le test.

Pas de sentinelle : la fidélité d'un chiffre à un document ne se lit pas dans le code.
