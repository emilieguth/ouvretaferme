<?php
namespace block;

require_once __DIR__.'/../../../main/learning/test/LearningFixture.t.php';

/**
 * Ce que l'éditeur rend pour ajouter un bloc quand l'usage en accepte plusieurs types : un « + » qui
 * ouvre la liste des types, la même que celle du « / », rendue une fois dans la page. Un bloc composé
 * se lit avec ses enfants, chacun avec son propre formulaire, et le « + » d'une étape ajoute une étape
 * sans rien demander.
 *
 * Lancement : dev/test package=block file=BlockInsert
 */
class BlockInsertTest extends \learning\LearningFixtureTest {

	const OWNER = \learning\BlockOwnerLib::LESSON;

	public function testInsert(): void {

		$h = new BlockUi()->getInsert(BlockLib::getChoices([BlockTypeLib::TEXT]));

		$this->assertTrue(str_contains($h, 'data-block-insert data-type="'.BlockTypeLib::TEXT.'"'), 'un seul type : le « + » l\'ajoute sans rien demander');
		$this->assertTrue(str_contains($h, 'data-dropdown') === FALSE, 'sans liste');

		$h = new BlockUi()->getInsert(BlockLib::getChoices([BlockTypeLib::TEXT, BlockTypeLib::CALLOUT]));

		$this->assertTrue(str_contains($h, 'data-dropdown'), 'plusieurs types : le « + » ouvre une liste');
		$this->assertTrue(str_contains($h, 'data-block-insert-menu'), 'que le script remplit depuis la liste de la page');
		$this->assertTrue(str_contains($h, 'block-insert-list'), 'où le script retrouve les choix du menu');

		foreach([[BlockTypeLib::TEXT], [BlockTypeLib::TEXT, BlockTypeLib::CALLOUT]] as $types) {
			$h = new BlockUi()->getInsert(BlockLib::getChoices($types));

			$this->assertEquals(1, preg_match('/^<div class="block-insert" data-block-choices="[^"]*"><a /', $h), count($types).' type(s) : le « + » est le lien posé en tête de `.block-insert`, où le script retrouve celui du bloc né, après les entrées qu\'il admet');
		}

	}

	/**
	 * Un bloc à écrire poste son type, et c'est aussi là que le script le lit : choisir au menu d'un
	 * « + » un autre type que celui du bloc ouvert sous lui fait naître ce bloc et pose le bloc choisi
	 * après lui, le même type y remet seulement le curseur (`BlockEditor.insert()`). Un enfant à écrire
	 * porte le type de l'enfant, celui que demande le « + » de son parent.
	 */
	public function testNewCarriesType(): void {

		foreach(BlockLib::getNew(self::OWNER, 123, \learning\BlockOwnerLib::getTypes(self::OWNER)) as $eBlockNew) {

			$h = new BlockUi()->getNew($eBlockNew);

			$this->assertEquals(1, preg_match_all('/<input[^>]* name="type" type="hidden" value="([a-z-]+)"\/>/', $h, $matches), $eBlockNew['type'].' sous '.($eBlockNew['parentType'] ?? 'aucun parent').' : un seul champ `type`');
			$this->assertEquals([$eBlockNew['type']], $matches[1], 'qui porte le type du bloc à écrire');

		}

	}

