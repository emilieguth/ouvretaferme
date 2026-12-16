<?php
namespace editor;

/**
 * Un contenu d'éditeur piégé, déjà en base, sort neutralisé du rendu.
 *
 * L'écriture nettoie ce que l'éditeur poste (`XmlLib::fromHtml()`), mais un contenu peut arriver en base par un autre
 * chemin, et il est rendu sur des pages dont l'origine porte les comptes : l'espace client de circuitscourts.fr et,
 * sous la même origine, les sites des producteurs. Le rendu le repasse donc par le filtre de `XmlLib::filterReador()`.
 * Chaque contenu de ce test est écrit tel qu'il serait en base, sans passer par `fromHtml()`, et rendu par
 * `EditorUi::value()`, comme une page le rend : le corps et la coupe des figures, que le formateur sérialise à part.
 *
 * Chaque refus se double de la forme légitime correspondante : un filtre qui jetterait tout passerait tous les refus.
 * Le filtre ne joue que sous un hôte déclaré par `\Lime::setSessionHosts()` : chaque cas se rend sous un tel hôte, et
 * le dernier vérifie que les autres hôtes gardent le rendu d'avant.
 *
 * Lancement : dev/test package=editor file=ReadorFilter
 */
class ReadorFilterTest extends \Test {

	const IMAGE = 'https://media.exemple.org/photo.jpg';

	const HOST_DECLARED = 'www.dev-circuitscourts.fr';
	const HOST_SITE = 'www.dev-ouvretaferme.org';

	private array $server = [];
	private array $sessionHosts = [];

	public function setUp(): void {

		$this->server = $_SERVER;
		$this->sessionHosts = new \ReflectionProperty(\Lime::class, 'sessionHosts')->getValue();

		\Lime::setSessionHosts([LIME_ENV => [self::HOST_DECLARED]]);
		$_SERVER['SERVER_NAME'] = self::HOST_DECLARED;

	}

	public function tearDown(): void {

		$_SERVER = $this->server;
		new \ReflectionProperty(\Lime::class, 'sessionHosts')->setValue(NULL, $this->sessionHosts);

	}

	/**
	 * Le rendu complet : le corps, puis chaque coupe de figure, dont le HTML voyage en JSON dans le script de la page.
	 */
	private function render(string $xml): array {

		$h = new EditorUi()->value('<main>'.$xml.'</main>', ['domain' => 'exemple.org']);

		$parts = [$h];

		foreach(ReadorFormatterUi::getCut() as [, $value]) {
			$parts[] = $value;
		}

		// Les coupes s'accumulent dans le processus, d'un rendu au suivant : chaque cas, et les tests qui suivent dans
		// le même lancement, ne lisent que les leurs
		new \ReflectionProperty(FormatterUi::class, 'cut')->setValue(NULL, []);

		return $parts;

	}

