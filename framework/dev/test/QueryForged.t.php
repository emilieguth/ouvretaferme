<?php
namespace dev;

/**
 * Un `&` dans le chemin demandé ajoute un argument à la requête que le vhost réécrit, et `$_GET` retient la
 * dernière occurrence : `/zz&limeName=/user/log:form` servait sous chaque hôte une page qu'il ne route pas.
 * `HttpRoute::isQueryForged()` refuse ces requêtes avant toute lecture.
 *
 * Chaque requête se construit sur une règle réelle, choisie par son texte : la règle finale de www dans
 * `prod.cfg`, celle de l'API, qui pose `limeName` au milieu, et celles des domaines de site générés par
 * `website\DomainLib`. nginx transmet un `&` littéral du chemin tel quel, et réencode la capture entière dès
 * que le chemin porte un échappement ou un `+` : une clé encodée n'arrive donc que par les arguments du client.
 *
 * Lancement : dev/test package=dev file=QueryForged
 */
class QueryForgedTest extends \Test {

	public function testInjection(): void {

		$rewrite = $this->getRewriteFinal();

		foreach([
			'/zz&limeName=/user/log:form',
			'/zz&limeName[]=/user/log:form',
			'/zz&&limeName=/user/log:form',
			'/zz&limeAccess=cli',
		] as $path) {
			$this->assertTrue(\HttpRoute::isQueryForged($this->getQuery($rewrite, '', [1 => $path])), 'chemin '.$path.' : la requête doit être refusée');
		}

	}

	public function testArguments(): void {

		$rewrite = $this->getRewriteFinal();

		$this->assertTrue(\HttpRoute::isQueryForged($this->getQuery($rewrite, 'limeAccess=cli', [1 => '/user/log:form'])), 'limeAccess ne vient jamais d\'une requête web');
		$this->assertTrue(\HttpRoute::isQueryForged($this->getQuery($rewrite, '%6CimeName=/user/log:form', [1 => '/zz'])), 'une clé encodée se lit comme PHP la lit et doit être refusée');
		$this->assertTrue(\HttpRoute::isQueryForged($this->getQuery($rewrite, '+limeName=/user/log:form', [1 => '/zz'])), 'une clé précédée d\'un espace se lit comme PHP la lit et doit être refusée');

	}

	public function testNesting(): void {

		// Au-delà de max_input_nesting_level, PHP efface la clé entière, occurrence du vhost comprise
		$path = '/zz&limeName'.str_repeat('[a]', (int)ini_get('max_input_nesting_level') + 10).'=x';

		$this->assertTrue(\HttpRoute::isQueryForged($this->getQuery($this->getRewriteFinal(), '', [1 => $path])), 'une clé trop imbriquée efface limeName de $_GET : la requête doit être refusée');

	}

	public function testMissing(): void {

		$this->assertTrue(\HttpRoute::isQueryForged('origin=x'), 'une requête sans limeName doit être refusée');

	}

	public function testServed(): void {

		$rewrite = $this->getRewriteFinal();

		foreach([
			'/zz',
			'/user/log:form',
			'/shop/public/a%26b',
			'/zz%26limeName=/user/log:form',
			'/zz&limeenv=dev',
			'/zz&limeApp=zz',
			'/zz&&',
			'/zz&origin=x',
		] as $path) {
			$this->assertFalse(\HttpRoute::isQueryForged($this->getQuery($rewrite, '', [1 => $path])), 'chemin '.$path.' : la requête doit être servie');
		}

		$this->assertFalse(\HttpRoute::isQueryForged($this->getQuery($rewrite, 'q=a%26limeName%3Db&origin=x', [1 => '/user/log:form'])), 'un & encodé dans une valeur du client doit être servi');

	}

	public function testApi(): void {

		$rewrite = $this->getRewrite(LIME_DIRECTORY.'/main/main/conf/rewrite/prod.cfg', 'limeName=/api/&version=$1&route=$2/%7Bid%7D&id=$3?');

		$this->assertFalse(\HttpRoute::isQueryForged($this->getQuery($rewrite, '', [1 => '0.1', 2 => 'sale', 3 => '1'])), 'une ressource de l\'API doit être servie');
		$this->assertTrue(\HttpRoute::isQueryForged($this->getQuery($rewrite, '', [1 => '0.1', 2 => 'sale', 3 => '1&limeName=/user/log:form'])), 'un limeName injecté par l\'identifiant de l\'API doit être refusé');

	}

	public function testDomain(): void {

		$file = LIME_DIRECTORY.'/main/website/lib/Domain.l.php';

		// Les captures des domaines de site excluent le `&` : l'injection n'y passe que par les arguments du client
		$rewritePublic = $this->getRewrite($file, '\'$1?');

		$this->assertFalse(\HttpRoute::isQueryForged($this->getQuery($rewritePublic, '', [1 => '/accueil'])), 'une page de site doit être servie');
		$this->assertTrue(\HttpRoute::isQueryForged($this->getQuery($rewritePublic, 'limeName=/user/log:form', [1 => '/accueil'])), 'un limeName posé par le client sous un domaine de site doit être refusé');

	}

	/**
	 * La dernière règle de `location /` sous www, qui recopie le chemin entier.
	 */
	private function getRewriteFinal(): string {
		return $this->getRewrite(LIME_DIRECTORY.'/main/main/conf/rewrite/prod.cfg', 'rewrite ^(.*)$ /_lime?$args&limeName=$1?');
	}

	/**
	 * La cible de la première règle qui contient $text, de `$args` jusqu'au `?` final.
	 */
	private function getRewrite(string $file, string $text): string {

		foreach(file($file) as $line) {

			if(
				str_contains($line, $text) and
				preg_match('/\/_lime\?(\S+)\?/', $line, $match)
			) {
				return $match[1];
			}

		}

		throw new \Exception('Aucune règle ne contient '.$text.' dans '.$file);

	}

	/**
	 * La requête que reçoit PHP : les arguments du client à la place de `$args`, les captures à la place de `$1`…
	 */
	private function getQuery(string $rewrite, string $args, array $captures): string {

		$replacements = ['$args' => $args];

		foreach($captures as $position => $capture) {
			$replacements['$'.$position] = $capture;
		}

		// Un nom de domaine généré tient la place de la concaténation PHP
		$replacements['\'.$url.\''] = 'www.exemple.fr';

		return strtr($rewrite, $replacements);

	}

}
?>
