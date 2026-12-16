<?php
namespace dev;

/**
 * Une URL de route ->remote() se signe par `Lime::signRemote()`, jamais en collant la clé du paquet
 * derrière un `remoteKey=`.
 *
 * La clé vaut pour tout le parc et ne borne aucun identifiant : collée dans la chaîne de requête,
 * elle part dans les journaux d'accès du serveur, et qui l'y lit ouvre le document de n'importe
 * quelle structure. La signature porte le chemin, les arguments et l'instant, et la clé reste sur
 * le serveur.
 *
 * Le contrat ne se rappelle nulle part sur le chemin de celui qui ajoutera la prochaine route : il
 * écrira son URL dans son Lib, des mois plus tard, sans raison de lire `framework/core/Page.php`.
 * D'où cette sentinelle plutôt qu'une ligne de plus dans CLAUDE.md.
 *
 * Elle lit les chaînes du dépôt : `remoteKey=` écrit à la main, `getRemoteKey()` appelé hors du
 * cadriciel, qui n'a plus de raison d'être depuis que la signature existe, et
 * `setRemoteKeyFallback()` appelé hors du lanceur de tests, qui ouvrirait une route que l'absence de
 * clé ferme.
 *
 * Ce qu'elle ne voit pas : un nom de méthode passé par une chaîne ou par réflexion, et un appel
 * déplacé dans un fichier déclaré, à nombre égal. Les relectures du cadriciel les jugent.
 *
 * Lancement : dev/test package=dev file=RemoteKeySentinel
 */
class RemoteKeySentinelTest extends SentinelTest {

	/**
	 * Qui écrit l'argument : `lime.php` parce que c'est lui qui le signe, le test de la signature
	 * parce qu'il doit nommer ce qu'il contrôle, et celui du journal des erreurs parce qu'il pose une
	 * signature dans un message pour vérifier qu'elle en disparaît. Aucun autre fichier n'a de raison
	 * de l'écrire.
	 * @var array<string, int>
	 */
	const WRITTEN_BY_HAND = [
		'framework/lime.php' => 1,
		'framework/dev/test/RemoteSignature.t.php' => 1,
		'framework/dev/test/ErrorSecret.t.php' => 3,
	];

	/**
	 * `getRemoteKey()` ne sert plus qu'à `signRemote()` et `verifyRemote()` : sa déclaration et leurs
	 * deux appels, tous dans le cadriciel. Le test des documents de vente la lit pour la remettre :
	 * il la retire le temps de faire échouer un rendu, et aucune autre voie ne la rend à la fin du cas.
	 * Le test de la signature la lit pour éprouver ce qu'elle rend avec et sans le repli du lanceur.
	 * `main\SecretLib::getMissing()` la lit pour dire quelle clé de route manque au secret d'une installation de
	 * dev, sans rien signer, et son test pour la remettre après ses cas.
	 * @var array<string, int>
	 */
	const KEY_READ = [
		'framework/lime.php' => 3,
		'framework/dev/test/RemoteSignature.t.php' => 7,
		'commercialisation/selling/test/Pdf.t.php' => 1,
		'main/main/lib/Secret.l.php' => 1,
		'main/main/test/Secret.t.php' => 1,
	];

	/**
	 * Le repli qui tire une clé pour un nom que rien n'a posé ne vaut que sous le lanceur de tests :
	 * posé ailleurs, il ouvrirait hors des tests une route que l'absence de clé ferme. Sa déclaration,
	 * le lanceur qui le pose, le remet s'il en trouve un et le retire en sortant, et le test qui le
	 * retire pour éprouver ce que rend `getRemoteKey()` sans lui.
	 * @var array<string, int>
	 */
	const FALLBACK_SET = [
		'framework/lime.php' => 1,
		'framework/dev/lib/Test.l.php' => 3,
		'framework/dev/test/RemoteSignature.t.php' => 2,
	];

	public function init() {

		foreach($this->getPhpTokens(['remoteKey']) as $file => $tokens) {
			$this->addFound('writtenByHand', $file, $this->findWrittenByHand($tokens));
			$this->addFound('keyRead', $file, $this->findKeyRead($tokens));
			$this->addFound('fallbackSet', $file, $this->findCall($tokens, 'setRemoteKeyFallback'));
		}

	}

	/**
	 * Une chaîne qui porte `remoteKey=`, quelle que soit la forme de la concaténation autour.
	 *
	 * @return int[]
	 */
	private function findWrittenByHand(array $tokens): array {

		$lines = [];

		foreach($tokens as $token) {

			if(str_contains(self::getString($token) ?? '', 'remoteKey=')) {
				$lines[] = $token[2];
			}

		}

		return $lines;

	}

	/**
	 * Un appel à `getRemoteKey()`, qui rend le secret en clair à son appelant.
	 *
	 * @return int[]
	 */
	private function findKeyRead(array $tokens): array {
		return $this->findCall($tokens, 'getRemoteKey');
	}

	/**
	 * Chaque ligne qui nomme la méthode, sa déclaration comprise.
	 *
	 * @return int[]
	 */
	private function findCall(array $tokens, string $method): array {

		$lines = [];

		foreach($tokens as $token) {

			if($token[0] === T_STRING and $token[1] === $method) {
				$lines[] = $token[2];
			}

		}

		return $lines;

	}

	public function testNoRemoteKeyIsWrittenByHand(): void {

		$this->assertRatchet('writtenByHand', self::WRITTEN_BY_HAND, 'remoteKey= écrit à la main, passer par Lime::signRemote()');

	}

	public function testTheFallbackIsSetOnlyByTheRunner(): void {

		$this->assertRatchet('fallbackSet', self::FALLBACK_SET, 'Lime::setRemoteKeyFallback() appelé hors du lanceur de tests, qui seul tire une clé pour un nom que rien n\'a posé : retirer l\'appel, et poser la clé par Lime::setRemoteKey() dans le test qui en a besoin');

	}

	public function testTheKeyIsNotReadOutsideTheFramework(): void {

		$this->assertRatchet('keyRead', self::KEY_READ, 'Lime::getRemoteKey() appelé hors du cadriciel, passer par Lime::signRemote()');

	}

}
?>
