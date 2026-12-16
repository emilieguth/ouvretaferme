<?php
namespace main;

require_once __DIR__.'/../../learning/test/LearningTutorialFixture.t.php';

/**
 * La balise `{{colonnes:<clé>}}` (lot G63d3) : les listes que les packages déclarent
 * (`CsvLib::getDataLists()`, `CsvUi::getDataLists()`), le contrôle de la balise dans la formation
 * d'aide, son rendu en tableau à la place du paragraphe, et l'écriture d'un bloc par la route de
 * l'écran, dans un texte, un onglet et un pli.
 *
 * L'aide est un tutoriel du réseau G7 du décor commun, que `LearningTutorialFixtureTest` pose à la place
 * de celui de production, et qui reçoit `help` par `build()` dans la transaction du test. Les cas sans
 * application comptable la retirent de `\Lime::getApps()` le temps du cas, comme la version publique.
 *
 * Un tutoriel hors de l'aide ne refuse le nom que si une autre balise lui est ouverte : celles du package
 * training, que la copie publique du dépôt n'a pas. Sans lui, ce tutoriel garde le texte tel qu'écrit, comme
 * un réseau hors des tutoriels.
 *
 * Lancement : dev/test package=main file=PlaceholderColumns
 */
class PlaceholderColumnsTest extends \learning\LearningTutorialFixtureTest {

	const OWNER = \learning\BlockOwnerLib::LESSON;

	const KEYS = [
		'amap-adherents', 'amap-export-adherents', 'amap-export-adhesions', 'amap-export-formulaire',
		'clients', 'export-precomptable', 'immobilisations', 'prix', 'produits', 'produits-autres',
		'series', 'tiers',
	];

	/**
	 * Les douze listes, déclarées par la Lib et par l'Ui sous les mêmes clés, chacune rendue en rangées
	 * de quatre colonnes ou en titres. Une clé déclarée deux fois lève.
	 */
	public function testDataLists(): void {

		if($this->assertAccountingApp() === FALSE) {
			return;
		}

		$dataLists = CsvLib::getDataLists();
		$dataListsUi = CsvUi::getDataLists();

		$keys = array_keys($dataLists);
		sort($keys);

		$this->assertEquals(self::KEYS, $keys, 'les clés de la Lib');

		$keysUi = array_keys($dataListsUi);
		sort($keysUi);

		$this->assertEquals(self::KEYS, $keysUi, 'les clés de l\'Ui');

		foreach($dataLists as $key => $arguments) {

			$rows = $dataListsUi[$key]['list'](...$arguments);

			$this->assertTrue($rows !== [], $key.' rend des rangées');
			$this->assertTrue(array_all($rows, fn($row): bool => is_string($row) or count($row) === 4), $key.' rend des rangées de quatre colonnes ou des titres');
			$this->assertTrue(is_string($dataListsUi[$key]['label']) and $dataListsUi[$key]['label'] !== '', $key.' a un libellé');

		}

		// Les trois clés de l'export AMAP passent par la même méthode de rendu : seule leur donnée les
		// distingue, et chacune doit porter la partie que l'aide montre sous le même titre.
		$parts = \amap\CsvLib::getExportCustomersParts();

		$this->assertEquals([$parts['customers']], $dataLists['amap-export-adherents'], 'l\'export des adhérents porte leurs colonnes');
		$this->assertEquals([$parts['membership']], $dataLists['amap-export-adhesions'], 'l\'adhésion porte les colonnes de la cotisation');
		$this->assertEquals([$parts['form']], $dataLists['amap-export-formulaire'], 'le formulaire porte ses colonnes');
		$this->assertTrue($parts['membership'] !== $parts['form'], 'l\'adhésion et le formulaire ne portent pas les mêmes colonnes');

		$observersInitial = \Package::getObservers();

		try {

			$observers = $observersInitial;
			$observers['lib']['main']['getDataLists'] = ['product', 'product'];

			\Package::setObservers($observers);

			CsvLib::getDataLists();
			$this->assertFail('une clé déclarée deux fois lève');

		} catch(\Exception $e) {
			$this->assertEquals('Data list produits is declared twice', $e->getMessage(), 'une clé déclarée deux fois lève, en la nommant');
		} finally {
			\Package::setObservers($observersInitial);
		}

	}

