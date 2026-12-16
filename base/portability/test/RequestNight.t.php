<?php
namespace portability;

/**
 * La nuit que l'écran promet au propriétaire, d'après l'heure de la demande, et l'heure qu'il suppose à la ligne de
 * crontab qui sert la file des archives.
 *
 * Lancement : dev/test package=portability file=RequestNight
 */
class RequestNightTest extends \Test {

	public function testNight(): void {

		$this->assertEquals(['from' => '2026-11-30', 'to' => '2026-12-01'], RequestLib::getNight('2026-11-30 14:12:00'), 'une demande de l\'après-midi est préparée la nuit qui suit');
		$this->assertEquals(['from' => '2026-11-29', 'to' => '2026-11-30'], RequestLib::getNight('2026-11-30 03:00:00'), 'une demande d\'avant le runner l\'est la nuit qui finit');
		$this->assertEquals(['from' => '2026-11-29', 'to' => '2026-11-30'], RequestLib::getNight('2026-11-30 05:30:00'), 'une demande faite pendant le service du runner l\'est aussitôt');
		$this->assertEquals(['from' => '2026-11-30', 'to' => '2026-12-01'], RequestLib::getNight('2026-11-30 05:56:00'), 'une demande faite à la fin du service attend la nuit suivante');
		$this->assertEquals(['from' => '2026-12-31', 'to' => '2027-01-01'], RequestLib::getNight('2026-12-31 23:59:59'), 'la nuit passe d\'une année à l\'autre');

	}

	public function testNightMatchesCrontab(): void {

		[$hour, $minute] = explode(':', PortabilitySetting::NIGHT);

		foreach(['prod', 'dev'] as $environment) {

			$lines = preg_grep('/action='.preg_quote(PortabilitySetting::ARCHIVE, '/').'$/', file(LIME_DIRECTORY.'/main/main/conf/crontab/'.$environment, FILE_IGNORE_NEW_LINES));

			$this->assertEquals(1, count($lines), 'une seule ligne sert la file des archives en '.$environment);
			$this->assertEquals((int)$minute.' '.(int)$hour.' * * *', implode(' ', array_slice(preg_split('/\s+/', (string)current($lines)), 0, 5)), 'elle part à l\'heure que l\'écran dit, en '.$environment);

		}

	}

}
?>
