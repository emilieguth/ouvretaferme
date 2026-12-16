<?php
namespace learning;

require_once __DIR__.'/../../../base/block/test/BlockDecor.t.php';

/**
 * Le sommaire d'une leçon (`BlockTypeLib::SUMMARY`) et sa vidéo à venir (`BlockTypeLib::VIDEO_SOON`) :
 * une pose par leçon, au premier niveau seulement, jamais copié, jamais dans une Section, ni par
 * `move()` ni par l'arbre ; la vidéo à venir dans le seul sommaire ; le sommaire retiré avec ses
 * blocs ; la liste des sections qui le suivent, calculée à la lecture (`LessonLib::fillReader()`).
 *
 * Lancement : dev/test package=learning file=LessonSummary
 */
class LessonSummaryTest extends \block\BlockDecorTest {

	/**
	 * Un bloc construit comme la page le construit : `build()` sur le type et ce qu'il écrit, à sa place.
	 * Rend les refus.
	 */
	private function buildBlock(Lesson $eLesson, string $type, array $input = [], \block\Block $eBlockParent = new \block\Block()): array {

		$fw = new \FailWatch();

		$eBlock = new \block\Block([
			'owner' => self::OWNER,
			'reference' => $eLesson['id'],
			'eOwner' => BlockOwnerLib::getOwner(self::OWNER, $eLesson['id']),
			'parent' => $eBlockParent->empty() ? $eBlockParent : \block\BlockLib::getById($eBlockParent['id']),
		]);

		$eBlock->build(\block\BlockLib::getPropertiesCreateByType($eBlock, $type), ['type' => $type] + $input);

		if($fw->get() === []) {
			\block\BlockLib::create($eBlock);
		}

		return [$eBlock, array_map(fn(array $fail) => $fail[1], $fw->get())];

	}

	private function getTypes(\block\Block $eBlock): array {
		return array_values(\block\BlockLib::getWithChildren($eBlock['id'])['cBlock']->getColumn('type'));
	}

	public function testPlacedOnce(): void {

		$eLesson = $this->createLesson();

		$this->assertFalse(in_array(BlockTypeLib::SUMMARY, BlockOwnerLib::getTypesByOwner(self::OWNER, $eLesson), TRUE), 'le sommaire n\'est pas proposé au « + »');

		[$eBlockSummary, $fails] = $this->buildBlock($eLesson, BlockTypeLib::SUMMARY);

		$this->assertEquals([], $fails, 'le sommaire se pose au premier niveau');
		$this->assertTrue($eBlockSummary->exists(), 'et s\'écrit');

		[, $fails] = $this->buildBlock($eLesson, BlockTypeLib::SUMMARY);

		$this->assertEquals(['Block::type.placed'], $fails, 'un second sommaire est refusé');
		$this->assertEquals(1, $this->countBlocks($eLesson), 'un seul sommaire en base');

		$fw = new \FailWatch();
		\block\BlockLib::duplicate($this->reload($eBlockSummary));
		$this->assertEquals(['Block::type.placed'], array_map(fn(array $fail) => $fail[1], $fw->get()), 'le sommaire ne se copie pas');
		$this->assertEquals(1, $this->countBlocks($eLesson), 'aucune copie en base');

	}