	/**
	 * Ce qu'un navigateur exécuterait, chargerait ou posterait dans une sortie : un élément actif, un attribut
	 * d'événement, d'interface ajax ou de suivi, une adresse exécutable, un style qui sort du flux.
	 */
	private function getActive(string $html): array {

		libxml_use_internal_errors(TRUE);

		$dom = new \DOMDocument();
		$dom->loadHTML('<?xml encoding="UTF-8"?><div>'.$html.'</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);

		libxml_clear_errors();

		$active = [];

		foreach($dom->getElementsByTagName('*') as $node) {

			$name = mb_strtolower($node->nodeName);

			if($name === 'script') {

				// Le seul script admis est celui que `EditorUi::value()` écrit lui-même
				if(str_starts_with(trim($node->textContent), 'Reador.') === FALSE) {
					$active[] = 'script';
				}

				continue;

			}

			if(in_array($name, ['iframe', 'object', 'embed', 'form', 'input', 'button', 'style', 'base', 'meta', 'link', 'math'], TRUE)) {

				// Une vidéo garde son iframe, recomposée sur un hébergeur de la liste
				if(
					$name !== 'iframe' or
					preg_match('#^https://(www\.youtube-nocookie\.com|player\.vimeo\.com)/#', $node->getAttribute('src')) !== 1
				) {
					$active[] = $name;
				}

			}

			foreach($node->attributes as $attribute) {

				$attributeName = mb_strtolower($attribute->name);
				// Décodé comme le lit le navigateur : libxml 2.15 écrit en %xx les caractères hors ASCII d'une adresse, la 2.9 les laissait
				$value = preg_replace('/[\s\x00-\x1F\x7F]/', '', mb_strtolower(rawurldecode($attribute->value)));

				if(
					str_starts_with($attributeName, 'on') or
					str_starts_with($attributeName, 'data-ajax') or
					in_array($attributeName, ['ping', 'data-confirm', 'data-href', 'data-get', 'formaction'], TRUE)
				) {
					$active[] = $name.'@'.$attributeName;
				}

				if(
					in_array($attributeName, ['href', 'src'], TRUE) and
					preg_match('/^(javascript|vbscript|data):/', $value) === 1
				) {
					$active[] = $name.'@'.$attributeName.'='.$value;
				}

				if(
					in_array($attributeName, ['href', 'src'], TRUE) and
					preg_match('#^(?:(?:https?|ftp|wss?):/*|(?:[a-z0-9.+-]+:)?//)([^/?\#]*)#', str_replace('\\', '/', $value), $match) === 1 and
					preg_match('/^[\p{L}\p{N}._-]+(:[0-9]+)?$/u', $match[1]) !== 1
				) {
					$active[] = $name.'@'.$attributeName.'='.$value;
				}

				if(
					$attributeName === 'style' and
					preg_match('/(position|url\(|expression|behavior|z-index)/', $value) === 1
				) {
					$active[] = $name.'@style='.$value;
				}

			}

		}

		return $active;

	}

	private function assertInert(string $xml, string $message): array {

		$parts = $this->render($xml);

		foreach($parts as $part) {
			$this->assertEquals([], $this->getActive($part), $message);
		}

		return $parts;

	}

	public function testElementsThatRunLeaveWithTheirContent(): void {

		[$h] = $this->assertInert(
			'<p>Avant<SCRIPT>alert(1)</SCRIPT><script>alert(2)</script><style>p{position:fixed}</style><textarea>&lt;script&gt;</textarea></p>'.
			'<script>alert(3)</script>'.
			'<p><iframe src="https://exemple.org/"></iframe><svg><script>alert(4)</script></svg>Après</p>'.
			'<p><![CDATA[<script>alert(5)</script>]]></p>',
			'un élément qui exécute ou embarque part avec son contenu'
		);

		$this->assertTrue(str_contains($h, 'Avant'), 'le texte autour reste');
		$this->assertTrue(str_contains(html_entity_decode($h), 'Après'), 'le texte autour reste');
		$this->assertFalse(str_contains($h, 'alert(1)'), 'le contenu d\'un script part avec lui');
		$this->assertTrue(str_contains($h, '&lt;script&gt;alert(5)'), 'une section CDATA ressort en texte échappé');

	}

	public function testUnknownElementsAreUnwrapped(): void {

		[$h] = $this->assertInert(
			'<p><form action="/user/log:in"><input name="login" value="x"/><button>Envoyer</button></form>texte</p>'.
			'<div onclick="alert(1)"><p>Paragraphe déballé</p></div>'.
			'<p><img src="x" onerror="alert(1)"/></p>',
			'un élément inconnu se déballe, ses enfants passant le filtre'
		);

		$this->assertTrue(str_contains($h, 'Envoyer'), 'le texte d\'un élément inconnu reste');
		$this->assertTrue(str_contains(html_entity_decode($h), 'Paragraphe déballé'), 'un paragraphe sous un élément inconnu reste');

	}

	public function testAttributesOutsideTheVocabularyFall(): void {

		[$h] = $this->assertInert(
			'<p ONCLICK="alert(1)" onrender="alert(2)" id="x" class="btn" data-ajax="/user/log:out" data-ajax-class="Ajax.Navigation" data-ajax-method="post">Un</p>'.
			'<p><a url="https://exemple.org/" ping="https://autre.example/" data-confirm="?" target="_self">Deux</a></p>'.
			'<p><span style="position:fixed;top:0;left:0;width:100%;height:100%;color:#123456" size="huge" highlight="1">Trois</span></p>'.
			'<header size="1" style="text-align: center; background: url(https://autre.example/)">Titre</header>',
			'un attribut hors du vocabulaire tombe, et un style ne garde que ses règles'
		);

		$this->assertTrue(str_contains($h, 'color: #123456;'), 'la couleur d\'un texte reste');
		$this->assertTrue(str_contains($h, '<h3 style="text-align: center;">Titre</h3>'), 'le titre garde son alignement');
		$this->assertTrue(str_contains($h, 'href="https://exemple.org/"'), 'un lien sûr reste');

	}

	public function testStyleKeepsOnlyTheReadingList(): void {

		[$h] = $this->assertInert(
			'<p><span style="font-size: 1.7rem; FONT-WEIGHT: 700; font-family: Arial, sans-serif; margin-bottom: 1.2rem; position:fixed; z-index: 10">Colle</span></p>'.
			'<p><span style="background-color: url(https://autre.example/); color: expression(alert(1)); font-family: a\\62 c; font-style: /* x */ italic; text-decoration: underline">Piege</span></p>'.
			'<p><span style="color: red; @import url(https://autre.example/x.css)">Importe</span></p>'.
			'<p><span style="margin-top: -40rem; margin: 0 calc(0px - 9999px); margin-bottom: calc(40rem * sin(270deg)); margin-right: 0px !important; margin-left: 2em">Recule</span></p>'.
			'<p><span style="line-height: 1.38; line-height: url(https://autre.example/)">Interligne</span></p>'.
			'<p><span style="line-height: 1; line-height: 0.99; line-height: 1.25em; line-height: 0">Interligne borne</span></p>'.
			'<p><span style="line-height: normal; line-height: 1em">Interligne normal</span></p>'.
			'<p><span style="font-size: 64px; font-size: 64.01px; font-size: 12px !important">Police px</span> <span style="font-size: 48pt; font-size: 48.5pt">Police pt</span> <span style="font-size: 4rem; font-size: 4.1rem">Police rem</span> <span style="font-size: 2em; font-size: 150%; font-size: larger">Police relative</span> <span style="font-size: x-large">Police absolue</span> <span style="font-size: xxx-large">Police maximale</span></p>'.
			'<p><span style="letter-spacing: 0.05em; letter-spacing: expression(alert(1)); letter-spacing: -2em; letter-spacing: calc(1em * sin(270deg))">Espace</span></p>'.
			'<p><span style="text-transform: uppercase; text-transform: /* x */ none">Capitales</span></p>',
			'un style ne garde que les propriétés de la liste de lecture, et une valeur douteuse tombe avec sa déclaration'
		);

		$this->assertTrue(str_contains($h, '<span style="font-size: 1.7rem; font-weight: 700; font-family: Arial, sans-serif; margin-bottom: 1.2rem;">Colle</span>'), 'la mise en forme d\'un texte collé reste, réécrite déclaration par déclaration');
		$this->assertTrue(str_contains($h, '<span style="text-decoration: underline;">Piege</span>'), 'une ressource, une expression, un échappement et un commentaire tombent avec leur déclaration');
		$this->assertTrue(str_contains($h, '<span style="color: red;">Importe</span>'), 'un @import tombe, la couleur reste');
		$this->assertTrue(str_contains($h, '<span style="margin-right: 0px !important; margin-left: 2em;">Recule</span>'), 'une marge qui recule tombe, écrite ou calculée, une marge ordinaire reste');
		$this->assertTrue(str_contains($h, '<span style="line-height: 1.38;">Interligne</span>'), 'l\'interligne d\'un texte collé reste, une ressource tombe');
		$this->assertTrue(str_contains($h, '<span style="line-height: 1;">Interligne borne</span>'), 'un interligne de 1 reste, plus bas ou en longueur il tombe');
		$this->assertTrue(str_contains($h, '<span style="line-height: normal;">Interligne normal</span>'), 'l\'interligne normal reste, un interligne en longueur tombe');
		$this->assertTrue(str_contains($h, '<span style="font-size: 64px;">Police px</span>'), 'une police de 64 px reste, au-delà ou en !important elle tombe');
		$this->assertTrue(str_contains($h, '<span style="font-size: 48pt;">Police pt</span>'), 'une police de 48 pt reste, au-delà elle tombe');
		$this->assertTrue(str_contains($h, '<span style="font-size: 4rem;">Police rem</span>'), 'une police de 4 rem reste, au-delà elle tombe');
		$this->assertTrue(str_contains($h, '<span>Police relative</span>'), 'une police rapportée au parent tombe');
		$this->assertTrue(str_contains($h, '<span style="font-size: x-large;">Police absolue</span>'), 'une taille nommée absolue reste');
		$this->assertTrue(str_contains($h, '<span style="font-size: xxx-large;">Police maximale</span>'), 'jusqu\'à la plus grande, sous la borne de 64 px');
		$this->assertTrue(str_contains($h, '<span style="letter-spacing: 0.05em;">Espace</span>'), 'l\'espacement des lettres reste, une expression et un espacement négatif, écrit ou calculé, tombent');
		$this->assertTrue(str_contains($h, '<span style="text-transform: uppercase;">Capitales</span>'), 'la casse reste, un commentaire tombe');

	}

	public function testUnsafeLinksKeepTheirText(): void {

		[$h] = $this->assertInert(
			'<p><a url="JAVASCRIPT:alert(1)">Un</a></p>'.
			'<p><a url="java&#9;script:alert(1)">Deux</a></p>'.
			'<p><a url="&#x6A;avascript:alert(1)">Trois</a></p>'.
			'<p><a url="https://www.circuitscourts.fr%2eautre.example/">Quatre</a></p>'.
			'<p><a url="https://www.circuitscourts.fr。autre.example/">Cinq</a></p>'.
			'<p><a url="https://www.circuitscourts.fr@autre.example/">Six</a></p>'.
			'<p><a href="javascript:alert(1)">Sept</a></p>'.
			'<p><a url="mailto:contact@exemple.org">Huit</a> <a url="/espace-client">Neuf</a> <a href="https://exemple.org/ancien">Dix</a></p>'.
			'<p><a url="https://www.café.fr/">Onze</a> <a url="https://mon_jardin.exemple.org/">Douze</a></p>',
			'un lien exécutable ou dont l\'hôte en cache un autre perd son adresse'
		);

		foreach(['Un', 'Deux', 'Trois', 'Quatre', 'Cinq', 'Six', 'Sept'] as $text) {
			$this->assertTrue(str_contains($h, '<p>'.$text.'</p>'), 'le lien refusé garde son texte ('.$text.')');
		}

		$this->assertTrue(str_contains($h, 'href="mailto:contact@exemple.org"'), 'mailto: reste un lien');
		$this->assertTrue(str_contains($h, 'href="/espace-client"'), 'une adresse relative reste un lien');
		$this->assertTrue(str_contains($h, 'href="https://exemple.org/ancien"'), 'l\'adresse ancienne en href reste un lien');
		$this->assertTrue(str_contains(rawurldecode(html_entity_decode($h)), 'href="https://www.café.fr/"'), 'un hôte accentué reste un lien');
		$this->assertTrue(str_contains($h, 'href="https://mon_jardin.exemple.org/"'), 'un sous-domaine à tiret bas reste un lien');

	}

	/**
	 * Un navigateur lit une barre inverse comme une barre dans une adresse http(s), et l'hôte d'une telle adresse
	 * derrière autant de barres qu'il y en a, ou sans aucune quand son schéma n'est pas celui de la page.
	 */
	public function testLinksWithBackslashesKeepTheirText(): void {

		[$h] = $this->assertInert(
			'<p><a url="https:/\exemple.org@evil.example/">Un</a></p>'.
			'<p><a url="https:\\\\exemple.org@evil.example/">Deux</a></p>'.
			'<p><a url="/\exemple.org@evil.example/">Trois</a></p>'.
			'<p><a url="\/exemple.org@evil.example/">Quatre</a></p>'.
			'<p><a url=" &#9;/\exemple.org@evil.example/">Cinq</a></p>'.
			'<p><a url="http:exemple.org@evil.example/">Six</a></p>'.
			'<p><a url="HTTPS:/\www.circuitscourts.fr%2eautre.example/">Sept</a></p>'.
			'<p><a url="https://exemple.org/chemin\x">Huit</a> <a url="https://exemple.org/?q=a\@b">Neuf</a> <a url="/chemin?q=a\b">Dix</a></p>'.
			'<figure interactive="false"><image url="'.self::IMAGE.'" width="100" height="80" color="#ffffff" link="https:\\\\exemple.org@evil.example/" title="Une photo"/></figure>',
			'un lien dont l\'hôte se lit derrière une barre inverse ou une barre seule perd son adresse'
		);

		foreach(['Un', 'Deux', 'Trois', 'Quatre', 'Cinq', 'Six', 'Sept'] as $text) {
			$this->assertTrue(str_contains($h, '<p>'.$text.'</p>'), 'le lien refusé garde son texte ('.$text.')');
		}

		$this->assertTrue(str_contains($h, 'href="https://exemple.org/chemin\x"'), 'une barre inverse dans le chemin reste un lien');
		$this->assertTrue(str_contains($h, 'href="https://exemple.org/?q=a\@b"'), 'une barre inverse dans la requête reste un lien');
		$this->assertTrue(str_contains($h, 'href="/chemin?q=a\b"'), 'une adresse relative à barre inverse dans la requête reste un lien');
		$this->assertTrue(str_contains($h, 'alt="Une photo"'), 'l\'image au lien refusé reste');
		$this->assertFalse(str_contains($h, 'evil.example'), 'le lien refusé de l\'image tombe');

	}

	public function testMediaValuesAreBounded(): void {

		[$h] = $this->assertInert(
			'<figure interactive="false"><image url="'.self::IMAGE.'" width="100" height="80" color="red;position:fixed;top:0" link="javascript:alert(1)" title="Une photo"/></figure>'.
			'<figure interactive="false"><image url="javascript:alert(1)" width="100" height="80" color="#ffffff"/></figure>'.
			'<figure interactive="false"><image url="'.self::IMAGE.'" width="0" height="80" color="#ffffff"/></figure>'.
			'<figure interactive="false"><video source="youtube" url="https://www.youtube.com/watch?v=abcdefghijk" width="854" height="480"/></figure>'.
			'<figure interactive="false"><video source="autre" url="https://autre.example/" width="854" height="480"/></figure>'.
			'<figure interactive="false"><quote about="quote&quot; onmouseover=&quot;alert(1)" border="solid-grey"><p>Citation</p></quote></figure>'.
			'<figure interactive="false"><grid columns="9" border="x"><cell><p>Case</p></cell></grid></figure>'.
			'<header size="7">Titre sans taille</header>',
			'une valeur d\'attribut hors de celles que l\'écriture pose tombe'
		);

		$this->assertTrue(str_contains($h, 'alt="Une photo"'), 'une image valide reste');
		$this->assertTrue(str_contains($h, 'youtube-nocookie.com/embed/abcdefghijk'), 'une vidéo d\'un hébergeur de la liste reste');
		$this->assertTrue(str_contains($h, 'Citation'), 'une citation garde son texte');
		$this->assertTrue(str_contains($h, 'Case'), 'une grille garde son texte');
		$this->assertTrue(str_contains($h, '<p>Titre sans taille</p>'), 'un titre sans taille rendue devient un paragraphe');

	}

	public function testTheFigureCutIsFiltered(): void {

		$images = '';

		for($i = 1; $i <= 20; $i++) {

			$images .= ($i === 17) ?
				'<image url="'.self::IMAGE.'" width="100" height="80" color="#ffffff" link="javascript:alert(1)" title="piège" onload="alert(1)"/><script>alert(1)</script>' :
				'<image url="'.self::IMAGE.'" width="100" height="80" color="#ffffff" title="Photo '.$i.'"/>';

		}

		$parts = $this->assertInert('<figure interactive="false">'.$images.'</figure>', 'la coupe d\'une figure passe le même filtre');

		$this->assertTrue(count($parts) > 1, 'la figure de 20 photos est coupée');
		$this->assertTrue(str_contains(html_entity_decode(implode('', $parts)), 'piège'), 'la photo piégée au-delà de la coupe reste, sans son piège');

	}

	public function testOtherRootsAreRenderedAsContent(): void {

		$h = new ReadorFormatterUi()->getFromXml('<p onclick="alert(1)">Sans enveloppe</p>');

		$this->assertEquals([], $this->getActive($h), 'une racine autre que main perd ses attributs');
		$this->assertTrue(str_contains($h, 'Sans enveloppe'), 'et garde son texte');

	}

	public function testOtherHostsKeepTheirRendering(): void {

		$xml = '<p><span style="color: rgb(43, 129, 19); position:fixed;">En couleur</span></p>';

		[$h] = $this->render($xml);
		$this->assertFalse(str_contains($h, 'position'), 'sous un hôte déclaré, une propriété hors de la liste de lecture tombe');

		$_SERVER['SERVER_NAME'] = self::HOST_SITE;

		[$h] = $this->render($xml);
		$this->assertTrue(str_contains($h, 'position:fixed'), 'sous un autre hôte, le contenu garde sa mise en forme');

	}

}
?>
