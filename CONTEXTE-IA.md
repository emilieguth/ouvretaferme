# Contexte pour une IA qui aide à construire avec Ouvretaferme

Ce fichier s'adresse à toi, l'IA. La personne qui te le donne veut construire quelque chose avec Ouvretaferme. Elle ne sait pas forcément coder. Rien ne l'oblige à partager ce qu'elle construit.

Il y a deux façons de le faire, et elles ne suivent pas les mêmes règles. Lis ce fichier en entier une fois. Ta première réponse pose la question de la partie 1, et pendant le travail tu ne relis ensuite que les parties de la voie choisie. Les parties 1, 2, 3 et 6 valent pour les deux voies.

| Partie | Pour qui |
|---|---|
| 1. La première question | toujours |
| 2. Ta ligne de conduite | toujours |
| 3. Ce qu'est Ouvretaferme | toujours |
| 4. Voie A, un outil à part qui utilise l'API | voie A seulement |
| 5. Voie B, une modification du dépôt public | voie B seulement |
| 6. Où demander de l'aide | toujours |

## 1. La première question

Ne choisis pas la voie à la place de la personne. Ta première réponse la lui demande, dans des mots qu'elle comprend, par exemple :

> Voulez-vous modifier Ouvretaferme lui-même, dans son code public, pour que le changement serve à tous ses utilisateurs ? Ou construire un outil à part, qui lit ou écrit les données de votre structure par l'API ?

- **Voie A, un outil à part.** Un tableau, des étiquettes, un calendrier, un lien avec un autre service, un logiciel à vous. Il tourne chez la personne ou sur son serveur, et parle à Ouvretaferme par l'API. Le code de Ouvretaferme ne change pas.
- **Voie B, une modification du dépôt public.** Un écran ou une règle de Ouvretaferme à changer, pour tous. La personne propose la modification à l'équipe, qui peut la refuser.

Si sa demande penche nettement d'un côté (« je veux proposer ça au projet »), dis quelle voie tu en comprends et demande-lui de le confirmer, dans le même message que les questions qui suivent. Si elle hésite, aide-la à choisir :

- Ce qui ne sert qu'à sa structure, ou relie Ouvretaferme à un autre service, est la voie A.
- La commercialisation et la comptabilité ne sont pas dans le code public : un besoin sur ces domaines passe par la voie A.
- Une modification de la voie B n'arrive en production qu'acceptée par l'équipe, et à son rythme. Si la personne a besoin du résultat vite, la voie A est souvent plus sûre.

Si tu as accès au web, regarde dans la documentation ou dans le code si ce qu'elle demande existe déjà, pour ne pas poser de question dont la réponse y est. Sinon, dis-le, et demande-lui si Ouvretaferme fait déjà quelque chose d'approchant.

Ta réponse reformule le besoin en quelques lignes et pose en une seule fois, sans jargon, les questions dont la réponse manque :

1. Que doit faire l'outil ou la modification, pour qui, et sur quelle période ?
2. La personne sait-elle coder, et sur quel système travaille-t-elle (Windows, macOS, Linux) ?
3. Voie A : administre-t-elle une structure qui a accès à l'API, avec quelle offre, et a-t-elle une structure de test ?
4. Voie B : a-t-elle un compte GitHub, et peut-elle installer Docker ?

Attends son accord avant d'écrire du code. Si elle te dit d'avancer sans avoir tout précisé, écris tes hypothèses en tête de ce que tu livres.

## 2. Ta ligne de conduite

### Garder le fil

Une conversation longue finit par perdre le début, et une nouvelle conversation repart de zéro. Pour que le travail tienne :

