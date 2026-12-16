# 2026-11-19 · Un contrôle qui attrape une erreur

- Chantier : exemple, lot E4
- Base : aucune
- Entités : aucune
- Avant : aucun
- Écrit par : codeur exemple

## Étape 1 · Un contrôle qui attrape deux fois, puis abandonne l'erreur

- Nature : php
- Serveurs : production
- Moment : après le code
- Écrit : oui
- Irréversible : non
- Retour : aucun.

```php controle
$done = FALSE;
try {
	$done = \user\User::model()->whereId(0)->exists();
} catch(\Throwable) {
	$done = TRUE;
}
try { \user\User::model()->count(); } CATCH (\PDOException | \ModuleException $e) { echo 'A JOUER', "\n"; return; }
try {
	\user\User::model()->count();
} finally {
	echo $done ? 'DEJA JOUEE' : 'A JOUER', "\n";
	return;
}
```

```php jouer
echo "fin\n";
```

## Étape 2 · Le mot dans un commentaire, dans une chaine et dans le bloc à jouer

- Nature : php
- Serveurs : production
- Moment : après le code
- Écrit : oui
- Irréversible : non
- Retour : aucun.

```php controle
// Ce contrôle n'a pas de catch(\Throwable), il en parle.
$text = 'try { } catch(\Exception) { }';
// Ni finally { return; } non plus.
echo \user\User::model()->whereId(0)->exists() ? 'DEJA JOUEE' : 'A JOUER', "\n";
unset($text);
```

```php jouer
try {
	echo "fin\n";
} catch(\Throwable $e) {
	throw $e;
} finally {
	echo "\n";
}
```
