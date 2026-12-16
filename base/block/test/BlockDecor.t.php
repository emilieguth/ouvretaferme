<?php
namespace block;

/**
 * Une leçon neuve et ses blocs, montés dans la transaction de la méthode qui les emploie, sans rien
 * lire de la base de dev : une formation de l'équipe (sans réseau, `Course::isTeam()`), un module et une
 * leçon, écrits par un utilisateur fictif. Les tests du moteur qui en héritent ne lisent ni droit ni
 * réseau, seulement les blocs : ils se passent ainsi du décor de structures de `LearningFixtureTest`.
 * La classe est abstraite, et l'exécuteur la saute.
 */
abstract class BlockDecorTest extends \dev\TransactionTest {

	const OWNER = \learning\BlockOwnerLib::LESSON;

	protected function getTransactionModel(): \ModuleModel {
		return Block::model();
	}

	protected function createLesson(): \learning\Lesson {

		$eUser = new \user\User([
			'firstName' => 'Bloc',
			'lastName' => 'Décor',
			'email' => 'block-decor-'.uniqid().'@example.org',
			'visibility' => \user\User::PRIVATE,
			'roleCustomer' => FALSE,
			'roleProducer' => FALSE,
			'roleConsultant' => FALSE,
			'roleTeacher' => TRUE,
		]);

		// Hors build(), dispense des tests : le domaine réservé et uniqid() assurent ce que build() vérifierait de l'adresse.
		\user\UserLib::create($eUser);

		// La formation retient son auteur (`createdBy`), lu sur l'utilisateur connecté.
		\user\ConnectionLib::setOnline($eUser);

		$fw = new \FailWatch();

		$eCourse = \learning\CourseLib::getCreateElement();
		$eCourse->build(\learning\CourseLib::getPropertiesCreate(), ['name' => 'zzTest formation à blocs', 'type' => \learning\Course::ONLINE], new \PropertyList('create'));

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('formation refusée : '.json_encode($fw->get())));

		\learning\CourseLib::create($eCourse);

		$eChapter = new \learning\Chapter(['course' => $eCourse]);
		$eChapter->build(['name'], ['name' => 'Module'], new \PropertyList('create'));

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('module refusé : '.json_encode($fw->get())));

		\learning\ChapterLib::create($eChapter);

		$eLesson = new \learning\Lesson(['course' => $eCourse, 'chapter' => $eChapter]);
		$eLesson->build(['name', 'minutes'], ['name' => 'Leçon à blocs', 'minutes' => 10], new \PropertyList('create'));

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('leçon refusée : '.json_encode($fw->get())));

		\learning\LessonLib::create($eLesson);

		return $eLesson;

	}

	/**
	 * Un bloc rangé en dernier de sa fratrie, de premier niveau ou sous `$eBlockParent` ; un parent naît
	 * avec son premier enfant, qui prend le titre et le texte.
	 */
	protected function addBlock(\learning\Lesson $eLesson, string $type, ?string $title, ?string $content, Block $eBlockParent = new Block(), array $values = []): Block {

		$variants = BlockTypeLib::getVariants($type);

		// Hors build(), dispense des tests : build() jugerait le type contre la place, et le décor pose aussi
		// les formes d'avant la reprise en conteneurs, que la place refuse désormais. La transaction s'annule.
		$eBlock = new Block([
			'owner' => self::OWNER,
			'reference' => $eLesson['id'],
			'parent' => $eBlockParent,
			'type' => $type,
			'variant' => ($variants === []) ? NULL : $variants[0],
			'title' => $title,
			'content' => $content,
			'url' => NULL,
			'anchor' => NULL,
		] + $values);

		BlockLib::create($eBlock);

		return $eBlock;

	}

	/**
	 * Une ligne posée telle quelle, en dernier de sa fratrie : les formes d'avant la reprise en conteneurs
	 * (un volet `block-item` sous un Accordéon, un Encadré qui porte son texte, une Section sans variante
	 * suivie d'un bloc de premier niveau), que `BlockLib::create()` n'écrit plus.
	 */
	protected function insertFormer(\learning\Lesson $eLesson, string $type, ?string $title, ?string $content, Block $eBlockParent = new Block(), ?string $variant = NULL): Block {

		$eBlock = new Block([
			'owner' => self::OWNER,
			'reference' => $eLesson['id'],
			'parent' => $eBlockParent,
			'type' => $type,
			'variant' => $variant,
			'title' => $title,
			'content' => $content,
			'media' => NULL,
			'url' => NULL,
			'settings' => [],
			'anchor' => NULL,
			'position' => Block::model()->whereOwner(self::OWNER)->whereReference($eLesson['id'])->whereParent($eBlockParent)->count(),
		]);

		// Hors build() et hors BlockLib, dispense des tests : ces formes sont celles que la reprise prend,
		// et que le produit refuse désormais d'écrire.
		Block::model()->insert($eBlock);

		return $eBlock;

	}

	protected function reload(Block $eBlock): Block {
		return BlockLib::getById($eBlock['id']);
	}

	protected function countBlocks(\learning\Lesson $eLesson): int {
		return Block::model()->whereOwner(self::OWNER)->whereReference($eLesson['id'])->count();
	}

	protected function getPositions(\learning\Lesson $eLesson): array {
		return array_values(BlockLib::getByOwnerAndReference(self::OWNER, $eLesson['id'])->getColumn('position'));
	}

	protected function getTextsOf(\Collection $cBlock): array {
		return array_values(array_map(fn(?string $content) => ($content === NULL) ? '' : strip_tags($content), $cBlock->getColumn('content')));
	}

}
?>