	public function testNeverInSection(): void {

		$eLesson = $this->createLesson();

		$types = BlockOwnerLib::getTypesByOwner(self::OWNER, $eLesson);

		$eBlockSection = $this->addBlock($eLesson, \block\BlockTypeLib::SECTION, 'Partie', NULL);

		[, $fails] = $this->buildBlock($eLesson, BlockTypeLib::SUMMARY, eBlockParent: $eBlockSection);
		$this->assertEquals(['Block::type.allowed'], $fails, 'pas de sommaire dans une Section');

		[$eBlockSummary] = $this->buildBlock($eLesson, BlockTypeLib::SUMMARY);

		$fw = new \FailWatch();
		\block\BlockLib::move($this->reload($eBlockSummary), $eBlockSection, $types);
		$this->assertEquals(['Block::parent.place'], array_map(fn(array $fail) => $fail[1], $fw->get()), '« Déplacer vers » une Section est refusé');

		$fw = new \FailWatch();
		\block\BlockLib::updateTree(self::OWNER, $eLesson['id'], [[$eBlockSection['id'], NULL], [$eBlockSummary['id'], $eBlockSection['id']]], $types);
		$this->assertEquals(['Block::parent.place'], array_map(fn(array $fail) => $fail[1], $fw->get()), 'le plan ne le glisse pas dans une Section');

		$fw = new \FailWatch();
		\block\BlockLib::updateTree(self::OWNER, $eLesson['id'], [[$eBlockSummary['id'], NULL], [$eBlockSection['id'], NULL]], $types);
		$this->assertEquals([], array_map(fn(array $fail) => $fail[1], $fw->get()), 'le plan le range au premier niveau');
		$this->assertEquals([BlockTypeLib::SUMMARY, \block\BlockTypeLib::SECTION], array_values(\block\BlockLib::getByOwnerAndReference(self::OWNER, $eLesson['id'])->getColumn('type')), 'devant la Section');

		$eBlockText = $this->addBlock($eLesson, \block\BlockTypeLib::TEXT, NULL, '<main><p>Texte</p></main>', $eBlockSection);

		$fw = new \FailWatch();
		\block\BlockLib::move($this->reload($eBlockText), $eBlockSummary, $types);
		$this->assertEquals([], array_map(fn(array $fail) => $fail[1], $fw->get()), 'un contenu entre dans le sommaire');
		$this->assertEquals([\block\BlockTypeLib::TEXT], $this->getTypes($eBlockSummary), 'dans sa colonne');

	}

	/**
	 * Le chapô, posé, vidé, trop long : la modification du bloc comme la page la construit, sur les
	 * propriétés de son type (`propertiesUpdate`, `block.p.php`).
	 */
	public function testLead(): void {

		$eLesson = $this->createLesson();

		[$eBlockSummary, $fails] = $this->buildBlock($eLesson, BlockTypeLib::SUMMARY);

		$this->assertEquals([], $fails, 'le sommaire se pose sans chapô');
		$this->assertEquals(['lead' => NULL, 'sections' => TRUE], $this->reload($eBlockSummary)['settings'], 'et le dit dans son réglage');

		$update = function(mixed $lead) use($eBlockSummary): array {

			$fw = new \FailWatch();

			$eBlock = \block\BlockLib::getById($eBlockSummary['id']);
			$eBlock->build(BlockTypeLib::getProperties(BlockTypeLib::SUMMARY), ['settings' => ['lead' => $lead, 'sections' => '1']]);

			if($fw->get() === []) {
				\block\BlockLib::update($eBlock, BlockTypeLib::getProperties(BlockTypeLib::SUMMARY));
			}

			return array_map(fn(array $fail) => $fail[1], $fw->get());

		};

		$this->assertEquals([], $update("  Le plan de culture\n présente  les séries. "), 'un chapô se pose');
		$this->assertEquals(['lead' => 'Le plan de culture présente les séries.', 'sections' => TRUE], $this->reload($eBlockSummary)['settings'], 'sur un paragraphe, bords retirés');

		$this->assertEquals(['Block::settings.format'], $update(str_repeat('a', BlockTypeLib::SUMMARY_LEAD_LIMIT + 1)), 'un chapô trop long est refusé');
		$this->assertEquals(['Block::settings.format'], $update(['a']), 'ce qui n\'est pas du texte aussi');
		$this->assertEquals(['Block::settings.format'], $update("\xC3\x28"), 'une chaîne qui n\'est pas de l\'UTF-8 aussi, sans effacer le chapô');
		$this->assertEquals(['lead' => 'Le plan de culture présente les séries.', 'sections' => TRUE], $this->reload($eBlockSummary)['settings'], 'sans rien écrire');

		$this->assertEquals([], $update(''), 'un chapô se vide');
		$this->assertEquals(['lead' => NULL, 'sections' => TRUE], $this->reload($eBlockSummary)['settings'], 'vide, il n\'y en a plus');

	}