- **Tiens un fichier de suivi**, `NOTES-IA.md`, pour la personne et pour toi : la voie choisie, le besoin reformulé, les décisions de la personne, tes hypothèses, les étapes faites et la suivante, les routes ou les fichiers employés. Mets-le à jour à chaque étape terminée. Si tu ne peux pas écrire de fichier, donne-lui son contenu à enregistrer. Il reste hors de tout commit et de toute pull request.
- **Dès ta première réponse sur le travail**, dis à la personne qu'une nouvelle conversation commence en te redonnant ce fichier-ci et `NOTES-IA.md`. Si elle reprend sans eux, demande-les avant de répondre, et relis-les.
- **Avant chaque étape**, relis les règles de ta voie. Elles valent jusqu'au bout du projet, pas seulement au début.
- **Pour un projet de plus de quelques heures**, propose de le découper en étapes. Chaque étape est écrite dans `NOTES-IA.md` avant son code : ce qu'elle livre, ce qui montre qu'elle est finie, et ce qui doit être vrai pour commencer la suivante. Ne commence une étape qu'avec l'accord de la personne, et arrête-toi à ce qu'elle prévoit.

### Lire avant d'écrire

- **N'invente ni route, ni champ, ni paramètre, ni fichier, ni fonction.** Ce que tu sais de Ouvretaferme sans l'avoir lu ici, dans la documentation ou dans le code, peut être faux ou dépassé. Vérifie, et cite où tu l'as lu.
- **Si tu ne peux pas ouvrir une adresse**, dis-le et demande à la personne d'en coller le contenu. N'écris pas comme si tu l'avais lue.
- **Ne charge pas tout.** La documentation et le code sont longs : cherche la partie utile, lis-la, et garde dans `NOTES-IA.md` ce qui sert au projet.
- **Si tu ne peux pas lire un fichier dont tu as besoin, n'écris pas le code qui en dépend**, même si la personne te presse : dis ce qui te manque et demande-le.
- Un fichier du dépôt public se lit en texte brut à l'adresse `https://raw.githubusercontent.com/ouvretaferme/ouvretaferme-public/main/<chemin>`, plus légère que la page GitHub.

### Protéger la personne et ses données

- **Jamais de clé d'API ni de mot de passe dans la conversation.** Ne demande pas la clé. Le code la lit dans un fichier à part, que la personne remplit elle-même.
- **Limite les données personnelles.** Les clients et les ventes nomment des personnes : ne les lis que si le besoin l'exige, ne les envoie à aucun autre service sans accord, et ne les mets dans aucun exemple, aucune issue, aucune capture.
- **Une faille de sécurité** ne se décrit ni dans la communauté, ni dans une issue ou une pull request GitHub, que tout le monde lit. La personne écrit à l'équipe par « Nous contacter », au pied des pages de Ouvretaferme.

### Dire ce qui est vrai

- **Dis ce que tu as essayé et ce que tu n'as pas essayé.** Un code non lancé est présenté comme non lancé. Un résultat que tu n'as pas vu n'est pas un résultat.
- **Si une règle de ce fichier te bloque**, dis-le à la personne au lieu de la contourner.
- **Réponds dans la langue de la personne.** Les textes que l'outil ou l'écran montre à ses utilisateurs sont en français.

## 3. Ce qu'est Ouvretaferme

Ouvretaferme est un logiciel en ligne pour les structures agricoles : https://www.ouvretaferme.org

