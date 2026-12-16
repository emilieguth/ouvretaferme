<?php
namespace learning;

require_once __DIR__.'/LearningTutorialFixture.t.php';

/**
 * La recherche de `/tutoriels` (lot G61), appelée à chaque frappe : ce que la route prépare pour
 * l'omnibox, des modules et des leçons trouvés par leur nom, et des leçons trouvées par leur texte avec
 * le passage qui le porte.
 *
 * Le réseau des tutoriels est celui du décor (`LearningTutorialFixtureTest`) ; la recherche se lit
 * sans compte.
 *
 * Lancement : dev/test package=learning file=TutorialSearch
 */
class TutorialSearchTest extends LearningTutorialFixtureTest {

	/**
	 * Le texte se cherche sans tenir compte des accents ni de la casse, dans les seules leçons de la
	 * formation publiée du réseau des tutoriels : ni son brouillon, ni la formation publiée d'un autre
	 * réseau ne sortent, même quand leur texte porte le mot.
	 */
	public function testText(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->actAs($this->eUserAdmin);

		$eCourse = $this->createCourse($this->eStructureTutorial, Course::PUBLISHED, Course::PRIVATE);
		$eChapter = $this->createChapter($eCourse, 'zzTest module de la banque');

		$eLessonAccent = $this->createLessonWritten($eChapter, 'zzTest lettrer', 3);
		$this->createText($eLessonAccent, '<p>Chaque mois, le <b>rapprochement</b> bancaire relie un débit à son échéancier, qu\'il faut tenir à jour.</p>');

		$eLessonWithout = $this->createLessonWritten($eChapter, 'zzTest saisir', 3);
		$this->createText($eLessonWithout, '<p>Une facture se saisit depuis sa pièce.</p>');

		$eChapterDraft = $this->createChapter($this->createCourse($this->eStructureTutorial, Course::DRAFT, Course::PRIVATE), 'zzTest module en brouillon');
		$this->createText($this->createLessonWritten($eChapterDraft, 'zzTest brouillon', 3), '<p>Le rapprochement en brouillon.</p>');

		$eChapterOther = $this->createChapter($this->createCourse($this->getCommunity(self::COMMUNITY_EDUCATION), Course::PUBLISHED, Course::PRIVATE), 'zzTest module d\'un autre réseau');
		$this->createText($this->createLessonWritten($eChapterOther, 'zzTest autre réseau', 3), '<p>Le rapprochement d\'un autre réseau.</p>');

		$this->actAs(new \user\User());

		foreach(['echeancier', 'ÉCHÉANCIER', 'RAPPROCHEMENT', 'rapprochément'] as $query) {

			$data = $this->search($query);

			$this->assertEquals([$eLessonAccent['id']], array_keys($this->getExcerpts($data)), $query.' : seule la leçon publiée du réseau des tutoriels sort par son texte');
			$this->assertFalse($data->partial, $query.' : la liste est entière');

		}

		$this->assertEquals('…bancaire relie un débit à son échéancier, qu\'il faut tenir à jour.', $this->getExcerpts($this->search('echeancier'))[$eLessonAccent['id']], 'le passage coupe à un mot entier avant le mot cherché, avec son accent, et va jusqu\'au bout du texte quand il est proche');

		$excerpt = $this->getExcerpts($this->search('rapprochement'))[$eLessonAccent['id']];

		$this->assertTrue(str_contains($excerpt, '<b>') === FALSE, 'le passage est du texte, sans la mise en forme du bloc : '.$excerpt);

	}