	/**
	 * La liste des sections, montrée ou cachée : ce que poste la case de l'éditeur, `1`, ou son champ
	 * caché, `0`, ce que poste l'API, un booléen ou rien. Le chapô reste ce qu'il est.
	 */
	public function testSections(): void {

		$eLesson = $this->createLesson();

		[$eBlockSummary] = $this->buildBlock($eLesson, BlockTypeLib::SUMMARY);

		$update = function(array $settings) use($eBlockSummary): array {

			$fw = new \FailWatch();

			$eBlock = \block\BlockLib::getById($eBlockSummary['id']);
			$eBlock->build(BlockTypeLib::getProperties(BlockTypeLib::SUMMARY), ['settings' => $settings]);

			if($fw->get() === []) {
				\block\BlockLib::update($eBlock, BlockTypeLib::getProperties(BlockTypeLib::SUMMARY));
			}

			return array_map(fn(array $fail) => $fail[1], $fw->get());

		};

		$this->assertEquals([], $update(['lead' => 'Le plan de culture.', 'sections' => '0']), 'la case décochée cache la liste');
		$this->assertEquals(['lead' => 'Le plan de culture.', 'sections' => FALSE], $this->reload($eBlockSummary)['settings'], 'le chapô reste');

		$this->assertEquals([], $update(['lead' => 'Le plan de culture.', 'sections' => '1']), 'la case cochée la montre');
		$this->assertEquals(TRUE, $this->reload($eBlockSummary)['settings']['sections'], 'montrée');

		$this->assertEquals([], $update(['lead' => NULL, 'sections' => FALSE]), 'l\'API la cache par un booléen');
		$this->assertEquals(['lead' => NULL, 'sections' => FALSE], $this->reload($eBlockSummary)['settings'], 'cachée, sans chapô');

		foreach(['oui', 2, NULL, ['1']] as $sections) {
			$this->assertEquals(['Block::settings.format'], $update(['lead' => NULL, 'sections' => $sections]), 'la valeur '.json_encode($sections).' est refusée');
		}

		$this->assertEquals(FALSE, $this->reload($eBlockSummary)['settings']['sections'], 'sans rien écrire');

		$this->assertEquals([], $update(['lead' => NULL]), 'un réglage sans la clé');
		$this->assertEquals(TRUE, $this->reload($eBlockSummary)['settings']['sections'], 'montre la liste');

	}

	public function testVideoSoon(): void {

		$eLesson = $this->createLesson();

		[$eBlockSummary] = $this->buildBlock($eLesson, BlockTypeLib::SUMMARY);

		[$eBlockVideo, $fails] = $this->buildBlock($eLesson, BlockTypeLib::VIDEO_SOON, ['title' => 'Vidéo 3.1', 'settings' => ['minutes' => '7']], $eBlockSummary);

		$this->assertEquals([], $fails, 'la vidéo à venir se pose dans le sommaire');
		$this->assertEquals(['minutes' => 7], $this->reload($eBlockVideo)['settings'], 'sa durée, en minutes');

		[$eBlockVideoEmpty, $fails] = $this->buildBlock($eLesson, BlockTypeLib::VIDEO_SOON, ['title' => 'Vidéo 3.2', 'settings' => ['minutes' => '']], $eBlockSummary);
		$this->assertEquals([], $fails, 'sans durée');
		$this->assertEquals(['minutes' => NULL], $this->reload($eBlockVideoEmpty)['settings'], 'la durée vide est l\'absence de durée');

		foreach(['0', '181', 'sept', '7.5'] as $minutes) {
			[, $fails] = $this->buildBlock($eLesson, BlockTypeLib::VIDEO_SOON, ['title' => 'Vidéo 3.3', 'settings' => ['minutes' => $minutes]], $eBlockSummary);
			$this->assertEquals(['Block::settings.format'], $fails, 'la durée '.$minutes.' est refusée');
		}

		[, $fails] = $this->buildBlock($eLesson, BlockTypeLib::VIDEO_SOON, ['title' => '', 'settings' => ['minutes' => '7']], $eBlockSummary);
		$this->assertEquals(['Block::title.missing'], $fails, 'le numéro est exigé');

		[, $fails] = $this->buildBlock($eLesson, BlockTypeLib::VIDEO_SOON, ['title' => 'Vidéo 3.1', 'settings' => ['minutes' => '7']]);
		$this->assertEquals(['Block::type.allowed'], $fails, 'pas de vidéo à venir au premier niveau');

		$eBlockSection = $this->addBlock($eLesson, \block\BlockTypeLib::SECTION, 'Partie', NULL);

		[, $fails] = $this->buildBlock($eLesson, BlockTypeLib::VIDEO_SOON, ['title' => 'Vidéo 3.1', 'settings' => ['minutes' => '7']], $eBlockSection);
		$this->assertEquals(['Block::type.allowed'], $fails, 'ni dans une Section');

	}

