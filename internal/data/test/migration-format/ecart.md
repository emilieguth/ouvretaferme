# 2026-11-27 · Une lecture qui ne rend pas ce qui était attendu

- Chantier : exemple, lot E3
- Base : aucune
- Entités : aucune
- Avant : aucun
- Écrit par : codeur exemple

Cas que `CommandEnd.t.php` et `MigrationPlay.t.php` jouent en dev : une lecture qui se dit non bloquante et ne rend pas sa clé « Attendu » finit en écart, sans arrêter ce qui suit.

## Étape 1 · Une lecture non bloquante

- Nature : php
- Serveurs : dev
- Moment : hors mise en production
- Écrit : non
- Attendu : Durées rendues : OUI
- Bloquant : non

```php jouer
$ok = FALSE;
echo 'Durées rendues : '.($ok ? 'OUI' : 'NON')."\n";
if($ok === FALSE) {
	exit(2);
}
```
