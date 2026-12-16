# Relecteur, les tests

Annexe du skill `relecteur`, à lire quand le diff touche un `*.t.php` ou qu'un test du lot rougit (table en tête de `SKILL.md`). Ses commandes s'ajoutent à la passe automatique du tronc, sur les mêmes fichiers.

## Une sentinelle du diff

**Une sentinelle créée ou retouchée par le diff se relit contre `framework/dev/test/CLAUDE.md`** : nom, inventaire comparé dans les deux sens, message qui nomme un geste que le fichier accepte et, quand l'autre côté de la comparaison n'est pas le code, le côté qui fait foi, preuve qu'elle sait échouer. Une mutation qui fait avorter un cas rend moins d'assertions et zéro échec : la preuve d'échec se lit sur le rouge nommé, jamais sur un compte qui baisse, et sur une sentinelle le compte suit la taille de l'inventaire, il ne s'instruit pas. Claude Code ne charge ce fichier qu'à la lecture d'un fichier de son répertoire, donc il s'ouvre quand la sentinelle vit dans un package.

## Les commandes de la passe automatique sur les tests

```bash
# D'où vient la donnée d'un test : identifiant de production écrit en dur
# le type sur une constante de classe est admis depuis PHP 8.3, donc le motif le rend optionnel :
# sans le ([a-z]+ )?, const int STRUCTURE = 7; passe inaperçu (12 constantes dans 6 fichiers le
# 2026-09-28, dont base/dashboard/test/Dashboard.t.php, relevé par E-Dashboard). L'écart grandira.
# un nom porte aussi des chiffres (const STRUCTURE_2154 = 2154;), que [A-Z_]+ ne voyait pas : il rend 0
# sur git show e55fcae38^:accounting/vat/test/AnnualCivilYearAi.t.php, ce motif 1 (relevé par E-Tech)
# étalonnage sur tout le dépôt le 2026-09-28 : 153 fichiers sur 892
grep -rlE "const ([a-z]+ )?[A-Z][A-Z0-9_]* = [0-9]+;" --include="*.t.php" <fichiers>
# contrôle du contrôle : ceux qui montent leur donnée eux-mêmes rendent 381

# Ceux qui empruntent sans jamais rien monter : 67, la famille qui rougit toute seule
comm -23 <(git grep --untracked -lE "const ([a-z]+ )?[A-Z][A-Z0-9_]* = [0-9]+;" -- '*.t.php' | sort) \
         <(git grep --untracked -lE "Lib::create\(|::model\(\)->insert\(" -- '*.t.php' | sort)

# Le garde-fou de fixture attendu quand la donnée est empruntée : 142 fichiers sur 892 le posent
grep -rn "assertFail(" --include="*.t.php" <fichiers>
# ⚠️ ce motif mesure une forme, pas l'intention : un garde-fou écrit en assertTrue() nommés rend 0
# ici alors qu'il est bien là (base/dashboard/test/Dashboard.t.php, getStructureOnline()). Un 0 ne
# conclut donc rien : il envoie lire la préparation du test, il ne prononce pas l'absence de garde.

# Un fichier de test qui a planté au lieu d'échouer : une ligne CRITICAL ERROR ou Missing fixture
# qui le nomme, ou une clé absente dans les avertissements regroupés avant la ligne Total
docker exec -w /var/www/otf php-fpm-otf php framework/lime.php -e dev \
  dev/test package=<pkg> file=<File> 2>&1 | grep -cE "Undefined array key|Undefined offset|null given|^CRITICAL ERROR|^Missing fixture"
# contrôle du contrôle : les trois formes sont éprouvées par framework/dev/test/TestRunner.t.php
# (testCriticalErrorNamesItsClass, testSummaryNamesMissingFixture, testSummaryGroupsWarningsBeforeTotal),
# à lancer par `dev/test package=dev file='TestRunner*'`, qui doit rendre 0 failures
```

## D'où vient la donnée d'un test

**La base de dev est une copie de production, rechargée par des commandes mysql.** Une restauration de dump remplace,
elle ne fusionne pas : ce que la production porte revient à chaque fois, et **tout ce qui a été créé
en dev disparaît**, à la main, par un script `page/configure`, par une sonde, par un lot en cours.
C'est le seul discriminant qui compte pour la donnée d'un test, et il passe avant toute considération
d'ancienneté.

Deuxième conséquence du même mécanisme, et elle est distincte : **la copie est partielle**, une
petite partie seulement des bases `structure_<id>`. Un test ancré sur une structure dont la base
n'est pas du lot ne peut pas tourner en dev, et il ne le pourra pas davantage après le prochain
rechargement.

