<?php
namespace editor;

/**
 * Le panneau de lien de l'éditeur complétait toute adresse qui ne commençait pas par http(s) en https:// :
 * « mailto:a@exemple.org » devenait « https://mailto:a@exemple.org », un lien mort, sans rien dire.
 * `EditorFormat.readLink()` rend l'adresse que le lien reçoit, ou null ; le panneau reste alors ouvert et le champ
 * passe en erreur.
 *
 * Chaque adresse rendue se compare à ce que le serveur garde d'un `<a href>` : l'enregistrement
 * (`XmlLib::fromHtml()`) puis le rendu public (`ReadorFormatterUi`). Une adresse refusée l'est parce que l'un des
 * deux retirerait le lien, ou parce que le navigateur ne l'ouvrirait pas. Le geste lui-même (champ en erreur,
 * panneau ouvert, lien rouvert et validé tel quel) se joue dans Chrome.
 *
 * Lancement : dev/test package=editor file=LinkValid
 */
class LinkValidTest extends \Test {

	/** Écrite par l'auteur => adresse que le lien reçoit */
	const KEPT = [
		'https://exemple.org/page' => 'https://exemple.org/page',
		'http://exemple.org' => 'http://exemple.org',
		'HTTPS://Exemple.org/' => 'HTTPS://Exemple.org/',
		'  https://exemple.org/  ' => 'https://exemple.org/',
		'mailto:prenom@exemple.org' => 'mailto:prenom@exemple.org',
		'mailto:prenom@exemple.org?subject=Bonjour à tous' => 'mailto:prenom@exemple.org?subject=Bonjour à tous',
		'tel:+33612345678' => 'tel:+33612345678',
		'ftp://exemple.org/fichier' => 'ftp://exemple.org/fichier',
		'/boutique' => '/boutique',
		'./page' => './page',
		'../page' => '../page',
		'?q=1' => '?q=1',
		'#horaires' => '#horaires',
		'//cdn.exemple.org/a' => '//cdn.exemple.org/a',
	];

	const COMPLETED = [
		'exemple.org' => 'https://exemple.org',
		'www.exemple.org/page?x=1&y=2#z' => 'https://www.exemple.org/page?x=1&y=2#z',
		'sous.domaine.fr:8080/x' => 'https://sous.domaine.fr:8080/x',
		'mon_jardin.exemple.org' => 'https://mon_jardin.exemple.org',
		'café.fr' => 'https://café.fr',
		'localhost' => 'https://localhost',
		'localhost:8080' => 'https://localhost:8080',
		'prenom@exemple.org' => 'mailto:prenom@exemple.org',
		'prenom.nom+tag@sous.exemple.org' => 'mailto:prenom.nom+tag@sous.exemple.org',
	];

	/**
	 * Écrite par l'auteur => la forme que le panneau aurait à poser, que l'enregistrement ou le rendu retire, ou
	 * NULL pour une adresse que le serveur garderait mais que le navigateur n'ouvrirait pas : vide, un mot, un nombre,
	 * un schéma sans // hors mailto: et tel:, un blanc, une barre oblique inverse où il lirait un autre hôte.
	 */
	const REFUSED = [
		'' => NULL,
		'   ' => NULL,
		'63000' => NULL,
		'2026' => NULL,
		'2026-12-07' => NULL,
		'06 12' => NULL,
		'06 12 34 56 78' => NULL,
		'motseul' => NULL,
		'192.168.1.10' => NULL,
		'exemple .org' => NULL,
		'mailto:' => NULL,
		'tel:' => NULL,
		'sms:+33612345678' => NULL,
		'whatsapp:+33612345678' => NULL,
		'user:pass@exemple.org' => NULL,
		'C:\fichier.txt' => NULL,
		'https:/\exemple.org@example.org' => NULL,
		'https:\\\\exemple.org@example.org' => NULL,
		'/\exemple.org@example.org' => NULL,
		'javascript:1' => 'javascript:1',
		" JaVa\tScript:alert(1)" => "JaVa\tScript:alert(1)",
		'vbscript:msgbox(1)' => 'vbscript:msgbox(1)',
		'data:text/html,x' => 'data:text/html,x',
		'https://exemple.org@autre.example/' => 'https://exemple.org@autre.example/',
		'https://exemple.org%2eautre.example/' => 'https://exemple.org%2eautre.example/',
		'exemple.org%2eautre.example' => 'https://exemple.org%2eautre.example',
	];

