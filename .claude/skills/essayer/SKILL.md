---
name: essayer
description: Essayer sa modification du code avant d'ouvrir sa pull request, par dev/try, qui enchaîne php -l, le contrôle des appels, les sentinelles et les tests que le diff atteint, la régénération des modules et le rejeu sur l'amont des rouges, et rend un seul verdict. À invoquer avant d'ouvrir une PR (/essayer [base]).
---

# Essayer sa modification

Une pull request s'ouvre verte. `dev/try` juge l'arbre de travail, ce qui n'est pas commité compris,
face au dernier commit qu'il partage avec l'amont, et dit en une ligne si la modification peut partir.

## Lancer l'essai

Depuis la racine du dépôt, avec l'installation Docker de `INSTALL.md` :

```
docker compose -f docker/compose.yml exec -w /var/www/otf php-fpm-otf php framework/lime.php -e dev dev/try
```

ou, avec PHP et la base installés sur la machine :

```
php framework/lime.php -e dev dev/try
```

L'amont vaut `origin/main`, tel que le dépôt le connaît : `dev/try` ne fait pas de `git fetch`, et
imprime en première ligne l'amont, son commit et sa date. Un `git fetch` avant l'essai le met à jour.
`base=upstream/main` nomme un autre amont.

**`dev/try` exécute le code qu'il essaie, et celui de `base=`.** On n'essaie que son propre code, et
`base=` nomme un amont de confiance, le dépôt public ou son propre fork, jamais la branche d'un tiers.

## Ce qu'il joue

Six étapes, chacune jouée même quand une précédente refuse :

1. `php -l` de chaque fichier PHP modifié.
2. Le contrôle des appels sur les lignes ajoutées : une classe, une méthode ou une constante absente,
   ou un appel avec trop peu d'arguments, refuse. Un appel dont il ne sait pas compter les arguments
   s'imprime « À relire, sans refus », et une citation morte dans un commentaire « Citation morte, sans
   refus ».
3. Les sentinelles qui peuvent lire un fichier du diff.
4. Les tests atteints : ceux que le diff modifie, puis ceux qui nomment une classe qu'il déclare, puis
   le package entier d'un package touché où rien n'est trouvé, dans un budget de 120 secondes.
5. La régénération à blanc des modules de chaque schéma modifié (`<package>/<package>.yml`) : un
   `.m.php` qui changerait refuse.
6. Le rejeu sur l'amont de chaque test rouge.

Les modules et le rejeu sur l'amont se jouent dans des copies jetables, retirées à la fin. Les autres
étapes se jouent dans le dépôt, et les tests écrivent dans la base de dev.

## Lire le verdict

La dernière ligne dit `ESSAI VERT` (code 0) ou `ESSAI ROUGE : <n> refus` (code 1), et chaque refus
nomme son étape et sa raison. Le code 2 signale un argument refusé ou un dépôt que git ne lit pas.

- **Un fichier neuf que git ne suit pas** refuse d'emblée, parce que l'essai ne le verrait pas :
  `git add -N <chemin>` l'y fait entrer sans rien commiter.
- **Un rouge marqué « amont »** l'est aussi sans la modification. Il ne compte pas, et la PR le signale.
- **Un rouge « non concluant »** compte : le rejeu n'a pas su dire s'il vient de la modification.
- **Un test « hors du temps »** n'a pas été joué dans le budget. Sa commande est imprimée, à lancer
  soi-même avant d'ouvrir la PR.
- L'avant-dernière ligne dit ce que l'essai ne joue pas. Cela revient à la relecture.

## Ensuite

Un essai vert ne dispense pas de la relecture : le skill `revue-pr`, « Avant d'ouvrir sa PR », dit
quels skills relisent le diff et ce que la PR décrit.

