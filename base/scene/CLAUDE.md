# scene

Complète le `CLAUDE.md` racine pour ce package. Claude Code ne le charge que lorsqu'une session lit
un fichier d'ici : il ne coûte rien aux sessions qui travaillent ailleurs.

Le package porte les modèles 3D et le socle des scènes, chargé par `static/js/loader.js` (contrat
dans `test/ExportSentinel.t.php`). Le modelage est dans le skill `3d`.

## Où vit quoi

- `model/<slug>.js` : un modèle, exporté par Blender. `model/<slug>.reference.md` : sa fiche, ce qui le
  fait reconnaitre et ses proportions. `model/helpers.js` : les pièces communes.
- `static/lib/` : three.js, en local et à version fixe, parce qu'une scène du produit ne dépend pas
  d'un CDN.
- `bake/bake.mjs` : la cuisson. `static/model/models.json` et `models.bin` : ce qu'elle écrit, seul
  servi au client. `static/js/model.js` : le lecteur, qui rend le contrat d'un module sans l'exécuter.
- `model/species.json` et `model/alias.json` : le catalogue des espèces, qui cite les modèles par
  leur slug. `test/CatalogSentinel.t.php` vérifie que chaque citation est cuite.
- `static/js/loader.js` : `SceneLoader`, seul de `static/js/` à nommer three. `load()` rend three,
  ses compléments et `sceneBuildModel`, `loadCrop()` y ajoute le socle et la paire cuite.
- Le socle, un module ES par sujet dans `static/js/` : `species.js` (une culture vers
  son espèce, règle des ligneux), `stage.js` (calendrier d'une série, stade à une date), `crop.js`
  (plants fusionnés, taille, pas, rangs, pool d'instances, buttes), `fruit.js` (fruits et organes
  récoltés), `geometry.js` (pièces de géométrie de `crop`, `fruit` et `figure`), `figure.js`
  (personnages en os, leurs gestes).
- `ui/Scene.u.php` : le conteneur d'une scène, qui porte le répertoire du package, l'empreinte
  des fichiers cuits et le catalogue.
- `lib/Bake.l.php` : l'empreinte des deux fichiers cuits et le catalogue, lus par le serveur tant
  que la cuisson ne les écrit pas dans les fichiers servis. La classe disparaitra avec ce provisoire.

## Le contrat d'un module

```js
export function build(THREE, helpers) {
	return {
		d: .16, h: .32,     // emprise et hauteur réelles de l'objet adulte, en mètres
		aligned: false,     // true : l'objet suit l'axe de son rang, sinon il tourne au hasard
		parts: [
			{ geometry, color: '#8da63d' },                          // une pièce par couleur, sway 1 par défaut : elle bouge au vent
			{ geometry, color: '#f08a24', sway: 0, name: 'fruit' },  // sway 0 : pièce rigide ; name : pièce que la scène traite à part
		],
	};
}
```

- Ni import, ni texture, ni matériau : seulement `THREE` et `helpers`, passés en argument. C'est ce
  qui permet à la cuisson d'exécuter le module hors d'un navigateur.
- Le pied est à y = 0. L'éclairage suit les normales de la géométrie, `helpers.facets()` les rend
  plates.
- Une clé de plus dans ce que rend `build()` est refusée par la cuisson, qui ne saurait pas la garder.
- Un modèle peut rendre `anchors` (nom → [x, y, z]), un personnage aussi `pivots` et `parents`,
  où `name` nomme l'os qui porte la pièce : `crop.js` ne lit jamais un personnage.
- Trois cents triangles et quatre couleurs au plus par modèle : le cout d'un modèle est ses triangles
  multipliés par le nombre d'objets à l'écran. Les exceptions sont déclarées, avec leur raison, dans
  `test/ModelSentinel.t.php`.

## Le contrat du socle

- Un module du socle exporte une seule fabrique, `sceneCreate<Module>()`, nommée d'après son
  fichier, qui rend un objet littéral dont les clés sont le contrat. Il n'importe rien : ce dont il a
  besoin lui est passé par `SceneLoader` (`THREE`, les compléments, `geometry`, `sceneBuildModel`,
  le catalogue, la règle des ligneux).
- Il ne lit pas l'heure, ne crée pas de scène racine, ne touche ni `document` ni `fetch`. Une date
  lui arrive en `'AAAA-MM-JJ'`, il pose sur un parent fourni, le vent et le hasard viennent de
  l'appelant.
- Les tailles et les pas parlent en mètres réels. Une scène qui réduit son plan convertit ce
  qu'elle passe.
- Chaque appel de `loadCrop()` crée ses propres fabriques, parce que `crop` et `fruit` tiennent des
  tampons et des pools que deux scènes d'une navigation ajax ne doivent pas partager.
- Une scène écrit en clair la liste des noms qu'elle demande. `test/ExportSentinel.t.php` tient les
  noms, les appelants et la pureté, `test/LoaderSentinel.t.php` les modules importés et l'adresse
  des fichiers cuits, `test/Stage.t.php` éprouve les modules sous node.

## Un module retouché se recuit

```bash
node base/scene/bake/bake.mjs
```

Le module fait foi, et les deux fichiers cuits partent dans le même commit que lui.
`test/ModelSentinel.t.php` compare l'empreinte de chaque module à celle de sa cuisson et nomme ceux
qui ont bougé. Un module généré par Blender (son en-tête le dit) suit le skill `3d`,
« L'outil : Blender ».

## Les décors

- Aucun décor de la scène n'est exposé par l'API, ni en lecture ni en écriture. Contrôle : `production/map/test/PlotDecorGreenhouse.t.php`, `testApiIgnoresDecor()`.
- Un champ de décor porté par l'entité d'un autre module se préfixe `decor` : `decorGreenhouse` sur
  `map\Plot` (`production/map/map.yml`).