	/**
	 * Un mot que la leçon ne montre pas, parce qu'il n'est que dans l'adresse d'un lien, ne la fait
	 * pas sortir, alors que le texte du lien la fait sortir.
	 */
	public function testAddressIgnored(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->actAs($this->eUserAdmin);

		$eChapter = $this->createChapter($this->createCourse($this->eStructureTutorial, Course::PUBLISHED, Course::PRIVATE), 'zzTest module des liens');
		$eLesson = $this->createLessonWritten($eChapter, 'zzTest lien', 3);
		$this->createText($eLesson, '<p>Lisez <a href="https://www.ouvretaferme.org/zzcachette">la fiche voisine</a> avant de commencer.</p>');

		$this->actAs(new \user\User());

		$this->assertEquals([], $this->getExcerpts($this->search('zzcachette')), 'le mot de l\'adresse ne fait pas sortir la leçon');
		$this->assertEquals([$eLesson['id']], array_keys($this->getExcerpts($this->search('fiche voisine'))), 'le texte du lien la fait sortir');

	}

	/**
	 * `%` et `_` se cherchent tels quels, et non comme les jokers de `LIKE`.
	 */
	public function testWildcards(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->actAs($this->eUserAdmin);

		$eChapter = $this->createChapter($this->createCourse($this->eStructureTutorial, Course::PUBLISHED, Course::PRIVATE), 'zzTest module des remises');

		$eLessonPercent = $this->createLessonWritten($eChapter, 'zzTest remise', 3);
		$this->createText($eLessonPercent, '<p>Une remise de 50 % sur le prix.</p>');

		$eLessonWeight = $this->createLessonWritten($eChapter, 'zzTest poids', 3);
		$this->createText($eLessonWeight, '<p>Un sac de 50 kg et un code A1B.</p>');

		$this->actAs(new \user\User());

		$this->assertEquals([$eLessonPercent['id']], array_keys($this->getExcerpts($this->search('50 %'))), '« 50 % » ne trouve pas « 50 kg »');
		$this->assertEquals([], $this->getExcerpts($this->search('A_B')), '« A_B » ne trouve pas « A1B »');

	}

	/**
	 * Une leçon trouvée par son nom ne sort pas une seconde fois par son texte. Un module ne sort par
	 * son nom que s'il mène à une leçon écrite, une leçon que si elle est écrite. En deçà de trois
	 * caractères, seuls les noms se cherchent, et un texte vide rend tous les noms.
	 */
	public function testNames(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->actAs($this->eUserAdmin);

		$eCourse = $this->createCourse($this->eStructureTutorial, Course::PUBLISHED, Course::PRIVATE);

		$eChapter = $this->createChapter($eCourse, 'zzTest module des stocks');
		$eLessonNamed = $this->createLessonWritten($eChapter, 'zzTest inventaire des stocks', 3);
		$this->createText($eLessonNamed, '<p>L\'inventaire se compte une fois par an.</p>');
		$eLessonText = $this->createLessonWritten($eChapter, 'zzTest clôture', 3);
		$this->createText($eLessonText, '<p>La clôture reprend l\'inventaire.</p>');
		$eLessonEmpty = $this->createLesson($eChapter, 'zzTest inventaire à venir', 3);

		$eChapterEmpty = $this->createChapter($eCourse, 'zzTest module inventaire à venir');
		$this->createLesson($eChapterEmpty, 'zzTest leçon à venir', 3);

		$this->actAs(new \user\User());

		$data = $this->search('Inventaire');

		$this->assertEquals([$eLessonNamed['id']], $this->getFound($data, 'cLesson'), 'la leçon écrite qui porte le mot dans son nom sort par son nom, pas celle à venir ('.$eLessonEmpty['id'].')');
		$this->assertEquals([$eLessonText['id']], array_keys($this->getExcerpts($data)), 'seule l\'autre sort par son texte');
		$this->assertEquals([], $this->getFound($data, 'cChapter'), 'le module à venir ne sort pas ('.$eChapterEmpty['id'].')');

		$data = $this->search('stocks');

		$this->assertEquals([$eChapter['id']], $this->getFound($data, 'cChapter'), 'le module qui mène à une leçon écrite sort par son nom');

		$data = $this->search('in');

		$this->assertEquals([$eLessonNamed['id']], $this->getFound($data, 'cLesson'), 'deux caractères cherchent les noms');
		$this->assertEquals([], $this->getExcerpts($data), 'et pas le texte');

		$data = $this->search('');

		$this->assertEquals([$eLessonNamed['id'], $eLessonText['id']], $this->getFound($data, 'cLesson'), 'un texte vide rend toutes les leçons écrites');
		$this->assertEquals([$eChapter['id']], $this->getFound($data, 'cChapter'), 'et tous les modules qui mènent à l\'une d\'elles');
		$this->assertEquals([], $this->getExcerpts($data), 'sans rien chercher dans le texte');

	}