	/**
	 * Le contrôle : dans l'aide, une clé connue seule dans son paragraphe passe, et tout le reste est
	 * refusé sous `main\Placeholder::columns`. Un autre tutoriel refuse le nom, hors de sa borne, et un
	 * réseau hors des tutoriels garde le texte tel qu'écrit.
	 */
	public function testCheck(): void {

		if($this->assertAccountingApp() === FALSE) {
			return;
		}

		$eCourseHelp = $this->getHelp();

		$this->assertTrue(in_array('colonnes', array_keys(\learning\PlaceholderLib::getByCourse($eCourseHelp)), TRUE), 'colonnes vaut dans l\'aide');

		foreach(self::KEYS as $key) {
			$this->assertEquals(NULL, \learning\PlaceholderLib::getRefusal('<p>Avant.</p><p>{{colonnes:'.$key.'}}</p>', FALSE, $eCourseHelp), 'accepté : '.$key);
		}

		$this->assertEquals(NULL, \learning\PlaceholderLib::getRefusal('<p style="text-align: center;"> {{ colonnes:produits}} </p>', FALSE, $eCourseHelp), 'accepté, avec des espaces autour du nom et un alignement');

		foreach([
			'clé inconnue' => '<p>{{colonnes:ventes}}</p>',
			'sans clé' => '<p>{{colonnes}}</p>',
			'clé vide' => '<p>{{colonnes:}}</p>',
			'clé entourée d\'espaces' => '<p>{{colonnes: produits }}</p>',
			'dans une phrase' => '<p>Les colonnes {{colonnes:produits}}.</p>',
			'suivie d\'un texte' => '<p>{{colonnes:produits}} suite</p>',
			'avec une forme neutre' => '<p>{{colonnes:produits|les colonnes}}</p>',
			'dans une liste' => '<ul><li>{{colonnes:produits}}</li></ul>',
		] as $case => $text) {
			$this->assertEquals('main\Placeholder::columns', \learning\PlaceholderLib::getRefusal($text, FALSE, $eCourseHelp)[0] ?? NULL, 'refusé, '.$case);
		}

		$this->assertEquals(['main\Placeholder::columns', '{{colonnes:produits}}'], \learning\PlaceholderLib::getRefusal('Les {{colonnes:produits}}', TRUE, $eCourseHelp), 'refusé dans un titre, avec la balise');
		$this->assertEquals('main\Placeholder::columns', \learning\PlaceholderLib::getRefusal('<p>{{colonnes:produits}}</p>', TRUE, $eCourseHelp)[0] ?? NULL, 'refusé dans un titre, même écrit comme un paragraphe : le titre s\'encode et ne se rend pas');

		if(\Package::exists('training')) {
			$this->assertEquals(['learning\Placeholder::excluded', '{{colonnes:produits}}'], \learning\PlaceholderLib::getRefusal('<p>{{colonnes:produits}}</p>', FALSE, $this->getTutorial()), 'un autre tutoriel refuse le nom');
		} else {
			$this->assertEquals(NULL, \learning\PlaceholderLib::getRefusal('<p>{{colonnes:produits}}</p>', FALSE, $this->getTutorial()), 'sans le package training, un autre tutoriel garde le texte');
		}
		$this->assertEquals(NULL, \learning\PlaceholderLib::getRefusal('<p>{{colonnes:produits}}</p>', FALSE, $this->getNetwork()), 'un réseau hors des tutoriels garde le texte');

		$this->assertTrue(is_string(AlertUi::getError('Placeholder::columns', ['placeholder' => '{{colonnes:x}}'])), 'le message du refus se rend');

		$message = AlertUi::getError('Placeholder::columns', ['placeholder' => '{{<b>x</b>}}']);
		$this->assertEquals([TRUE, FALSE], [str_contains($message, encode('{{<b>x</b>}}')), str_contains($message, '<b>')], 'la balise entre échappée dans le message');

	}