	private array $server = [];
	private array $sessionHosts = [];

	/** Le rendu public ne filtre les liens que sous un hôte déclaré par `\Lime::setSessionHosts()` (ReadorFilter) */
	public function setUp(): void {

		$this->server = $_SERVER;
		$this->sessionHosts = new \ReflectionProperty(\Lime::class, 'sessionHosts')->getValue();

		\Lime::setSessionHosts([LIME_ENV => ['www.dev-circuitscourts.fr']]);
		$_SERVER['SERVER_NAME'] = 'www.dev-circuitscourts.fr';

	}

	public function tearDown(): void {

		$_SERVER = $this->server;
		new \ReflectionProperty(\Lime::class, 'sessionHosts')->setValue(NULL, $this->sessionHosts);

	}

	public function testKeptAndCompletedAddressesAreWhatTheServerKeeps(): void {

		$addresses = self::KEPT + self::COMPLETED;
		$result = $this->readLinks(array_keys($addresses));

		foreach($addresses as $written => $expected) {

			$this->assertEquals($expected, $result[$written] ?? NULL, 'le panneau rend « '.$expected.' » pour « '.$written.' »');

			$this->assertEquals($expected, $this->getSavedHref($expected), 'l\'enregistrement garde « '.$expected.' »');
			$this->assertEquals($expected, $this->getRenderedHref($expected), 'le rendu garde « '.$expected.' »');

		}

	}

	public function testRefusedAddressesMakeNoLink(): void {

		// Au-delà de 2 000 caractères, la saisie est refusée avant toute expression
		$long = 'https://exemple.org/'.str_repeat('a', 2000);

		$result = $this->readLinks([...array_keys(self::REFUSED), $long]);

		$this->assertTrue(array_key_exists($long, $result) and $result[$long] === NULL, 'le panneau refuse une adresse de plus de 2 000 caractères');

		foreach(self::REFUSED as $written => $href) {

			$this->assertTrue(array_key_exists($written, $result) and $result[$written] === NULL, 'le panneau refuse « '.$written.' »');

			if($href !== NULL) {
				$this->assertTrue(
					$this->getSavedHref($href) === NULL or $this->getRenderedHref($href) === NULL,
					'l\'enregistrement ou le rendu retire « '.$href.' »'
				);
			}

		}

	}

	private function getSavedHref(string $href): ?string {

		$xml = (string)new XmlLib()->fromHtml('<p><a href="'.htmlspecialchars($href, ENT_QUOTES).'">lien</a></p>');

		if(preg_match('/<a [^>]*url="([^"]*)"/', $xml, $match) !== 1) {
			return NULL;
		}

		return html_entity_decode($match[1], ENT_QUOTES);

	}

	private function getRenderedHref(string $href): ?string {

		$xml = (string)new XmlLib()->fromHtml('<p><a href="'.htmlspecialchars($href, ENT_QUOTES).'">lien</a></p>');
		$html = new ReadorFormatterUi()->getFromXml($xml, ['domain' => 'exemple.org']);

		if(preg_match('/<a [^>]*href="([^"]*)"/', $html, $match) !== 1) {
			return NULL;
		}

		// Le rendu encode un hôte accentué et un blanc
		return rawurldecode(html_entity_decode($match[1], ENT_QUOTES));

	}

	/**
	 * Le vrai editor.js sous node, sur un document factice : seule `EditorFormat.readLink()` y est appelée.
	 *
	 * @return array<string, ?string>
	 */
	private function readLinks(array $values): array {

		$script = '
			const vm = require("vm");
			const fs = require("fs");

			const noop = new Proxy(function() {}, {
				get: (target, name) => (name === Symbol.toPrimitive) ? () => "" : noop,
				apply: () => noop,
				construct: () => noop
			});

			const context = vm.createContext({
				document: noop,
				window: noop,
				Lime: noop
			});

			const {EditorFormat} = vm.runInContext(fs.readFileSync('.json_encode(LIME_DIRECTORY.'/framework/editor/static/js/editor.js').', "utf8") +"\n;({EditorFormat})", context);

			const values = '.json_encode(array_map(strval(...), $values)).';

			process.stdout.write(JSON.stringify(values.map(value => [value, EditorFormat.readLink(value)])));
		';

		$links = [];

		foreach($this->evalNode($script) ?? [] as [$value, $link]) {
			$links[$value] = $link;
		}

		return $links;

	}

}
?>