Trois provenances, donc, et la troisième est un défaut :

1. **Le test monte sa donnée** (`Lib::create()`, fixtures de `setUp()`, transaction annulée en
   `tearDown()`), ou la sème dans `init()` de façon rejouable quand elle ne peut pas vivre dans la
   transaction (`structure/test/CommunityFixture.t.php`). Il survit à tout, c'est la seule
   provenance qui ne demande rien à personne.
2. **Il emprunte une ligne de production.** Elle revient au réimport, mais elle dérive : quelqu'un
   modifie la vraie structure, et le test rougit sans qu'aucun code ait bougé. Acceptable sous les
   deux conditions ci-dessous.
3. **Il s'appuie sur une ligne qui n'existe qu'en dev.** Elle sera perdue au prochain réimport, et
   personne ne saura quoi remonter. **C'est un défaut à signaler au codeur**, au même titre qu'une
   écriture hors Lib : le test est écrit pour ne plus jamais passer.

⚠️ **La question qui tranche entre 2 et 3 : le codeur a-t-il dû créer cette donnée en dev pour que
son test passe ?** Si oui, c'est le cas 3, quelle que soit la façon dont elle a été créée. La poser
au codeur coûte une phrase et évite un test mort-né. Le relecteur ne peut pas interroger la
production, donc il ne peut pas la trancher seul : il demande, et il écrit la réponse au verdict.

**Les tests qui portent une constante d'identifiant sans jamais rien monter** forment la famille qui
rougit sans qu'aucun code ait changé, et le relecteur n'a alors rien à corriger dans le diff qu'on lui
a donné. Le dire tout de suite vaut mieux que de chercher une régression qui n'existe pas : un fichier
de cette famille qui rend les mêmes chiffres sur le tree remis à HEAD n'est pas rouge à cause du diff
.

Quand le diff touche un test, ou qu'un test rougit, trois choses sont dues.

**La donnée empruntée doit être arrêtée, pas seulement présente.** Un exercice comptable ouvert, un
mois d'import en cours, un catalogue en service : tout cela bouge sous le test à chaque essai manuel
dans le produit, et le réimport ne le répare pas puisqu'il ramène l'état courant de la production.
`accounting/account/test/Accounting.t.php` le dit déjà pour la structure 7, et c'est vrai partout :
les tests annulent leur transaction, les essais manuels non, et ils écrivent dans le même exercice
ouvert. Un test qui s'appuie sur un objet encore vivant est un test qui se périmera.

**La constante dit ce que la ligne doit être, pas seulement son numéro.**
`structure/CommunityFixture` le fait bien : « Ferme du seul groupe partageant, à 53 km de la ferme
7 : c'est elle qui porte la distance ». Sans cette phrase,
celui qui voit le test rougir six mois plus tard ne sait pas ce qu'il faudrait remonter, et le test
devient irréparable autrement qu'en le supprimant.

**Le test prouve que sa donnée est là avant de s'en servir, et échoue en la nommant.** Le modèle est
`product/ProductVariant:3759` : `assertFail('aucune famille de la structure 7 ne porte de sœur au
nom différent de son principal : le cas ne peut pas être joué')`. Sans lui on lit `Undefined array key 5984`, ce qui est bien pire qu'un échec :
**l'exception interrompt le fichier entier**, donc tous les tests suivants disparaissent du compte
sans que rien ne le signale. Ne jamais indexer une collection directement sur une constante
d'identifiant, ni sur une variable qui en vient.

⚠️ **Un fichier de test qui a planté se lit sur la ligne qui le nomme, et sur le compte de classes.**
Le lanceur imprime `CRITICAL ERROR: <classe>, <message>` pour une exception levée hors d'une méthode
de test et `Missing fixture: <classe>, <raison>` pour un `init()` qui lève, dans les deux formats :
l'un compte un seul échec pour tout le fichier, l'autre une fixture manquante, dans la ligne Total.
Le nombre de classes de la ligne Total se compare aux fichiers attendus. Trois fichiers en sont
légitimement absents, des classes de base sans aucune méthode de test :
`accounting/account/test/Accounting.t.php`, `framework/dev/test/Api.t.php` et
`base/structure/test/CommunityFixture.t.php`. Le discriminant est `grep -c "public function test"`,
qui rend 0 sur ces trois-là. Une lecture du seul nombre d'échecs compte donc un fichier planté comme
un fichier vert.
