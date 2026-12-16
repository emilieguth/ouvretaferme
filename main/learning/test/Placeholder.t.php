<?php
namespace learning;

require_once __DIR__.'/PlaceholderFixture.php';

/**
 * Le moteur des balises de leçon (`PlaceholderLib`) et son rendu (`PlaceholderUi`), sur les
 * déclarations et les rendus de `PlaceholderFixture.php`, que `setUp()` inscrit seuls aux événements
 * `getPlaceholders` et `getPlaceholderRenderers`, à la place de ceux qu'un package y inscrit, et que
 * `tearDown()` retire. Les règles communes s'éprouvent ainsi sans dépendre de la
 * comptabilité. Rien n'est lu ni écrit en base : les formations sont construites en mémoire.
 *
 * Lancement : dev/test package=learning file=Placeholder
 */
class PlaceholderTest extends \Test {

	private array $observersInitial = [];

	public function setUp(): void {

		parent::setUp();

		$this->observersInitial = \Package::getObservers();

		$this->observe(['placeholderFixture']);

	}

	public function tearDown(): void {

		\Package::setObservers($this->observersInitial);

		parent::tearDown();

	}

	public function testDeclaredTwice(): void {

		$this->assertEquals(['valeur', 'reseau'], array_keys(PlaceholderLib::getDeclarations()), 'les noms du décor, dans l\'ordre déclaré');

		$this->observe(['placeholderFixture', 'placeholderTwin']);

		try {
			PlaceholderLib::getDeclarations();
			$this->assertFail('un nom déclaré deux fois lève');
		} catch(\Exception $e) {
			$this->assertEquals('Placeholder valeur is declared twice', $e->getMessage(), 'un nom déclaré deux fois lève, en le nommant');
		}

	}

	/**
	 * La borne : chaque formation ne reçoit que les noms qui y valent, et une formation où aucun ne vaut
	 * garde tout texte tel quel, accolades comprises.
	 */
	public function testBorne(): void {

		$this->assertEquals(['valeur'], array_keys(PlaceholderLib::getByCourse($this->getTeam())), 'l\'équipe');
		$this->assertEquals(['reseau'], array_keys(PlaceholderLib::getByCourse($this->getNetwork())), 'le réseau du décor');
		$this->assertEquals([], PlaceholderLib::getByCourse($this->getNetwork(456)), 'un autre réseau');

		foreach(['<p>{{inconnu}}</p>', '<p>{{valeur}}</p>', '<p><a href="https://exemple.org/?q={{valeur:x}}">x</a></p>', '<p>{{valeur:x</p>'] as $text) {
			$this->assertEquals(NULL, PlaceholderLib::getRefusal($text, FALSE, $this->getNetwork(456)), 'un réseau hors borne garde '.$text);
		}

		PlaceholderLib::checkOutside('Le cadre de {{valeur:x}}', $this->getNetwork(456));
		$this->assertPass('hors borne, un nom de leçon porte des accolades');

	}

	/**
	 * Ce que l'éditeur propose à la frappe de `{{` : les arguments déclarés des noms qui valent dans la
	 * formation, et rien d'un nom qui vaut sans déclarer d'`arguments`.
	 */
	public function testProposals(): void {

		$this->assertEquals([], PlaceholderLib::getProposals($this->getTeam()), 'l\'équipe : `valeur` vaut sans être proposé');
		$this->assertEquals(
			[['name' => 'reseau', 'argument' => NULL], ['name' => 'reseau', 'argument' => 'nord']],
			PlaceholderLib::getProposals($this->getNetwork()),
			'le réseau du décor : `reseau` nu, puis avec son argument'
		);
		$this->assertEquals([], PlaceholderLib::getProposals($this->getNetwork(456)), 'un autre réseau : rien');

	}