	/**
	 * L'éditeur de l'aide propose les douze clés, chacune avec son libellé, et celui d'un autre tutoriel
	 * aucune.
	 */
	public function testProposals(): void {

		if($this->assertAccountingApp() === FALSE) {
			return;
		}

		$proposals = array_values(array_filter(\learning\PlaceholderLib::getProposals($this->getHelp()), fn(array $proposal): bool => $proposal['name'] === 'colonnes'));
		$arguments = array_column($proposals, 'argument');
		sort($arguments);

		$this->assertEquals(self::KEYS, $arguments, 'l\'aide propose les douze clés');

		$placeholders = new \learning\LessonUi()->getPlaceholders($proposals);

		$this->assertEquals(array_fill(0, 12, ['table', NULL, '']), array_map(fn(array $placeholder): array => [$placeholder['icon'], $placeholder['neutral'], $placeholder['after']], $placeholders), 'chaque entrée s\'insère sans forme neutre');
		$this->assertEquals('{{colonnes:'.$proposals[0]['argument'].'}}', $placeholders[0]['before'], 'l\'entrée insère la balise complète');

		$this->assertEquals([], array_filter(\learning\PlaceholderLib::getProposals($this->getTutorial()), fn(array $proposal): bool => $proposal['name'] === 'colonnes'), 'un autre tutoriel n\'en propose aucune');

	}

	/**
	 * Le rendu remplace le paragraphe par le tableau de la liste, dans un texte comme dans l'enveloppe du
	 * texte d'un onglet ou d'un pli, sans laisser d'accolades. Une balise que le contrôle aurait refusée
	 * reste telle qu'écrite.
	 */
	public function testRender(): void {

		if($this->assertAccountingApp() === FALSE) {
			return;
		}

		$eLesson = $this->fillLesson($this->getHelp());

		$this->assertEquals(self::KEYS, $this->sortedKeys($eLesson['dataLists']), 'les arguments des douze listes sont préparés');

		$table = CsvUi::getDataList(\product\CsvUi::getImportProductsDataList(new \structure\Structure(), \product\CsvLib::getProductProfiles()));

		foreach([
			'<p>Avant.</p><p>{{colonnes:produits}}</p><p>Après.</p>' => '<p>Avant.</p>'.$table.'<p>Après.</p>',
			'<main><p style="text-align: center;">{{colonnes:produits}}</p></main>' => '<main>'.$table.'</main>',
			'<p>Les {{colonnes:produits}}.</p>' => '<p>Les {{colonnes:produits}}.</p>',
			'<p>{{colonnes:produits|neutre}}</p>' => '<p>{{colonnes:produits|neutre}}</p>',
			'<p>{{colonnes:ventes}}</p>' => '<p>{{colonnes:ventes}}</p>',
		] as $html => $expected) {
			$this->assertEquals($expected, new \learning\PlaceholderUi()->replace($html, $eLesson), $html);
		}

		foreach(self::KEYS as $key) {

			$html = new \learning\PlaceholderUi()->replace('<p>{{colonnes:'.$key.'}}</p>', $eLesson);

			$this->assertEquals(CsvUi::getDataList(CsvUi::getDataLists()[$key]['list'](...$eLesson['dataLists'][$key])), $html, $key.' devient le tableau de sa liste');
			$this->assertFalse(str_contains($html, '{{'), $key.' ne laisse pas d\'accolades');

		}

		$this->assertEquals([], $this->fillLesson($this->getTutorial())['dataLists'], 'ailleurs que dans l\'aide, rien n\'est préparé');

	}