	/**
	 * Le « + » du sommaire propose la vidéo à venir : son bloc à écrire est préparé sous le sommaire
	 * (`BlockLib::getNew()`), le sommaire ne figurant pas parmi les types de l'objet, et son entrée entre
	 * au menu commun comme une entrée des seuls corps (`data-block-body-only`), que le « + » du premier
	 * niveau, celui d'une Section et le « / » écartent.
	 */
	public function testVideoSoonOffered(): void {

		$types = BlockOwnerLib::getTypes(self::OWNER);
		$cBlockNew = \block\BlockLib::getNew(self::OWNER, 123, $types);

		$cBlockVideoSoon = $cBlockNew->find(fn(\block\Block $eBlock) => $eBlock['type'] === BlockTypeLib::VIDEO_SOON);

		$this->assertEquals([BlockTypeLib::SUMMARY], array_values($cBlockVideoSoon->getColumn('parentType')), 'un bloc à écrire, sous le sommaire seul');
		$this->assertTrue($cBlockVideoSoon->first()['inBody'], 'à la forme d\'un bloc de corps');

		$h = new \block\BlockUi()->getEditor(new \Collection(), \block\BlockLib::getChoices($types), $cBlockNew, self::OWNER, 123);

		$this->assertEquals(1, substr_count($h, 'data-block-choice data-type="'.BlockTypeLib::VIDEO_SOON.'" data-block-body-only'), 'une entrée du menu commun, réservée aux corps');
		$this->assertEquals(1, substr_count($h, 'data-block-new="'.BlockTypeLib::VIDEO_SOON.'" data-block-parent="'.BlockTypeLib::SUMMARY.'"'), 'le gabarit que pose l\'entrée');

		$this->assertFalse(array_key_exists(BlockTypeLib::VIDEO_SOON, \block\BlockLib::getChoices($types)), 'absente du « + » du premier niveau');
		$this->assertFalse(in_array(BlockTypeLib::VIDEO_SOON, \block\BlockLib::getTypesByParent(\block\BlockTypeLib::SECTION, $types), TRUE), 'et de celui d\'une Section');

	}

	/**
	 * Le sommaire n'a pas de copie (`Block::type.placed`) : l'éditeur le marque posé une fois (`placed`), et
	 * sa barre comme la roue de sa rangée n'offrent pas Dupliquer (`BlockUi::getGestures()`). Son retrait
	 * rend le bouton qui le pose (`BlockLib::isPlaced()`, vue de `doDelete`).
	 */
	public function testPlacedInEditor(): void {

		$eLesson = $this->createLesson();

		$this->buildBlock($eLesson, BlockTypeLib::SUMMARY);
		$this->addBlock($eLesson, \block\BlockTypeLib::SECTION, 'Partie', NULL);

		$types = BlockOwnerLib::getTypes(self::OWNER);
		$placed = [];

		foreach(\block\BlockLib::getByOwnerAndReference(self::OWNER, $eLesson['id']) as $eBlock) {
			\block\BlockLib::fillEditor($eBlock, $types);
			$placed[$eBlock['type']] = $eBlock['placed'];
		}

		$this->assertEquals([BlockTypeLib::SUMMARY => TRUE, \block\BlockTypeLib::SECTION => FALSE], $placed, 'le sommaire est posé une fois, la Section non');

	}