	public function testMenuAndTemplates(): void {

		$cBlockNew = BlockLib::getNew(self::OWNER, 123, \learning\BlockOwnerLib::getTypes(self::OWNER));

		$types = \learning\BlockOwnerLib::getTypes(self::OWNER);

		$this->assertEquals($types, array_values(array_slice($cBlockNew->getColumn('type'), 0, count($types))), 'un bloc à écrire par type de l\'usage, en tête');

		// Puis, sous chaque parent, son enfant à liste fixe, ou un bloc à écrire par contenu que son corps
		// admet (la Section, sa Sous-section, l'Encadré, le volet, l'onglet et le type que l'usage pose une
		// fois par objet), chacun à la forme qu'il a dans ce corps.
		$parents = array_values(array_unique(array_filter($cBlockNew->getColumn('parentType'))));
		sort($parents);
		$expected = [BlockTypeLib::STEPS, BlockTypeLib::ANSWERS, BlockTypeLib::ACCORDION, BlockTypeLib::TABS, BlockTypeLib::FIGURE, BlockTypeLib::SECTION, BlockTypeLib::SUBSECTION, BlockTypeLib::CALLOUT, BlockTypeLib::PANEL, ...\learning\BlockOwnerLib::getTypesPlaced(self::OWNER)];
		sort($expected);

		$this->assertEquals($expected, $parents, 'des blocs à écrire sous chacun des parents, listes fixes et corps de conteneurs');

		$choices = BlockLib::getChoices(\learning\BlockOwnerLib::getTypes(self::OWNER));
		$h = new BlockUi()->getMenu($choices);

		$this->assertTrue(str_starts_with($h, '<template data-block-menu>'), 'la liste des types est rendue une fois, dans un template');
		$this->assertEquals(14, count($choices), 'un choix par type');
		$this->assertFalse(in_array(BlockTypeLib::ITEM, array_column($choices, 'type'), TRUE), 'une étape ne se choisit pas au premier niveau');

		// L'encadré porte ses couleurs, la vidéo ses dispositions, les étapes leur repère et la réponse sa marque, qui se choisissent dans la barre du bloc à écrire ;
		// un type sans variante ou à la forme fixée au « + » n'en propose pas.
		$variantTypes = [];

		foreach($cBlockNew as $eBlockNew) {

			$choosable = ($eBlockNew['variants'] !== [] and $eBlockNew['variantFixed'] === FALSE);

			if($choosable) {
				$variantTypes[$eBlockNew['type']] = count($eBlockNew['variants']);
			}

			$this->assertEquals($choosable, str_contains(new BlockUi()->getNew($eBlockNew), 'data-block-variant='), $eBlockNew['type'].' sous '.($eBlockNew['parentType'] ?? 'aucun parent').' : un menu de variantes selon son type');

		}

		ksort($variantTypes);

		$this->assertEquals([
			BlockTypeLib::ANSWER => 2,
			BlockTypeLib::CALLOUT => 4,
			BlockTypeLib::PANEL => 4,
			BlockTypeLib::SECTION => 6,
			BlockTypeLib::STEPS => 3,
			BlockTypeLib::VIDEO => 4,
		], $variantTypes, 'les deux variantes d\'une réponse, les quatre couleurs de l\'encadré, les quatre sortes d\'un volet, les six fonds d\'une section, les trois repères des étapes et les quatre dispositions de la vidéo, partout où leur type se pose');

	}

	public function testComposite(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->actAs($this->eUserAdmin);

		$eCourse = $this->createCourse($this->getCommunity(self::COMMUNITY_EDUCATION), \learning\Course::DRAFT, \learning\Course::PRIVATE);
		$eLesson = $this->createLesson($this->createChapter($eCourse, 'Module'), 'Leçon composée', 10);

		$eBlockSteps = new Block(['owner' => self::OWNER, 'reference' => $eLesson['id'], 'type' => BlockTypeLib::STEPS, 'variant' => BlockTypeLib::NUMBERS, 'title' => 'Gratter', 'content' => '<main><p>Un mètre.</p></main>']);
		BlockLib::create($eBlockSteps);

		$cBlock = BlockLib::getByOwnerAndReference(self::OWNER, $eLesson['id']);

		foreach($cBlock as $eBlock) {
			BlockLib::fillEditor($eBlock, \learning\BlockOwnerLib::getTypes(self::OWNER));
		}

		$h = new BlockUi()->getList($cBlock);

		$eBlockS1 = $cBlock->first()['cBlock']->first();

		$this->assertTrue(str_contains($h, 'data-block="'.$eBlockSteps['id'].'" data-block-composite'), 'le parent se désigne comme composé');
		$this->assertTrue(str_contains($h, 'id="block-'.$eBlockS1['id'].'"'), 'l\'étape a son enveloppe');
		$this->assertTrue(str_contains($h, 'id="editor-block-'.$eBlockS1['id'].'"'), 'et son formulaire');
		// Une liste d'étapes enregistrée s'allonge depuis le plan (`BlockUi::getPlanMenu()`), pas par un « + » dans la liste.
		$this->assertFalse(str_contains($h, 'data-block-child="'.BlockTypeLib::STEPS.'"'), 'elle n\'a pas de « + » au bout des étapes');
		$this->assertTrue(str_contains(new BlockUi()->getPlan($cBlock, self::OWNER, $eLesson['id']), 'data-block-insert-at="'.BlockTypeLib::ITEM.'"'), 'son plan ajoute une étape');

		// L'écran d'une leçon qui a déjà des blocs, préparé par sa page : la liste des types du « + » et
		// du « / » y est rendue comme sur une leçon vide.
		$data = $this->executeView('formation/lecon/'.$eLesson['id'].'/edition', []);
		$edition = new \learning\LessonUi()->getEdition($data->eLesson);

		$this->assertTrue(str_contains($edition, '<template data-block-menu>'), 'la liste des types est rendue sur une leçon qui a des blocs');

		$read = new BlockUi()->render(BlockLib::getReadable(self::OWNER, $eLesson['id']));

		$this->assertTrue(str_contains($read, 'Gratter'), 'la lecture rend l\'étape');
		$this->assertTrue(str_contains($read, 'data-block') === FALSE, 'sans rien de l\'éditeur');

	}

