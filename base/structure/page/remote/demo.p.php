<?php
/**
 * Ce que la nuit de la démo a fait de la dernière publication, pour la veille du matin de la production
 * (`DemoWatchLib`), signé dans l'en-tête `Authorization` sous une clé qui n'ouvre que cette page. La route ne
 * prend aucun argument et n'existe que sur l'installation de la démo : la production porte le même code et la
 * même clé, et n'a pas de nuit à rendre. Elle ne rend que des dates, des commits, le nom d'une étape et un compte.
 */
new Page()
	->remoteHeader('index', 'demo-watch', function($data) {

		if(\structure\DemoWatchLib::isRouteOpen(OTF_DEMO) === FALSE) {
			throw new NotExistsAction();
		}

		throw new JsonAction(\structure\DemoWatchLib::getNight());

	});
?>