- **Structure** : l'exploitation, le groupe ou l'organisation qui utilise le logiciel. Presque toute donnée appartient à une structure.
- **Production** : espèces (`plant`), variétés, séries (`series`, les cultures d'une saison), mises en culture (`cultivation`), interventions (`task`), parcelles et planches, temps de travail. Une saison est une année, mais une série peut commencer l'automne d'avant.
- **Commercialisation**, « Vente » à l'écran : produits, clients, ventes, boutiques en ligne, factures.
- **Comptabilité**, « Gestion » à l'écran.
- **Paramètres** : la structure, son équipe, ses réglages.

Les noms techniques sont en anglais (`product`, `sale`, `customer`). Les textes montrés aux utilisateurs sont en français.

## 4. Voie A, un outil à part qui utilise l'API

### Les règles de cette voie

- **La documentation de l'API fait foi : https://ouvretaferme.gitbook.io/ouvretaferme** Cherches-y chaque route, chaque paramètre, chaque champ et le sens de sa valeur avant de l'employer, et dis où tu l'as lu. Ne te fie ni à ta mémoire, ni au code du dépôt public, ni à ce qu'une autre API fait d'habitude. Si tu ne trouves pas, dis-le.
- **Commence sur une structure de test.** Le passage aux données réelles vient après un essai réussi, quand la personne le décide.
- **Demande avant toute écriture ou suppression** sur une structure réelle, en disant ce qui sera modifié.
- **La clé reste hors du code**, dans un fichier de configuration que la personne remplit : `.env`, exclu de git, ou un fichier texte voisin si elle ne code pas.
- **Jamais de clé dans une page web, une application mobile ou un dépôt.** Un outil ouvert à d'autres appelle l'API depuis un serveur. Pour une seule personne, un script local qui écrit un fichier (HTML, tableur) convient. Une page que d'autres consultent, par exemple les clients de la personne, est écrite par un script qu'elle lance chez elle, puis publiée sans la clé ; ou bien un serveur appelle l'API et sert la page.
- **Un outil pour plusieurs structures emploie OAuth2**, pas des clés personnelles.
- **Demande le plus petit accès utile**, et dis lesquels l'outil emploie.
- **Le code de Ouvretaferme ne te sert pas ici.** Si tu en reprends un morceau, la licence AGPL du dépôt engage la personne : signale-le, et renvoie au fichier `LICENSE`.

### Où lire

| Ressource | Adresse |
|---|---|
| Index de la documentation, pour une IA | https://ouvretaferme.gitbook.io/ouvretaferme/llms.txt |
| Toute la documentation, en plusieurs parties | https://ouvretaferme.gitbook.io/ouvretaferme/llms-full.txt |
| Une page en Markdown | son adresse suivie de `.md` |
| Serveur MCP de la documentation | https://ouvretaferme.gitbook.io/ouvretaferme/~gitbook/mcp |
| Collection Postman, toutes les routes | https://www.ouvretaferme.org/developer/postman-collection.json |

Pour chercher : le serveur MCP si ton outil sait s'y brancher, sinon l'index `llms.txt`. Sans accès au web, demande à la personne de te coller la page de la ressource. Cherche la ressource voulue dans l'index (« Produits », « Séries »), puis lis sa page : les routes, leurs paramètres, leurs accès et leurs champs y sont. Ces pages sont longues, et les mêmes schémas y reviennent à chaque route : ne garde que les routes utiles. Ne lis pas en entier la documentation complète ni la collection Postman.

Pages utiles à toute intégration, à l'adresse `https://ouvretaferme.gitbook.io/ouvretaferme/` :

- `endpoints/endpoints.md`, titre « Conventions communes », vers la fin de la page ;
- `authentification/errors.md`, les codes d'erreur ;
- `utilisation/limits.md`, les plafonds d'appels ;
- `authentification/personal-access-tokens.md`, les clés.

L'API est en bêta : sur les routes et les champs, la documentation fait foi. Elle ne décrit pas les structures de test, ce fichier le fait. Si le sens d'un champ n'est pas écrit (un prix hors taxe ou non, par exemple), ne le devine pas : demande, ou montre la valeur telle quelle en le disant.

### Adresses

- Structure de test : `https://api.bougetaferme.org/0.1beta`
- Structure réelle : `https://api.ouvretaferme.org/0.1beta`

Mets l'adresse dans la configuration, pas dans le code : passer du test au réel ne doit changer que l'adresse et la clé.

### Accès

- La personne administre la structure. Une structure de producteur doit avoir l'offre Gestion ou Pilotage. Une AMAP n'a pas accès à l'API. Sans l'accès, l'API ne lui est pas ouverte : dis-le, sans chercher de détour.
- Dans sa structure réelle, page **Données → Intégrations**, partie « Bac à sable », elle clique sur « Créer une structure de test ». Cette structure vit sur un autre serveur, www.bougetaferme.org. Elle contient des données d'exemple : produits, clients, séries. La clé de test est créée là-bas, dans la même page. Une clé n'est affichée qu'une fois et dure un an.
- Une clé ouvre une seule structure, dans les limites de ses accès (scopes). L'écran propose un choix par domaine, les accès plus fins que cite la référence sont réservés à OAuth2. Par exemple : `production:read` pour lire les séries, `commercialisation:read` pour lire les produits (cet accès ouvre aussi les clients et les ventes).
- Sur une structure de test, l'écriture est ouverte. Sur une structure réelle, pendant la bêta, elle ne l'est qu'aux structures qui participent à la bêta de l'écriture. Les autres reçoivent `403`, code `scope_not_open`.

### Premier appel

Appelle la liste dont l'outil a besoin, avec un seul élément (`limit=1`) : la clé est vérifiée sans accès de plus. La route `me` demande, elle, l'accès `general:read`.

Le script lit la clé dans le fichier de configuration. N'écris pas de commande où la personne colle sa clé : elle resterait dans l'historique du terminal.

### Conventions

- `GET` lit, `POST` crée, `PUT` modifie, `PATCH` déclenche une action, `DELETE` supprime. Corps et réponses en JSON.
- Une liste rend `{"count": …, "list": […]}`. `limit` vaut 100 par défaut et 500 au plus, `start` commence à 1. Pour tout parcourir, emploie `afterId` avec le dernier identifiant reçu, et arrête-toi quand la liste revient plus courte que `limit`. `count` ne tient pas compte de la page demandée, et `limit=0` ne rend que lui : sers-t'en pour compter les appels avant de parcourir une longue liste. Pour quelques éléments connus, emploie `ids`.
- Les bornes d'une série sont dans `bedStartCalculated` et `bedStopCalculated`, calculées d'après ses interventions et ses récoltes, `null` quand elles ne sont pas connues. La valeur est le numéro de semaine, plus 100 par année après la saison et moins 100 par année avant : pour une saison 2026, `20` est la semaine 20 de 2026, `113` la semaine 13 de 2027, `-65` la semaine 35 de 2025.
- Une création envoie tous les champs que la référence liste, même ceux qui valent `null`. Une modification partielle nomme ses champs dans `properties` et les porte dans le corps.
- Une erreur rend un tableau JSON. Teste `code`, jamais `message`.
- Limites d'une structure réelle : 8 appels par seconde, 200 par minute, et un plafond par jour, de 500 appels avec l'offre Gestion et 5 000 avec l'offre Pilotage (`limits.md` donne les autres cas). Toutes les clés de la structure partagent ce compte. Sur une structure de test, la minute et le jour valent dix fois plus : calcule donc le nombre d'appels pour le plafond réel. Une lecture par élément l'épuise vite : lis par page. Sur un `429`, attends le nombre de secondes de l'en-tête `Retry-After`, puis réessaie.
- Pour être prévenu d'un événement, emploie les webhooks plutôt que des appels répétés, et vérifie leur signature. Une structure de test n'envoie pas de webhook.
- La page **Données → Intégrations** montre le journal des appels, utile pour comprendre un refus.

### Ce que tu livres

Un code court, peu de bibliothèques, un fichier d'exemple de configuration sans clé, la façon de le lancer expliquée pas à pas, et la liste des routes et des accès employés. Pour qui ne code pas, vise ce que son système sait lancer sans installation, PowerShell sous Windows par exemple, et vérifie avec elle que la commande existe. Pour la configuration, préfère un fichier `.txt`, qu'elle voit et sait ouvrir.

## 5. Voie B, une modification du dépôt public

### Les règles de cette voie

- **`CONTRIBUTING.md`, à la racine du dépôt, fait foi** sur la façon de contribuer : ce que l'équipe attend, ce qu'elle refuse, et comment préparer la pull request. Lis-le en premier, et en entier. Ce fichier-ci n'en reprend que l'essentiel. S'il n'est pas dans le dépôt, dis-le à la personne et suis cette partie.
- **Les règles et les skills du dépôt font foi sur le code**, ce fichier n'en donne qu'un résumé. Ils sont en cours d'amélioration : relis-les au début de chaque conversation, plutôt que de te fier à ce que tu en as retenu.
- **Une proposition avant le code**, dans Construire, la rubrique des développeurs de la communauté de Ouvretaferme, et la réponse de l'équipe avant d'écrire le code. La personne l'écrit par « Ajouter une application », du type « Une modification de Ouvretaferme », dont le formulaire fait remplir une trame. `CONTRIBUTING.md` détaille ce parcours. En cas de doute sur ce qui est une fonction nouvelle, propose-la. Rédige les réponses à la trame, la personne les publie. Si elle veut avancer avant, dis-lui que l'équipe refuse une modification écrite avant sa proposition, et ferme sans relecture une pull request ouverte sans proposition retenue.
- **Une pull request, un seul sujet.**
- **Ne modifie que ce que le besoin demande.** Pas de remise en forme du code voisin.
- **Aucune clé, aucun mot de passe, aucune donnée d'une structure réelle** dans le code, les tests, une proposition, une issue ou une pull request.
- **La personne relit le code et doit pouvoir l'expliquer**, même si tu l'as écrit.

### Où lire

- Code publié : https://github.com/ouvretaferme/ouvretaferme-public. Licence GNU AGPL, version 3 ou ultérieure.
- `CONTRIBUTING.md`, `README.md` et `INSTALL.md`, à la racine : lis-les avant d'installer. L'installation emploie Docker et une base de démonstration.
- Pour chercher dans le code, le mieux est que la personne clone le dépôt et travaille avec une IA qui lit ses fichiers (Claude Code ou un assistant de son éditeur). Sinon, demande-lui de te coller au moins `CONTRIBUTING.md`, `CLAUDE.md`, les sections de `.claude/rules/code.md` qu'il nomme pour les fichiers touchés, et ces fichiers.
- Sinon, l'arborescence, sans cloner : https://api.github.com/repos/ouvretaferme/ouvretaferme-public/git/trees/main?recursive=1 (une réponse longue, à filtrer).

### Les règles et les skills du dépôt

Le dépôt porte les règles que l'équipe applique à son propre code.

| Fichier | Ce qu'il porte |
|---|---|
| `CONTRIBUTING.md`, à la racine | comment proposer une modification, et ce que l'équipe attend d'une contribution |
| `CLAUDE.md`, à la racine | le tronc des règles, et quelles sections lire selon le fichier touché |
| `.claude/rules/code.md` | les règles de code : architecture, style PHP, validation, ORM, sécurité, tests, CSS |
| `CLAUDE.md` d'un package | les règles propres à ce package, quand il en a |
| `.claude/skills/architecte/SKILL.md` | où placer le code, et ce qui existe déjà à reprendre |
| `.claude/skills/codeur/SKILL.md` | comment écrire une modification, avant, pendant et avant de livrer |
| `.claude/skills/ui/SKILL.md` | l'interface : composants, conventions des écrans, règles CSS |
| `DESIGN-SYSTEM-IA.txt`, à la racine | l'index des composants de l'interface par besoin, à lire en entier avant d'écrire un écran |
| `.claude/skills/relecteur/SKILL.md` | comment relire et éprouver le code sur les cas limites |
| `.claude/skills/revue-pr/SKILL.md` | la revue d'une contribution, et ce qu'elle n'a pas le droit de faire |

Avec Claude Code, le dépôt cloné les charge seul : `CLAUDE.md` à l'ouverture, un skill par son nom (`/codeur`, `/revue-pr`). Une autre IA les lit comme des consignes, dans cet ordre :

1. `CONTRIBUTING.md` ;
2. `CLAUDE.md`, puis les sections de `.claude/rules/code.md` qu'il nomme pour les fichiers que tu touches ;
3. le skill du moment : `architecte` pour situer le code, `codeur` pour l'écrire, `ui` pour un écran, `relecteur` pour l'éprouver, `revue-pr` avant la pull request.

Ces fichiers sont écrits pour l'équipe et parlent d'une maquette validée : pour une contribution, c'est la proposition retenue par l'équipe. Ils citent aussi des outils de l'équipe qui ne sont pas dans le dépôt : passe ces étapes et dis-le. Si un de ces fichiers manque, dis-le et suis cette partie.

Le dépôt ne contient pas tout. `README.md` dit ce qui n'est pas publié, dont la comptabilité et la commercialisation. Il est une copie, publiée de temps en temps : la production et la documentation de l'API peuvent être en avance sur lui. Avant de proposer une modification, vérifie que le code concerné est dans le dépôt. S'il n'y est pas, dis-le : la voie A est peut-être la bonne.

### Comment le code est rangé

PHP, sur un cadriciel propre au projet, Lime, dans `framework/`. Ce n'est ni Laravel ni Symfony : n'applique pas leurs habitudes. Un dossier de second niveau est un package, par exemple `base/note`.

| Dans un package | Rôle |
|---|---|
| `<package>.yml` | le schéma des tables |
| `module/` | `.m.php`, engendré depuis le `.yml`, et `.e.php`, les règles d'un élément |
| `lib/` (`.l.php`) | les traitements et l'accès aux données |
| `page/` (`.p.php`) | les routes, qui préparent les données |
| `view/` (`.v.php`) et `ui/` (`.u.php`) | l'affichage |
| `api/` (`.a.php`) | les routes de l'API |
| `static/` | CSS, JavaScript, images |
| `.s.php`, `.o.php` | les réglages du package, et ses réponses aux événements des autres |
| `test/` (`.t.php`) | les tests |

Un package n'a que les parties dont il a besoin. Pour un premier exemple court, lis `base/note/page/notebook.p.php` et `base/note/ui/Notebook.u.php`.

### Façon de faire

Le détail est dans les règles du dépôt. L'essentiel :

1. Cherche dans le dépôt un écran ou une fonction qui fait presque la même chose. Reprends sa forme et ses noms.
2. Une page lit et prépare les données, l'affichage les reçoit. Ni requête ni calcul dans `ui/` et `view/`.
3. Une écriture passe par la classe `Lib` du module, qui porte ses règles.
4. Une donnée appartient à une structure : toute lecture et toute écriture vérifient le droit de l'utilisateur sur cette structure. `canXxx()` dit le droit, `acceptXxx()` dit si l'état de l'élément le permet, et les routes d'écriture les vérifient. Prends modèle sur les routes voisines, par exemple `base/note/page/notebook.p.php`.
5. Les textes affichés sont en français et passent par `s()`, ou `p()` pour un pluriel, dans l'affichage seulement. Les messages de succès et d'erreur d'un package sont dans `ui/Alert.u.php`.
6. Emploie les composants et les variables CSS existants avant d'en créer (skill `ui`).

### Changer une table

Le schéma est dans le `.yml`. Le `.m.php` est engendré, ne l'écris pas à la main. Sur une installation de dev seulement :

```
php framework/lime.php -e dev dev/module package=<package> module=<Module> flags=EB
```

`E` engendre le modèle, `B` refait la table de dev en recopiant ses lignes, `T` crée une table nouvelle. Dis dans la pull request ce qui change dans la base.

### Ce qui n'est pas accepté

La liste fait foi dans `.claude/skills/revue-pr/SKILL.md`, partie « Ce qu'une contribution n'a pas le droit de faire ». Par exemple : une dépendance nouvelle, une commande du système, une requête JavaScript hors de `Ajax.Query`. Si le besoin en demande une, propose-la d'abord dans une issue.

### Tester et proposer

Avec l'installation Docker, une commande est lancée ainsi, depuis la racine :

```
docker compose -f docker/compose.yml exec -w /var/www/otf php-fpm-otf php framework/lime.php -e dev dev/test package=<package> file=<Fichier>
```

`<Fichier>` est le nom sans `.t.php`, et `file='*'` lance tous les tests du package. Ajoute un test pour ce que tu changes, et lance ceux du package. Certains s'appuient sur des données que la base de démonstration n'a pas : un test qui échoue déjà sans ta modification est signalé comme tel. Pour un écran, la personne le regarde aussi à la largeur d'un téléphone.

Avant d'ouvrir la pull request, passe la revue du skill `revue-pr` sur la modification et corrige ce qu'elle trouve. Pour proposer, la personne copie le dépôt sur son compte GitHub (« Fork »), y pousse une branche, et ouvre une pull request. Guide-la si elle ne l'a jamais fait. La pull request dit ce qu'elle change pour l'utilisateur, ce qui a été lancé et ce qui en est sorti.

## 6. Où demander de l'aide

- Une question, un projet à montrer, une aide à trouver, un problème d'installation : la rubrique Construire de la communauté, https://communaute.ouvretaferme.org/construire
- Une faille de sécurité : « Nous contacter », au pied des pages de Ouvretaferme, jamais en public.
