<?php
/**
 * Regerates demo
 *
 */
new Page()
	->cron('index', function($data) {

		// Lu avant la recopie : c'est le commit qui l'a faite que le serveur de la démo doit porter.
		$head = \main\HeadLib::get();

		\structure\DemoLib::rebuild();

		// À la suite et dans le même processus, jamais à une heure à elle : une recopie qui lève ne publie
		// rien, et le serveur de la démo garde la nuit précédente.
		$messages = \structure\DemoExportLib::export($head);

		if($messages !== []) {
			throw new \Exception('structure/cron/demo: '.implode(' ', $messages));
		}

	}, interval: '0 4 * * *')
	->cron('watch', function($data) {

		if(\structure\DemoWatchLib::watch() === FALSE) {
			throw new \Exception('structure/cron/demo:watch: the alert could not be sent to the team channel');
		}

	}, interval: '30 7 * * *');
?>
