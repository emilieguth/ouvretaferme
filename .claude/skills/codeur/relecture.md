# Codeur, annexe : la relecture

Annexe du skill `codeur` (`SKILL.md` du même dossier), qui dit quand la lire, dans « Les annexes ».

## Lancer le relecteur et `security`

Une fois le diff prêt, tu lances toi-même le sous-agent **relecteur** (`Agent`, type `general-purpose`, jamais `fork` : il doit partir à froid), avec ce prompt :

```
Invoque le skill relecteur. Chantier <nom>, lot <lot>.
Fichiers du diff et mtime : <liste>.
Écrans en dev : <URL>. Routes d'écriture : <liste>.
Déjà vérifié par le codeur : <liste chiffrée>.
Écris ton verdict en entier.
Finis par les onglets Chrome que tu as ouverts et fermés, et le nombre de captures en échec, zéro compris.
```

Quand le diff touche une route, un droit ou une écriture, tu lances en même temps, sur les mêmes fichiers et avec le même type d'agent, le sous-agent `security` (`Invoque le skill security, mode diff`), qui écrit `securite.md` dans le dossier du lot. La liste des fichiers qui la déclenchent est au skill `security`, « Quand ». Sinon elle ne part pas, et ton rendu le dit en une ligne, avec la raison (« sécurité sautée : CSS et libellés seuls »).

**Le prompt renvoie aux fichiers, il n'en recopie jamais le contenu.** Un extrait recopié se relit comme s'il faisait partie du diff, et ce qu'il affirme est repris sans être rejoué. Donner les chemins, pas les extraits.

Si tu le relances après une interruption (limite de modèle, session perdue), **dis-lui qu'il reprend** : ce qui est déjà fait, ce qui reste. Sans ça il redémarre tout son périmètre depuis zéro.

Il lit **et** éprouve en dev, et rend un verdict unique. Tu lis le fichier, tu corriges ce qui est vérifié, tu réponds sur ce qui est déduit. Tu ne résumes jamais un verdict au chef de projet : tu lui dis que le fichier est à jour, il le lit.

**La repasse part d'un agent neuf sur Opus, jamais du premier par `SendMessage`**. Le premier relecteur relit tout son contexte à chaque appel, et un agent gardé finit au-dessus de 150 000 tokens quand un agent neuf démarre à 55 000. La repasse vérifie qu'un défaut nommé est fermé, ou relit un delta de commentaire, de libellé ou de CSS : `Agent` avec `model: "opus"`, et pour seul périmètre les fichiers changés et le verdict précédent, qu'il remplace. Le diff des corrections se tire d'une copie des fichiers relus, posée dans le dossier du lot au lancement de la relecture (`git diff --no-index <copie> <fichier>`) ; ce que la repasse juge, et quand elle repart sur une relecture complète, est au skill `relecteur`, « La repasse ». Aucune passe de relecteur, de `security` ou de `ui` ne part sur Sonnet, première lecture ou repasse : sur un delta, Sonnet laisse passer ce qu'une passe doit fermer, comme il range des défauts en doutes sur la 3D (skill `3d-perso`). Le même régime vaut pour la repasse de `security`.