	/**
	 * Plusieurs chiffres clés se lisent sous un seul parent, en lecture comme dans l'éditeur. La lecture
	 * ne pose rien de l'éditeur.
	 */
	public function testFigures(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->actAs($this->eUserAdmin);

		$eCourse = $this->createCourse($this->getCommunity(self::COMMUNITY_EDUCATION), \learning\Course::DRAFT, \learning\Course::PRIVATE);
		$eLesson = $this->createLesson($this->createChapter($eCourse, 'Module'), 'Leçon chiffrée', 10);

		$eBlockFigure = new Block(['owner' => self::OWNER, 'reference' => $eLesson['id'], 'type' => BlockTypeLib::FIGURE, 'title' => '80 %', 'content' => '<main><p>de levée</p></main>']);
		BlockLib::create($eBlockFigure);

		$eBlockFirst = BlockLib::getByOwnerAndReference(self::OWNER, $eLesson['id'])->first()['cBlock']->first();

		$eBlockSecond = new Block(['owner' => self::OWNER, 'reference' => $eLesson['id'], 'parent' => $eBlockFigure, 'type' => BlockTypeLib::ITEM, 'title' => '12 jours', 'content' => NULL, 'eBlockAfter' => $eBlockFirst]);
		BlockLib::create($eBlockSecond);

		$cBlockReadable = BlockLib::getReadable(self::OWNER, $eLesson['id']);

		$this->assertEquals(1, $cBlockReadable->count(), 'un seul parent');
		$this->assertEquals(['80 %', '12 jours'], array_values($cBlockReadable->first()['cBlock']->getColumn('title')), 'qui porte les deux chiffres');

		$read = new BlockUi()->render($cBlockReadable);

		$this->assertTrue(str_contains($read, '>12 jours<'), 'le second chiffre se lit');
		$this->assertTrue(str_contains($read, 'data-block') === FALSE, 'sans rien de l\'éditeur');

		$cBlock = BlockLib::getByOwnerAndReference(self::OWNER, $eLesson['id']);

		foreach($cBlock as $eBlock) {
			BlockLib::fillEditor($eBlock, \learning\BlockOwnerLib::getTypes(self::OWNER));
		}

		$h = new BlockUi()->getList($cBlock);

		$this->assertTrue(str_contains($h, 'id="block-'.$eBlockSecond['id'].'"'), 'le second chiffre a son enveloppe');
		$this->assertTrue(str_contains($h, 'id="editor-block-'.$eBlockSecond['id'].'"'), 'et son formulaire');
		$this->assertTrue(str_contains($h, 'data-block-child="'.BlockTypeLib::FIGURE.'"'), 'le « + » d\'un chiffre est au bout de la rangée');

	}

	/**
	 * Un parent qui naît a déjà le « + » de ses enfants au bout du premier : on ajoute une deuxième
	 * étape, une deuxième réponse ou un deuxième chiffre sans enregistrer d'abord. Un Accordéon et des
	 * Onglets n'en ont pas : leur volet suivant s'ajoute depuis le plan, une fois enregistrés. Le script
	 * enregistre le parent avec son premier enfant, puis rejoue le geste sur le « + » du parent rendu
	 * (`BlockEditor.insertInNew()`).
	 */
	public function testNewParentHasInsert(): void {

		$cBlockNew = BlockLib::getNew(self::OWNER, 123, \learning\BlockOwnerLib::getTypes(self::OWNER));

		foreach([BlockTypeLib::STEPS, BlockTypeLib::ANSWERS, BlockTypeLib::FIGURE] as $type) {

			$h = new BlockUi()->getNew($cBlockNew[$type]);

			// Un « + » par type d'enfant : les étapes ajoutent une étape ou une sous-étape.
			$children = count(BlockTypeLib::getChildren($type));

			$this->assertEquals($children, substr_count($h, 'data-block-child="'.$type.'"'), $type.' : un « + » par type d\'enfant dès la création');
			$this->assertEquals($children, substr_count($h, 'data-block-child='), $type.' : aucun autre « + » d\'enfant');

		}

		$h = new BlockUi()->getNew($cBlockNew[BlockTypeLib::ANSWERS]);

		$this->assertTrue(str_contains($h, 'data-block-insert data-type="'.BlockTypeLib::ANSWER.'"'), 'le « + » des réponses ajoute une réponse : '.$h);

	}

}
?>