	/**
	 * Les règles du moteur, chacune refusée sous son nom avec la balise telle qu'écrite, et ce qui les
	 * passe toutes.
	 */
	public function testRefusals(): void {

		$team = $this->getTeam();

		foreach([
			'nom inconnu' => ['<p>Voir {{inconnu:x}}.</p>', ['learning\Placeholder::unknown', '{{inconnu:x}}']],
			'nom hors de sa borne' => ['<p>{{reseau}}</p>', ['learning\Placeholder::excluded', '{{reseau}}']],
			'balise dans un attribut' => ['<p><a href="https://exemple.org/?q={{valeur:x}}">Voir</a></p>', ['learning\Placeholder::attribute', '<a href="https://exemple.org/?q={{valeur:x}}">']],
			'balise après un chevron dans un attribut' => ['<p><a title="a>b {{valeur:x}}" href="https://exemple.org/">Voir</a></p>', ['learning\Placeholder::attribute', '<a title="a>b {{valeur:x}}" href="https://exemple.org/">']],
			'balise coupée par une mise en forme' => ['<p>Voir {{valeur:<b>x</b>}}.</p>', ['learning\Placeholder::broken', '{{valeur:']],
			'balise inachevée suivie de balisage' => ['<p>Voir {{valeur:x.</p><p>Suite</p>', ['learning\Placeholder::broken', '{{valeur:x.']],
			'balise inachevée en fin de texte' => ['<p>Voir</p>{{valeur:x', ['learning\Placeholder::broken', '{{valeur:x']],
			'balise coupée à son ouverture' => ['<p>Voir <b>{</b>{valeur:x}}.</p>', ['learning\Placeholder::broken', '{{valeur:x}}']],
			'balise ouverte dans une mise en forme' => ['<p>Voir {<b>{valeur:x}</b>}.</p>', ['learning\Placeholder::broken', '{{valeur:x}']],
			'balise fermée dans une mise en forme' => ['<p>Voir {<b>{valeur:x}}</b>.</p>', ['learning\Placeholder::broken', '{{valeur:x}}']],
			'balise coupée autour d\'une balise juste' => ['<p>Voir {{valeur:x|le {{valeur:y}}}<b>}</b>.</p>', ['learning\Placeholder::broken', '{{valeur:x|le {{valeur:y}}}']],
			'refus de la déclaration' => ['<p>Voir {{valeur}}.</p>', ['placeholderFixture\Placeholder::argument', '{{valeur}}']],
			'refus de la déclaration sur la balise intérieure' => ['<p>Voir {{valeur:x|le {{valeur}}}}.</p>', ['placeholderFixture\Placeholder::argument', '{{valeur}}']],
			'refus de la balise extérieure, telle qu\'écrite' => ['<p>Voir {{inconnu:x|le {{valeur:y|z}}}}.</p>', ['learning\Placeholder::unknown', '{{inconnu:x|le {{valeur:y|z}}}}']],
			'caractère de jeton dans une balise' => ['<p>{{valeur:x|'.PlaceholderLib::TOKEN_OPEN.'7'.PlaceholderLib::TOKEN_CLOSE.'}}</p>', ['learning\Placeholder::character', '']],
			'caractère de jeton à côté d\'une balise' => ['<p>'.PlaceholderLib::TOKEN_CLOSE.' {{valeur:x}}</p>', ['learning\Placeholder::character', '']],
		] as $case => [$text, $refusal]) {
			$this->assertEquals($refusal, PlaceholderLib::getRefusal($text, FALSE, $team), $case);
		}

		$this->assertEquals(['placeholderFixture\Placeholder::title', '{{valeur:x}}'], PlaceholderLib::getRefusal('Le titre {{valeur:x}}', TRUE, $team), 'la déclaration reçoit le titre');

		foreach([
			'<p>Voir {{valeur:x}}.</p>',
			'<p>Voir {{ valeur :x|le texte}}.</p>',
			'<p>Voir {{valeur:x|le {{valeur:y|z}}}}, puis {{valeur:w}}.</p>',
			'<p>Sans balise, une accolade { seule.</p>',
			'<p>Deux accolades fermantes sans ouvrante, x}<b>}</b>.</p>',
		] as $text) {
			$this->assertEquals(NULL, PlaceholderLib::getRefusal($text, FALSE, $team), 'accepté : '.$text);
		}

		$network = $this->getNetwork();

		$this->assertEquals(NULL, PlaceholderLib::getRefusal('<p>Avant.</p><p> {{reseau}} </p>', FALSE, $network), 'seule dans son paragraphe');
		$this->assertEquals(['placeholderFixture\Placeholder::alone', '{{reseau}}'], PlaceholderLib::getRefusal('<p>Avant {{reseau}}</p>', FALSE, $network), 'pas seule dans son paragraphe');
		$this->assertEquals(['placeholderFixture\Placeholder::alone', '{{reseau}}'], PlaceholderLib::getRefusal('<p>{{reseau}} après</p>', FALSE, $network), 'pas seule dans son paragraphe, après elle');

	}