	public function testRemovedWithItsBlocks(): void {

		$eLesson = $this->createLesson();

		[$eBlockSummary] = $this->buildBlock($eLesson, BlockTypeLib::SUMMARY);
		$this->buildBlock($eLesson, BlockTypeLib::VIDEO_SOON, ['title' => 'Vidéo 3.1', 'settings' => ['minutes' => '7']], $eBlockSummary);
		$this->addBlock($eLesson, \block\BlockTypeLib::TEXT, NULL, '<main><p>À côté</p></main>', $eBlockSummary);
		$this->addBlock($eLesson, \block\BlockTypeLib::SECTION, 'Partie', NULL);

		$this->assertEquals(4, $this->countBlocks($eLesson), 'le sommaire, ses deux blocs et une Section');

		\block\BlockLib::delete($this->reload($eBlockSummary));

		$this->assertEquals([\block\BlockTypeLib::SECTION], array_values(\block\BlockLib::getByOwnerAndReference(self::OWNER, $eLesson['id'])->getColumn('type')), 'le sommaire part avec ses blocs');
		$this->assertEquals(1, $this->countBlocks($eLesson), 'rien ne reste de sa colonne');
		$this->assertEquals([0], $this->getPositions($eLesson), 'rangs contigus');

	}

	public function testListAtReading(): void {

		$eLesson = $this->createLesson();

		$eBlockBefore = $this->addBlock($eLesson, \block\BlockTypeLib::SECTION, 'Les notions clés', NULL);
		[$eBlockSummary] = $this->buildBlock($eLesson, BlockTypeLib::SUMMARY);
		$eBlockFirst = $this->addBlock($eLesson, \block\BlockTypeLib::SECTION, 'Lire le tableau', NULL);
		$this->addBlock($eLesson, \block\BlockTypeLib::DIVIDER, NULL, NULL);
		$eBlockSecond = $this->addBlock($eLesson, \block\BlockTypeLib::SECTION, 'Rechercher', NULL);

		// Hors build(), dispense des tests : une ancre à la forme que `Block::anchor.format` accepte, seule de
		// la leçon ; la transaction s'annule.
		$eBlockSecond['anchor'] = 'rechercher';
		\block\BlockLib::update($eBlockSecond, ['anchor']);

		LessonLib::fillReadable($eLesson);

		$eBlockSummaryRead = $eLesson['cBlock'][$eBlockSummary['id']];

		$this->assertEquals([$eBlockFirst['id'], $eBlockSecond['id']], array_values($eBlockSummaryRead['cBlockSection']->getIds()), 'les Sections qui suivent le sommaire, dans leur ordre, sans celle d\'avant');
		$this->assertEquals('-'.$eBlockFirst['id'], $eLesson['cBlock'][$eBlockFirst['id']]['anchor'], 'une section sans ancre en reçoit une le temps de la lecture');
		$this->assertEquals('rechercher', $eLesson['cBlock'][$eBlockSecond['id']]['anchor'], 'une ancre posée reste la sienne');
		$this->assertEquals(NULL, $eLesson['cBlock'][$eBlockBefore['id']]['anchor'], 'la section d\'avant le sommaire n\'en reçoit pas');
		$this->assertEquals(NULL, $this->reload($eBlockFirst)['anchor'], 'rien ne s\'écrit');

		$eLessonWithout = $this->createLesson();
		$eBlockAlone = $this->addBlock($eLessonWithout, \block\BlockTypeLib::SECTION, 'Seule', NULL);

		LessonLib::fillReadable($eLessonWithout);

		$this->assertEquals(NULL, $eLessonWithout['cBlock'][$eBlockAlone['id']]['anchor'], 'une leçon sans sommaire garde ses sections telles quelles');

	}

}
?>