	/**
	 * Sans application comptable, comme dans la version publique : aucune liste n'est déclarée, toute
	 * clé est refusée à l'écriture, et une leçon déjà écrite garde la balise telle qu'écrite.
	 */
	public function testWithoutAccountingApp(): void {

		$apps = \Lime::getApps();

		\Lime::setApps(array_values(array_diff($apps, ['accounting'])));

		try {

			$this->assertEquals([[], []], [CsvLib::getDataLists(), CsvUi::getDataLists()], 'aucune liste n\'est déclarée');

			$eCourseHelp = $this->getHelp();

			$this->assertEquals(['main\Placeholder::columns', '{{colonnes:produits}}'], \learning\PlaceholderLib::getRefusal('<p>{{colonnes:produits}}</p>', FALSE, $eCourseHelp), 'une clé est refusée à l\'écriture');
			$this->assertEquals([], array_filter(\learning\PlaceholderLib::getProposals($eCourseHelp), fn(array $proposal): bool => $proposal['name'] === 'colonnes'), 'l\'éditeur n\'en propose aucune');

			$eLesson = $this->fillLesson($eCourseHelp);

			$this->assertEquals([], $eLesson['dataLists'], 'rien n\'est préparé');
			$this->assertEquals('<p>{{colonnes:produits}}</p>', new \learning\PlaceholderUi()->replace('<p>{{colonnes:produits}}</p>', $eLesson), 'une leçon déjà écrite garde la balise telle qu\'écrite');

		} finally {
			\Lime::setApps($apps);
		}

	}

	/**
	 * L'écriture d'un bloc par la route de l'écran : dans l'aide, la balise juste s'écrit dans un texte,
	 * un onglet et un pli, une fausse est refusée sous sa raison, et le titre d'une étape la refuse.
	 * Un autre tutoriel refuse le nom, un réseau hors des tutoriels l'écrit telle quelle.
	 */
	public function testWrite(): void {

		if(
			$this->assertAccountingApp() === FALSE or
			$this->assertFixtures() === FALSE
		) {
			return;
		}

		$this->actAs($this->eUserAdmin);

		$eLessonHelp = $this->createLessonIn($this->eStructureTutorial, help: TRUE);

		foreach([
			'texte' => fn(string $text) => ['type' => \block\BlockTypeLib::TEXT, 'content' => $text],
			'onglets' => fn(string $text) => ['type' => \block\BlockTypeLib::TABS, 'title' => 'Les produits', 'content' => $text],
			'pli' => fn(string $text) => ['type' => \block\BlockTypeLib::ACCORDION, 'title' => 'Les produits', 'content' => $text],
		] as $type => $post) {

			$this->assertEquals([\FailAction::class, 'Placeholder::columns'], $this->executePage('block/block:doCreate', $this->post($eLessonHelp, $post('<p>Les colonnes {{colonnes:produits}}.</p>'))), $type.', refusé dans une phrase');
			$this->assertEquals([\FailAction::class, 'Placeholder::columns'], $this->executePage('block/block:doCreate', $this->post($eLessonHelp, $post('<p>{{colonnes:ventes}}</p>'))), $type.', refusé sur une clé inconnue');
			$this->assertEquals([], $this->readContents($eLessonHelp), $type.', rien n\'est écrit');

			$this->assertEquals([\ViewAction::class, NULL], $this->executePage('block/block:doCreate', $this->post($eLessonHelp, $post('<p>{{colonnes:produits}}</p>'))), $type.', une balise juste s\'écrit');
			$this->assertTrue(str_contains(implode('', $this->readContents($eLessonHelp)), '{{colonnes:produits}}'), $type.', relue en base telle qu\'écrite');

			\block\BlockLib::deleteByOwnerAndReference(self::OWNER, $eLessonHelp['id']);

		}

		$this->assertEquals([\FailAction::class, 'Placeholder::columns'], $this->executePage('block/block:doCreate', $this->post($eLessonHelp, ['type' => \block\BlockTypeLib::STEPS, 'variant' => \block\BlockTypeLib::NUMBERS, 'title' => 'Les {{colonnes:produits}}', 'content' => '<p>Le détail.</p>'])), 'refusé dans le titre d\'une étape');

		$eLessonTutorial = $this->createLessonIn($this->eStructureTutorial, help: FALSE);

		if(\Package::exists('training')) {
			$this->assertEquals([\FailAction::class, 'Placeholder::excluded'], $this->executePage('block/block:doCreate', $this->post($eLessonTutorial, ['type' => \block\BlockTypeLib::TEXT, 'content' => '<p>{{colonnes:produits}}</p>'])), 'un autre tutoriel refuse le nom');
		} else {
			$this->assertEquals([\ViewAction::class, NULL], $this->executePage('block/block:doCreate', $this->post($eLessonTutorial, ['type' => \block\BlockTypeLib::TEXT, 'content' => '<p>{{colonnes:produits}}</p>'])), 'sans le package training, un autre tutoriel écrit la balise telle quelle');
		}

		$eLessonNetwork = $this->createLessonIn($this->getCommunity(self::COMMUNITY_EDUCATION), help: FALSE);

		$this->assertEquals([\ViewAction::class, NULL], $this->executePage('block/block:doCreate', $this->post($eLessonNetwork, ['type' => \block\BlockTypeLib::TEXT, 'content' => '<p>{{colonnes:produits}}</p>'])), 'un réseau hors des tutoriels écrit la balise telle quelle');

	}