	/**
	 * Le refus d'un texte de bloc se lève sous son nom, avec la balise, pour le champ qui l'écrit.
	 */
	public function testCheckThrows(): void {

		// Une écriture se construit toujours sous un `FailWatch`, qui charge la chaîne d'erreur.
		new \FailWatch();

		try {
			PlaceholderLib::check('<p>{{inconnu}}</p>', FALSE, $this->getTeam(), 'content');
			$this->assertFail('le refus se lève');
		} catch(\FailException $e) {
			$this->assertEquals(['learning\Placeholder::unknown', ['placeholder' => '{{inconnu}}'], 'content'], [$e->getMessage(), $e->arguments, $e->wrapper], 'le refus se lève, avec la balise, sur le champ qui l\'écrit');
		}

		PlaceholderLib::check('<p>{{valeur:x}}</p>', FALSE, $this->getTeam());
		$this->assertPass('une balise juste passe');

	}

	/**
	 * Hors d'un bloc, toute balise est refusée dans une formation où des noms valent, connue ou non.
	 */
	public function testOutside(): void {

		new \FailWatch();

		foreach(['La leçon de {{valeur:x}}', 'La leçon de {{inconnu}}', 'Une {{ coupée'] as $text) {

			try {
				PlaceholderLib::checkOutside($text, $this->getTeam());
				$this->assertFail('refusé hors d\'un bloc : '.$text);
			} catch(\FailException $e) {
				$this->assertEquals('learning\Placeholder::outside', $e->getMessage(), 'refusé hors d\'un bloc : '.$text);
			}

		}

		PlaceholderLib::checkOutside('Une leçon sans balise', $this->getTeam());
		PlaceholderLib::checkOutside(NULL, $this->getTeam());
		$this->assertPass('un texte sans balise, ou absent, passe');

	}

	/**
	 * Le rendu (`PlaceholderUi`) sur les rendus du décor : la balise la plus profonde d'abord, la
	 * balise laissée telle qu'écrite, le paragraphe remplacé ou retiré, et jamais un attribut ni un
	 * nom qui ne vaut pas dans la formation.
	 */
	public function testRender(): void {

		$eLesson = new Lesson(['placeholdersAccepted' => ['valeur', 'reseau']]);

		foreach([
			'<p>Un {{valeur:x|y}}.</p>' => '<p>Un <b>x</b>y.</p>',
			'<p>{{valeur:a|b {{ valeur:c|d}}}}</p>' => '<p><b>a</b>b <b>c</b>d</p>',
			'<p>{{valeur:garde|y}}</p>' => '<p>{{valeur:garde|y}}</p>',
			'<p>{{valeur:a|{{valeur:garde|y}}}}</p>' => '<p>{{valeur:a|{{valeur:garde|y}}}}</p>',
			'<p>{{valeur:a|{{valeur:c|d}} {{valeur:garde}}}}</p>' => '<p>{{valeur:a|<b>c</b>d {{valeur:garde}}}}</p>',
			'<p>{{reseau:nord|{{valeur:x}}}}</p>' => '<p>{{reseau:nord|<b>x</b>}}</p>',
			'<p>A</p><p> {{reseau:nord}} </p><p>B</p>' => '<p>A</p><div class="nord">Nord</div><p>B</p>',
			'<p>A</p><p>{{reseau}}</p>' => '<p>A</p>',
			'<p style="text-align: center;">{{reseau:sud}}</p>' => '<p style="text-align: center;">Sud</p>',
			'<p>{{reseau:garde}}</p>' => '<p>{{reseau:garde}}</p>',
			'<p>Voir {{reseau:nord}}</p>' => '<p>Voir {{reseau:nord}}</p>',
			'<li>{{reseau:nord}}</li>' => '<li>{{reseau:nord}}</li>',
			'<p title="{{valeur:x}}">{{valeur:y}}</p>' => '<p title="{{valeur:x}}"><b>y</b></p>',
			'<p>{{inconnu}} {{valeur:x</p>' => '<p>{{inconnu}} {{valeur:x</p>',
		] as $html => $expected) {
			$this->assertEquals($expected, new PlaceholderUi()->replace($html, $eLesson), $html);
		}

		$forged = '<p>'.PlaceholderLib::TOKEN_OPEN.'7'.PlaceholderLib::TOKEN_CLOSE.' {{valeur:x}}</p>';
		$this->assertEquals($forged, new PlaceholderUi()->replace($forged, $eLesson), 'un jeton écrit dans le texte le laisse tel qu\'écrit');

		$this->assertEquals('<p>{{valeur:x}}</p>', new PlaceholderUi()->replace('<p>{{valeur:x}}</p>', new Lesson(['placeholdersAccepted' => ['reseau']])), 'un nom qui ne vaut pas dans la formation reste tel qu\'écrit');
		$this->assertEquals('<p>{{valeur:x}}</p>', new PlaceholderUi()->replace('<p>{{valeur:x}}</p>', new Lesson(['placeholdersAccepted' => []])), 'une formation où aucun nom ne vaut garde son texte');

	}