	/**
	 * Vingt leçons au plus sortent par leur texte, dans l'ordre du programme, et la liste se dit alors
	 * coupée.
	 */
	public function testMax(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->actAs($this->eUserAdmin);

		$eChapter = $this->createChapter($this->createCourse($this->eStructureTutorial, Course::PUBLISHED, Course::PRIVATE), 'zzTest module nombreux');

		$lessons = [];

		foreach(range(1, LearningSetting::TUTORIAL_SEARCH_TEXT_MAX) as $number) {
			$lessons[] = $this->createLessonRepeated($eChapter, $number);
		}

		$this->actAs(new \user\User());

		$data = $this->search('zzrepris');

		$this->assertEquals($lessons, array_keys($this->getExcerpts($data)), 'vingt leçons sortent toutes');
		$this->assertFalse($data->partial, 'et tiennent dans la liste entière');

		$this->actAs($this->eUserAdmin);

		$lessonLast = $this->createLessonRepeated($eChapter, LearningSetting::TUTORIAL_SEARCH_TEXT_MAX + 1);

		$this->actAs(new \user\User());

		$data = $this->search('zzrepris');

		$this->assertEquals($lessons, array_keys($this->getExcerpts($data)), 'la vingt et unième ('.$lessonLast.') ne sort pas, les vingt premières du programme restent');
		$this->assertTrue($data->partial, 'la liste se dit coupée');

	}

	private function createLessonRepeated(Chapter $eChapter, int $number): int {

		$eLesson = $this->createLessonWritten($eChapter, 'zzTest leçon '.$number, 1);
		$this->createText($eLesson, '<p>Le mot zzrepris revient.</p>');

		return $eLesson['id'];

	}

	private function search(string $query): \stdClass {

		$data = $this->executeView('learning/tutorial:query', ['query' => $query], 'POST');

		if(is_string($data)) {
			throw new \Exception('la recherche lève '.$data);
		}

		return $data;

	}

	/**
	 * @return array<int, string> les passages, par leçon
	 */
	private function getExcerpts(\stdClass $data): array {

		$excerpts = [];

		foreach($data->cCourse as $eCourse) {
			foreach($eCourse['cChapter'] as $eChapter) {
				foreach($eChapter['cLesson'] as $eLesson) {
					if($eLesson['excerpt'] !== NULL) {
						$excerpts[$eLesson['id']] = $eLesson['excerpt'];
					}
				}
			}
		}

		return $excerpts;

	}

	/**
	 * @return int[] les modules ou les leçons trouvés par leur nom
	 */
	private function getFound(\stdClass $data, string $collection): array {

		$found = [];

		foreach($data->cCourse as $eCourse) {
			foreach($eCourse['cChapter'] as $eChapter) {

				$cElement = ($collection === 'cChapter') ? new \Collection([$eChapter['id'] => $eChapter]) : $eChapter['cLesson'];

				foreach($cElement as $eElement) {
					if($eElement['found']) {
						$found[] = $eElement['id'];
					}
				}

			}
		}

		return $found;

	}

	private function createText(Lesson $eLesson, string $content): void {

		$eBlock = new \block\Block([
			'owner' => BlockOwnerLib::LESSON,
			'reference' => $eLesson['id'],
			'eOwner' => $eLesson,
			'parent' => new \block\Block(),
		]);

		$fw = new \FailWatch();

		$eBlock->build(['type', 'content'], ['type' => \block\BlockTypeLib::TEXT, 'content' => $content], new \PropertyList('create'));

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('texte refusé : '.json_encode($fw->get())));

		\block\BlockLib::create($eBlock);

	}

}
?>
