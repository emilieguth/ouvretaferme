# 2026-11-18 · Des fiches relues sur un fichier déposé, dans une fenêtre de production

- Chantier : exemple, lot E5
- Base : commune (`dev_ouvretaferme` en dev, `ouvretaferme` en production)
- Entités : `exemple\Sheet` (`checkedAt`), `exemple\ScriptRun`
- Écrit par : codeur exemple (2026-11-18)
- Avant : aucun. La commande `exemple/configure/relecture` et son argument `deposit=1` sont en production depuis une migration d'avant.
- Après : la migration qui pose la colonne que lit le contrôle.

`exemple/configure/relecture` relit six fiches sur les pages déposées dans `exemple/page/configure/relecture/2026-11-18-lot.json.gz`, chacune par deux lectures concordantes. Le passage à blanc en dev ne relit rien, la dev n'ayant pas la clé du service qui lit ; le passage à blanc en production dit combien d'appels le passage qui écrit demande, au plus 12.

Le script refuse un fichier dont une page a plus de 7 jours et ne part pas avant 8 h, d'où la fenêtre des étapes de production.

Le contrôle ne répond `DEJA JOUEE` qu'après un passage `write=1` qui a relu le fichier sans s'arrêter sur des lectures en échec ni sur le plafond de `calls=`, et a laissé sa trace avec le nom du fichier. Un passage arrêté ou plafonné, ou qui n'a rien relu, n'en laisse pas.

## Étape 1 · Le passage à blanc en dev

- Nature : configure
- Route : exemple/configure/relecture
- Arguments : file=exemple/page/configure/relecture/2026-11-18-lot.json.gz calls=1 deposit=1
- Serveurs : dev
- Moment : hors mise en production
- Écrit : non
- Lire avant : la dev n'a pas la clé du service, le passage ne s'y joue qu'à blanc.

## Étape 2 · Le passage à blanc en production

- Nature : configure
- Route : exemple/configure/relecture
- Arguments : file=exemple/page/configure/relecture/2026-11-18-lot.json.gz calls=1 deposit=1
- Serveurs : production
- Moment : après le code
- Pas avant : 2026-11-18 08:00
- Pas après : 2026-11-25 10:15
- Écrit : non
- Arrêt si : json unknown, declined, missing non vide
- Lire avant : un arrêt se rend au chantier, avec la sortie du passage.

## Étape 3 · Le passage qui écrit les relectures

- Nature : configure
- Route : exemple/configure/relecture
- Arguments : file=exemple/page/configure/relecture/2026-11-18-lot.json.gz calls={appels} deposit=1 write=1
- Valeur appels : sortie de l'étape 2, json toCall
- Si : appels > 0
- Sinon : le passage ne se joue pas, `calls=0` étant refusé. La sortie de l'étape 2 se rend au chantier, qui retire le fichier `.json.gz` par une migration dont le premier paragraphe dit que rien n'était à relire.
- Serveurs : production
- Moment : après le code
- Pas avant : 2026-11-18 08:00
- Pas après : 2026-11-25 10:15
- Écrit : oui
- Irréversible : non
- Retour : aucun, la commande n'écrit que des relectures.
- Arrêt si : json failed > 0
- Lire avant : la sortie du passage se rend au chantier ; des appels en échec s'y disent avant toute suite.

```php controle
echo \exemple\ScriptRun::model()->whereScript('exemple/configure/relecture')->whereFile('2026-11-18-lot.json.gz')->exists() ? 'DEJA JOUEE' : 'A JOUER';
echo "\n";
```
