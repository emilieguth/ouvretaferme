# Contribuer à Ouvretaferme

Ce document s'adresse à qui veut proposer une modification du code de Ouvretaferme, par une pull request sur ce dépôt. Pour construire un outil à part, qui lit ou écrit les données d'une structure par l'API, ce dépôt ne vous sert pas : la documentation de l'API est sur https://ouvretaferme.gitbook.io/ouvretaferme

L'équipe relit chaque contribution et a le dernier mot. Elle peut la refuser, ou vous demander des changements. Elle ne garantit jamais d'intégrer une contribution au code de Ouvretaferme.

Si vous travaillez avec une IA dans un clone du dépôt, demandez-lui d'appliquer le skill contribuer, dans `.claude/skills/contribuer/SKILL.md`. Sans clone, donnez-lui ce fichier et `CONTEXTE-IA.md`, à la racine du dépôt.

## Le parcours d'une contribution

Une pull request n'est pas le point de départ d'une contribution. Elle arrive au bout d'un parcours à suivre dans l'ordre. Si vous vous apprêtez à en ouvrir une, vous avez déjà suivi les étapes qui la précèdent, et l'équipe a retenu votre contribution. Une pull request ouverte sans contribution retenue est fermée sans relecture.

Le parcours se déroule dans Construire, la rubrique des développeurs de la communauté Ouvretaferme : https://www.ouvretaferme.org/communaute/construire/contribuer/proposer

Un bug ne passe ni par une contribution ni par une pull request. L'équipe ferme sans relecture une pull request qui corrige un bug. Une faille de sécurité suit la règle 11.

**Préparer**

