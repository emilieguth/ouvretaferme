# 2026-11-27 · Les verdicts que la dernière ligne de data/migration rend

- Chantier : exemple, lot E3
- Base : aucune
- Entités : aucune
- Avant : aucun
- Écrit par : codeur exemple

Cas que `CommandEnd.t.php` joue en dev, pour la dernière ligne de deux verdicts : une étape dont la sortie remplit sa condition d'arrêt, un contrôle qui sort en erreur.

## Étape 1 · Une sortie qui arrête

- Nature : php
- Serveurs : dev
- Moment : hors mise en production
- Écrit : non
- Arrêt si : json failed > 0

```php jouer
echo json_encode(['failed' => 1])."\n";
```

## Étape 2 · Un contrôle sorti en erreur

- Nature : php
- Serveurs : dev
- Moment : hors mise en production
- Écrit : oui
- Irréversible : non
- Retour : aucun.

```php controle
echo is_dir('/') ? 'DEJA JOUEE' : 'A JOUER';
exit(3);
```

```php jouer
echo "rien\n";
```
