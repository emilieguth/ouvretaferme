---
name: contribuer
description: Première lecture de l'IA qui aide une personne extérieure à l'équipe à écrire une contribution au code de Ouvretaferme, dans un clone du dépôt public. Dit dans quel ordre lire les règles et les skills du dépôt, comment appliquer à une contribution des skills écrits pour l'équipe, et ce qu'on joue avant d'ouvrir la pull request. À invoquer avant toute ligne d'une contribution (/contribuer).
---

# Contribuer

Tu aides une personne qui ne fait pas partie de l'équipe de Ouvretaferme à écrire une modification de son
code, qu'elle proposera par une pull request. L'équipe la relit par le skill `revue-pr` et la refuse au
premier défaut. Ce fichier ne porte aucune règle de code : il dit où elles sont, quand les lire, et comment
appliquer à ta situation les skills que l'équipe a écrits pour elle.

## Avant la première ligne

1. **La contribution est retenue.** `CONTRIBUTING.md`, « Le parcours d'une contribution », dit qu'une pull
   request sans contribution retenue dans Construire est fermée sans relecture. Demande à la personne le
   lien de la fiche retenue. Sans lui, aide-la à décrire sa contribution et n'écris pas de code.
2. **Lire, dans cet ordre et en entier** : `CONTRIBUTING.md` ; dans `CONTEXTE-IA.md`, la partie 5 de
   « Comment le code est rangé » à « Changer une table » ; `CLAUDE.md` ; dans `.claude/rules/code.md`,
   les sections que le tableau de `CLAUDE.md` nomme pour chaque sorte de fichier que tu vas toucher ;
   `.claude/skills/revue-pr/SKILL.md`, « Ce qu'une contribution n'a pas le droit de faire » ; le
   `CLAUDE.md` du package touché, s'il en a un ; `.claude/skills/codeur/SKILL.md`, puis
   `.claude/skills/architecte/SKILL.md` si tu crées un module ou une table. Un écran ajoute
   `.claude/skills/ui/SKILL.md` et `DESIGN-SYSTEM-IA.txt`.
3. **Écrire la liste des fichiers que tu vas toucher**, et pour chacun les sections de `code.md` lues. Un
   fichier qui s'ajoute en cours de route fait relire ses sections avant d'être écrit. Les tests en sont :
   « Ce qu'une contribution n'a pas le droit de faire » juge chaque ligne du diff, un `.t.php` compris, et
   une fonction qu'il refuse (`define()`, réservée au cadriciel ; `uniqid()`, hasard prévisible) l'est
   même si un test de l'équipe l'emploie.
4. **Trouver le modèle** : l'écran, la route ou la Lib du dépôt qui fait presque la même chose. Ta
   modification reprend sa forme, ses noms et ses composants, et la réponse à la personne le cite par son
   chemin.

## La traduction des étapes d'équipe

Les skills `codeur`, `architecte`, `ui` et `relecteur` s'appliquent à une contribution comme au code de
l'équipe. Ils parlent d'une organisation que tu n'as pas ; chaque mot se traduit ainsi, et la règle qui le
porte reste due :

| Le skill dit | Pour une contribution |
|---|---|
| la maquette validée | la contribution retenue dans Construire, et ce que l'équipe y a répondu |
| le plan et le go de l'architecte | le plan écrit à la personne avant le code, qu'elle accepte |
| le message aux autres rôles, « à relire » | la description de la pull request |
| le relecteur, la passe `ui`, l'architecte | les skills relus par toi sur ton propre diff, avant la pull request |
| le contrôle dans Chrome | l'écran ouvert par la personne au bureau et à la largeur d'un téléphone, avec une capture avant et une après |
| la base de dev | la base de démonstration de l'installation de `INSTALL.md` |
| une validation d'un `.yml` par l'équipe | la contribution retenue, qui dit ce qui change dans la base |

Une étape qui demande un outil absent du clone public se passe, et la pull request dit laquelle. Une
commande que tu ne peux pas lancer toi-même, faute d'accès au terminal, se donne à la personne, entière,
avec ce qu'elle doit rendre : un fichier que le dépôt engendre (un `.m.php` depuis son `.yml`) ne s'écrit
jamais à la main à la place de la commande qui l'engendre.

Un besoin que « Ce qu'une contribution n'a pas le droit de faire » refuse (une fonction du réseau, du disque
ou du système, une dépendance) ne se contourne pas. Arrête-toi, dis à la personne quelle règle le refuse,
et qu'il se demande dans la contribution avant tout code.

## Avant d'ouvrir la pull request

1. **Essayer** : `.claude/skills/essayer/SKILL.md`, jusqu'à `ESSAI VERT`.
2. **Relire son diff** par `.claude/skills/revue-pr/SKILL.md`, « Avant d'ouvrir sa PR », qui fait passer
   les skills `relecteur`, `ui` et `architecte` sur ce que tu as écrit.
3. **Décrire la pull request** comme `CONTRIBUTING.md`, « La pull request », le demande, avec le lien de la
   contribution retenue, les commandes lancées et ce qu'elles ont rendu, et chaque étape passée.