1. **Lisez les règles de contribution**, c'est-à-dire ce fichier.
2. **Sondez les autres membres** dans la Discussion de Construire. Décrivez le besoin en quelques lignes, lisez les réponses (un autre membre a peut-être le même besoin, ou déjà une solution) et réglez-y vos questions. Une contribution arrive avec une solution, pas avec des points à trancher. Passez à la contribution si l'idée tient après ces échanges.
3. **Vérifiez les critères de votre contribution** (voir « Les critères d'une contribution »). Vous les cochez tous pour la publier, et l'équipe ne retient qu'une contribution qui les remplit.

**Proposer**

4. **Décrivez votre contribution** dans Construire, par le bouton « Proposer une contribution ». Choisissez ce que vous proposez et cochez ses critères, choisissez le sujet de la Discussion où vous avez présenté l'idée, puis répondez aux six questions, du besoin à la façon de vérifier la modification. Vous proposez une modification que vous écrirez vous-même : l'équipe ne retient pas une idée que son auteur ne compte pas coder. Vous la retrouvez dans la liste des contributions, à l'étude.
5. **Répondez aux questions** de l'équipe, sur la fiche de votre contribution. Mettez la description à jour quand la contribution change, et dites dans une réponse ce qui a changé. Si la contribution change de sujet, décrivez-en une nouvelle et laissez sur l'ancienne un lien vers la nouvelle. Sans réponse de votre part pendant 60 jours, l'équipe ferme la contribution ; une réponse la rouvre.
6. **L'équipe répond** sur la fiche, avec ses raisons, et change le statut de la contribution. Retenue, vous passez au code. À revoir, vous reprenez à l'étape précédente. Close, sa réponse dit pourquoi.

**Contribuer**

7. **Écrivez la modification et ses tests**, une fois la contribution retenue, en suivant les règles de ce fichier. Installez le dépôt en suivant `INSTALL.md`.
8. **Ouvrez la pull request** sur ce dépôt, avec le lien vers la fiche de votre contribution. Collez ensuite l'adresse de la pull request sur la fiche, dans le champ « Pull request » : il n'accepte qu'une adresse en `https://github.com/`.
9. **L'équipe relit la pull request**, la fusionne, demande des changements ou la refuse en donnant ses raisons. Les changements demandés se poussent sur la même pull request. Quand elle la fusionne, l'équipe passe la contribution à Fusionnée.

### Les usages d'une contribution

- Une contribution a un seul auteur, qui décide de ses changements.
- Reprendre la contribution d'un autre membre demande son accord.

## Les critères d'une contribution

Chaque type de contribution a ses critères.

**Améliorer une fonctionnalité**

- Elle résout un problème que partagent beaucoup de producteurs, pas un besoin individuel.
- Elle n'alourdit pas l'interface et n'empile ni boutons ni options.
- Elle n'invente aucun élément de design.
- Elle garde les habitudes des utilisateurs, dont beaucoup sont peu à l'aise avec l'informatique.
- Un utilisateur la comprend et l'utilise sans explication.
- L'équipe ne l'a pas déjà prévue dans sa [feuille de route](https://www.ouvretaferme.org/communaute/sujet/166).
- Elle ne retire aucune fonctionnalité, ou en propose l'équivalent.

**Créer une fonctionnalité**

- Elle couvre un besoin que partagent beaucoup de producteurs, pas un besoin individuel.
- Chaque structure l'active ou la désactive depuis la page des fonctionnalités.
- Elle remplit aussi les critères d'une amélioration.

**Ouvrir une production**

- Un collectif auto-organisé la porte, formé avant la contribution.
- Le collectif propose sa méthode de travail, de la conception aux tests, à la diffusion et à l'évolution.
- L'équipe de Ouvretaferme valide chaque étape.

## Ce que nous attendons d'une contribution

- **Elle sert les utilisateurs de Ouvretaferme.** Nous ne retenons que des fonctionnalités utiles à ceux qui se servent du logiciel.
- **Elle respecte les habitudes des utilisateurs.** Une modification ne change pas en profondeur une façon de faire ancrée.
- **Elle respecte l'identité graphique de Ouvretaferme** et son design system : ses composants, ses couleurs et ses conventions d'écran.
- **Elle n'ajoute aucune dépendance**, ni par `composer.json` ou `package.json`, ni par un dossier `vendor/`, `node_modules/` ou `static/lib/`.
- **Elle suit l'architecture et les règles du dépôt**, que l'équipe applique à son propre code (voir plus bas, « Les règles du dépôt »).
- **Elle garde les performances et la sécurité du logiciel.**

## Avant de coder

1. **Une fonctionnalité nouvelle commence par une contribution décrite dans Construire** (voir « Le parcours d'une contribution »), qui décrit le besoin et la solution envisagée. Attendez la réponse de l'équipe avant d'écrire le code : l'équipe refuse une modification écrite avant. Dans le doute, décrivez la contribution.
2. **Une modification du cadriciel**, dans `framework/`, se décrit d'abord comme une contribution dans Construire, même petite.
3. **Une pull request porte un seul sujet.** Deux changements sans rapport font deux pull requests.

## Le code

4. **Aucune fonction sensible nouvelle.** Une contribution n'appelle ni commande du système, ni accès direct au disque, au réseau ou à la session, ni fonction de chiffrement ou de mot de passe. Elle n'appelle pas non plus le résultat d'une parenthèse, d'un indice ou d'un autre appel (`('sys'.'tem')()`, `$liste[0]()`, `f()()`), et n'écrit pas `new (…)`. Pour un `new $x`, dites dans la pull request quelle classe porte la variable. Une fonction du cœur de PHP que les modules n'appellent pas encore reste possible : dites dans la pull request à quoi elle sert, l'équipe la relit. En JavaScript, une requête passe par `Ajax.Query`. La liste complète est dans `.claude/skills/revue-pr/SKILL.md`, partie « Ce qu'une contribution n'a pas le droit de faire ». Si votre besoin en demande une, dites-le dans votre contribution.
5. **Le code est déterministe.** Il appelle chaque fonction par son nom, jamais par un nom calculé, et une même entrée rend le même résultat.
6. **Les tests passent avant la pull request**, et une fonctionnalité nouvelle arrive avec ses tests.
7. **Un changement de base arrive avec sa migration**, et la pull request dit ce qui change dans la base.

## Les écrans et les textes

8. **Refaire un écran ne retire aucune fonction.** Chaque geste, lien et donnée de l'écran d'avant se retrouve dans celui d'après, sauf un retrait accepté dans la contribution.
9. **Un écran se vérifie au bureau et à la largeur d'un téléphone.**
10. **Les textes affichés sont en français**, et suivent les règles de rédaction de `CLAUDE.md`, partie « Rédaction ». Par exemple : « structure » et non « ferme », sauf dans la production ; « de Ouvretaferme », sans élision ; pas de tiret cadratin ; des phrases actives et factuelles.

## La sécurité et les données

11. **Une faille de sécurité ne se décrit ni dans Construire, ni dans une issue, ni dans une pull request**, que tout le monde lit. Écrivez à l'équipe par « Nous contacter », au pied des pages de Ouvretaferme.
12. **Aucune donnée réelle d'un utilisateur, aucune clé, aucun mot de passe** dans le code, les tests, une contribution, une pull request ou une capture.

## La pull request

13. **Elle porte le lien vers la fiche de la contribution retenue**, dans Construire.
14. **Elle dit ce qu'elle change pour l'utilisateur, ce que vous avez lancé et ce qui en est sorti.** Pour un écran, joignez une capture avant et une capture après.
15. **L'équipe a le dernier mot.** Elle peut refuser la pull request ou demander des changements.

### Avant de l'ouvrir

Avec l'installation Docker décrite dans `INSTALL.md`, depuis la racine du dépôt :

Essayez votre modification. L'essai juge votre arbre de travail, ce qui n'est pas commité compris, face à `origin/main` : `php -l`, appels d'une classe, d'une méthode ou d'une constante absente, tests-sentinelles et tests que la modification atteint, modules régénérés, puis rejeu sur `origin/main` de chaque test rouge.

```
docker compose -f docker/compose.yml exec -w /var/www/otf php-fpm-otf php framework/lime.php -e dev dev/try
```

La dernière ligne dit `ESSAI VERT` ou `ESSAI ROUGE : <n> refus`, et chaque refus nomme ce qui l'a refusé. Une pull request ne s'ouvre pas rouge. Un test rouge marqué « amont » échoue déjà sans votre modification : il ne compte pas, et se signale dans la pull request. Le skill `.claude/skills/essayer/SKILL.md` dit comment lire chaque ligne.

L'essai exécute votre code et celui de l'amont. N'essayez que votre propre code, et ne passez à `base=` qu'un amont de confiance, le dépôt public ou votre fork.

## Les règles du dépôt

| Fichier | Ce qu'il porte |
|---|---|
| `CLAUDE.md` | le tronc des règles, et les sections à lire selon le fichier touché |
| `.claude/rules/code.md` | les règles de code : architecture, style PHP, validation, ORM, sécurité, tests, CSS |
| `CLAUDE.md` d'un package | les règles propres à ce package, quand il en a |
| `.claude/skills/essayer/SKILL.md` | l'essai d'une modification avant d'ouvrir sa pull request, et la lecture de son verdict |
| `.claude/skills/revue-pr/SKILL.md` | la revue d'une contribution, et ce qu'elle n'a pas le droit de faire |
| `.claude/skills/codeur/SKILL.md`, `architecte`, `ui`, `relecteur` | comment écrire, placer, dessiner et relire une modification |

## Licence et accord de contribution

Le dépôt est publié sous la licence GNU AGPL, version 3 ou ultérieure (fichier `LICENSE`). En proposant une contribution, vous acceptez qu'elle soit publiée sous cette licence.
