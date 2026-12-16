<?php
namespace dev;

/**
 * Le cadriciel déclare dans `LIME_PHP` (`framework/lime.php`) la version de PHP pour laquelle il
 * s'écrit, et refuse de démarrer sous une plus ancienne. L'image Docker, la notice d'installation et
 * les workflows nomment chacun une version de leur côté : restés en arrière, ils installent un PHP
 * sous lequel l'application ne démarre plus.
 *
 * `LIME_PHP` fait foi. Un écart se corrige dans le fichier nommé, jamais en baissant la constante.
 *
 * Lancement : dev/test package=dev file=PhpVersionSentinel
 */
class PhpVersionSentinelTest extends \Test {

	/**
	 * Les fichiers qui nomment une version de PHP, et le motif qui la capture.
	 */
	const DECLARED = [
		'docker/php-fpm/Dockerfile' => '/^FROM php:(\d+\.\d+)-/m',
		'INSTALL.md' => '/PHP (\d+\.\d+) ou plus/',
		'.github/workflows/api-doc-ai.yml' => '/php-version: \'(\d+\.\d+)\'/',
		'.github/workflows/asset.yml' => '/php-version: \'(\d+\.\d+)\'/',
	];

	/**
	 * Les fichiers restés en arrière, avec la version qu'ils portent encore. Une entrée se retire
	 * dans le diff qui porte le fichier à `LIME_PHP` : le contrôle échoue dès qu'il ne dit plus
	 * la version déclarée ici.
	 */
	const BEHIND = [
	];

	public function testDeclaredVersionsFollowLime(): void {

		$found = [];

		foreach(self::DECLARED as $file => $pattern) {

			// Les workflows ne partent pas dans la copie publiée : ils restent jugés dans le dépôt de l'équipe.
			if(SentinelLib::isRemovedByExport($file)) {
				continue;
			}

			$found = array_merge($found, self::findGap($file, file_get_contents(LIME_DIRECTORY.'/'.$file), $pattern, self::BEHIND[$file] ?? LIME_PHP));

		}

		$this->assertEquals([], $found, 'version de PHP qui ne suit pas LIME_PHP ('.LIME_PHP.', framework/lime.php, qui fait foi), ou fichier de BEHIND qui ne porte plus la version déclarée et dont l\'entrée se retire : '.implode(', ', $found));
		$this->assertEquals([], array_diff_key(self::BEHIND, self::DECLARED), 'entrée de BEHIND sans fichier dans DECLARED');

	}

	public function testDetector(): void {

		$pattern = self::DECLARED['docker/php-fpm/Dockerfile'];

		$this->assertEquals([], self::findGap('a', "FROM node:22\nFROM php:8.6-fpm-bookworm\n", $pattern, '8.6'));
		$this->assertEquals(['a (8.4)'], self::findGap('a', "FROM php:8.4-fpm-bookworm\n", $pattern, '8.6'));
		$this->assertEquals(['a (aucune version lue)'], self::findGap('a', "FROM debian:bookworm\n", $pattern, '8.6'));

	}

	/**
	 * Rend l'écart d'un fichier, ou rien. Un fichier où le motif ne lit plus aucune version est un
	 * écart aussi : le contrôle serait sinon vert sans rien comparer.
	 */
	private static function findGap(string $file, string $content, string $pattern, string $expected): array {

		if(preg_match_all($pattern, $content, $matches) === 0) {
			return [$file.' (aucune version lue)'];
		}

		$gaps = [];

		foreach(array_unique($matches[1]) as $version) {

			if($version !== $expected) {
				$gaps[] = $file.' ('.$version.')';
			}

		}

		return $gaps;

	}

}