	private function assertAccountingApp(): bool {
		return $this->assertDecorPresent(\structure\StructureSetting::hasAccountingApp(), 'l\'application comptable, qui déclare les listes fermées');
	}

	private function getHelp(): \learning\Course {
		return new \learning\Course(['community' => new \structure\Structure(['id' => self::COMMUNITY_TUTORIAL]), 'type' => \learning\Course::ONLINE, 'help' => TRUE]);
	}

	private function getTutorial(): \learning\Course {
		return new \learning\Course(['community' => new \structure\Structure(['id' => self::COMMUNITY_TUTORIAL]), 'type' => \learning\Course::ONLINE, 'help' => FALSE]);
	}

	private function getNetwork(): \learning\Course {
		return new \learning\Course(['community' => new \structure\Structure(['id' => self::COMMUNITY_EDUCATION]), 'type' => \learning\Course::ONLINE, 'help' => FALSE]);
	}

	private function fillLesson(\learning\Course $eCourse): \learning\Lesson {

		$eLesson = new \learning\Lesson(['course' => $eCourse]);

		\learning\LessonLib::fillContent($eLesson, new \learning\Enrollment(), new \Collection());

		return $eLesson;

	}

	private function sortedKeys(array $values): array {

		$keys = array_keys($values);
		sort($keys);

		return $keys;

	}

	private function createLessonIn(\structure\Structure $eStructureCommunity, bool $help): \learning\Lesson {

		$eCourse = $this->createCourse($eStructureCommunity, \learning\Course::DRAFT, \learning\Course::PRIVATE, type: \learning\Course::ONLINE);

		if($help) {

			$fw = new \FailWatch();

			$eCourse->build(['help'], ['help' => TRUE]);

			$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('aide refusée : '.json_encode($fw->get())));

			\learning\CourseLib::update($eCourse, ['help']);

		}

		return $this->getLesson($this->createLesson($this->createChapter($eCourse, 'Module'), 'Leçon de colonnes', 10)['id']);

	}

	private function post(\learning\Lesson $eLesson, array $values): array {

		return [
			'owner' => self::OWNER,
			'reference' => (string)$eLesson['id'],
			'draft' => '1',
		] + $values;

	}

	/**
	 * Les textes des blocs d'une leçon, relus en base : un onglet et un pli portent le leur sur leur
	 * premier enfant.
	 */
	private function readContents(\learning\Lesson $eLesson): array {

		return \block\Block::model()
			->select(['content'])
			->whereOwner(self::OWNER)
			->whereReference($eLesson['id'])
			->whereContent('!=', NULL)
			->sort('id')
			->getColumn('content');

	}

}
?>
