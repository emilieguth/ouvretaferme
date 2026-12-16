<?php
// L'environnement de la machine, ENV_DEV sur un poste, ENV_PROD sur la production. En tête : ce qui suit le lit déjà.
define('LIME_ENV', ENV_DEV);

Database::addServer([
	'name' => 'ouvretaferme',
	'type' => 'MySQL',
	'host' => 'mysql-otf',
	'port' => 3306,
	'login' => 'root',
	'password' => '',
	'bases' => ['dev_ouvretaferme', 'demo_ouvretaferme']
]);

RedisCache::addServer('default', 'redis-otf', 6379, ['timeout' => 2]);

require_once Lime::getPath().'/package.c.php';

// Sans clé Mapbox, la cartographie ne s'affiche pas, et le reste fonctionne.
\map\MapSetting::$mapboxToken = '[TOKEN]';
?>