	/**
	 * Le contrôle et le rendu lisent le texte avec les mêmes motifs : tout texte que le moteur accepte
	 * se rend sans accolades, dans chaque formation où le décor déclare un nom. Les noms rendus sont
	 * ceux que `LessonLib::fillContent()` pose.
	 */
	public function testParity(): void {

		foreach([
			[$this->getTeam(), ['valeur'], ['<p>Un {{valeur:x|y}} et {{ valeur : a|b {{valeur:c|d}}}}.</p>', '<p>{{valeur:x}}</p><p><b>{{valeur:z|gras}}</b></p>']],
			[$this->getNetwork(), ['reseau'], ['<p>A</p><p>{{reseau:nord}}</p>', '<p>{{reseau}}</p><p>B</p>', '<p> {{reseau|neutre}} </p>']],
		] as [$eCourse, $placeholders, $texts]) {

			$eLesson = new Lesson(['course' => $eCourse]);

			LessonLib::fillContent($eLesson, new Enrollment(), new \Collection());

			$this->assertEquals($placeholders, $eLesson['placeholdersAccepted'], 'les noms rendus');

			foreach($texts as $text) {

				$this->assertEquals(NULL, PlaceholderLib::getRefusal($text, FALSE, $eCourse), 'accepté : '.$text);

				$html = new PlaceholderUi()->replace($text, $eLesson);

				$this->assertFalse(str_contains($html, '{') or str_contains($html, '}'), 'rendu sans accolades : '.$html);

			}

		}

	}

	/**
	 * Le message de chaque refus du moteur se rend, la balise échappée : `Lime.Alert` l'insère en HTML.
	 */
	public function testMessages(): void {

		foreach(['attribute', 'unknown', 'excluded', 'broken', 'character', 'outside'] as $reason) {
			$this->assertTrue(is_string(AlertUi::getError('Placeholder::'.$reason, ['placeholder' => '{{x}}'])), 'le message de '.$reason.' se rend');
		}

		$message = AlertUi::getError('Placeholder::unknown', ['placeholder' => '{{<b>x</b>}}']);

		$this->assertEquals([TRUE, FALSE], [str_contains($message, encode('{{<b>x</b>}}')), str_contains($message, '<b>')], 'la balise entre échappée dans le message');

	}

	private function observe(array $packages): void {

		$observers = $this->observersInitial;
		$observers['lib']['learning']['getPlaceholders'] = $packages;
		$observers['ui']['learning']['getPlaceholderRenderers'] = $packages;

		\Package::setObservers($observers);

	}

	private function getTeam(): Course {
		return new Course(['community' => new \structure\Structure(), 'type' => Course::ONLINE]);
	}

	private function getNetwork(int $community = \placeholderFixture\LearningObserverLib::NETWORK): Course {
		return new Course(['community' => new \structure\Structure(['id' => $community]), 'type' => Course::ONLINE]);
	}

}
?>
