<?php
namespace media;

require_once __DIR__.'/../../structure/test/StructureConnectionFixture.php';

/**
 * Le nettoyage des médias (`CleanLib::check()`, cron `media/cron/clean`).
 *
 * Ce qui s'y prouve :
 * 1. une image posée dans le pied de page d'un site (`website\Website.footer`) est retrouvée par
 *    `EditorLib::clean()` et repasse ACTIVE ; avant le correctif, elle restait SEARCHING et partait
 *    en DELETED à la fin du passage ;
 * 2. `MediaLib::clean()` réactive les médias par lots d'au plus 101 hashes, chacun une seule fois ;
 *    avant le correctif, le lot n'était jamais vidé, chaque élément au-delà du centième relançait une
 *    mise à jour sur toute la liste accumulée, et `product-vignette` tournait des heures ;
 * 3. une photo citée par une note (`note\Note.content`) repasse ACTIVE, et une photo que plus aucun
 *    contenu ne cite reste SEARCHING, que la fin du passage met en DELETED ; sans les notes parmi les
 *    contenus lus, la photo d'une note partirait comme l'orpheline ;
 * 4. le ménage des vignettes d'espèces (`StructureVignetteLib::clean()`) lit toutes les bases même
 *    quand l'une d'elles lève, en le journalisant, et remet alors en ACTIVE les vignettes du type
 *    passées en SEARCHING : une vignette orpheline n'y part pas, faute de savoir ce que citait la base
 *    illisible ; avant le correctif, l'exception arrêtait la boucle et le cron.
 *
 * Décor : un média fictif en SEARCHING et le site de F1, monté sous F1 avec son pied de page, ou une note du
 * décor F1, ou 102 comptes fictifs à vignette, ou une vignette d'espèce sur F1, F2 et F3 dont une base que la
 * sonde des vignettes rend illisible, dans une transaction annulée à la fin de chaque méthode.
 *
 * Lancement : dev/test package=media file=MediaClean
 */
class MediaCleanTest extends \Test {

	use \structure\StructureConnectionFixture;

	const HASH = 'zztestfootercleanaip';

	public function init(): void {

		// La note du dernier cas s'écrit dans la base de F1, migrée ici, avant la transaction de
		// `setUp()` : la migration qui pose les tables des notes sur une copie neuve est du DDL.
		$eStructure = \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId(\structure\FixtureLib::F1)
			->get();

		if($eStructure->notEmpty()) {
			\structure\StructureLib::keepConnection(fn() => \structure\FixtureLib::connect($eStructure, migrate: TRUE));
		}

	}

	public function setUp(): void {
		Media::model()->beginTransaction();
	}

	public function tearDown(): void {

		if(Media::model()->pdo()->inTransaction()) {
			Media::model()->rollBack();
		}

	}

	public function testFooterImageStaysActive(): void {

		$eStructure = \structure\StructureLib::getById(\structure\FixtureLib::F1);

		$eWebsiteDomain = $this->inStructure($eStructure, fn() => \reference\WebsiteDomainLib::getByStructure($eStructure));

		if($this->assertDecorPresent($eWebsiteDomain->empty(), 'la structure '.\structure\FixtureLib::F1.' du décor sans site') === FALSE) {
			return;
		}

		$eMedia = new Media([
			'type' => 'editor',
			'hash' => self::HASH,
			'status' => Media::SEARCHING,
		]);

		Media::model()->insert($eMedia);

		// Le site et son pied de page, sans `build()` : l'adresse est celle du test, le format de l'adresse a ses propres étapes
		$this->inStructure($eStructure, function() use($eStructure) {

			$eWebsite = new \website\Website([
				'structure' => $eStructure,
				'name' => 'zzTest site',
				'eWebsiteDomain' => new \reference\WebsiteDomain(['internalDomain' => 'zztest-pied-de-page'])
			]);

			\website\WebsiteLib::create($eWebsite);

			\website\Website::model()->update($eWebsite, [
				'footer' => '<div xyz="'.self::HASH.'"></div>'
			]);

		});

		MediaLib::getInstance('editor')->clean();

		$status = Media::model()
			->select('status')
			->whereId($eMedia['id'])
			->getValue('status');

		$this->assertEquals(Media::ACTIVE, $status, 'image du pied de page laissée en '.$status);

	}

	/**
	 * 3. un PDF de facture électronique (`invoicing-pdf`) ou d'exercice (`financial-year-pdf`) vit dans
	 *    une base structure_<id> : la passe le remet ACTIVE sans le chercher, et laisse DELETED ce qu'un
	 *    effacement voulu a marqué. Sous l'ancien type partagé `pdf-content`, seul `selling\PdfContent`
	 *    était cherché, et 581 de ces PDF partaient en DELETED sur la copie de prod du 03/10/2026.
	 */
	public function testStructurePdfStaysActive(): void {

		foreach(['invoicing-pdf', 'financial-year-pdf'] as $type) {

			$eMediaSearching = new Media([
				'type' => $type,
				'hash' => self::HASH,
				'status' => Media::SEARCHING,
			]);

			$eMediaDeleted = new Media([
				'type' => $type,
				'hash' => substr(self::HASH, 0, 19).'d',
				'status' => Media::DELETED,
			]);

			Media::model()->insert($eMediaSearching);
			Media::model()->insert($eMediaDeleted);

			MediaLib::getInstance($type)->clean();

			$statuses = Media::model()
				->select('id', 'status')
				->whereId('IN', [$eMediaSearching['id'], $eMediaDeleted['id']])
				->getCollection(index: 'id');

			$this->assertEquals(Media::ACTIVE, $statuses[$eMediaSearching['id']]['status'], $type.' cité depuis une base de structure, laissé en '.$statuses[$eMediaSearching['id']]['status']);
			$this->assertEquals(Media::DELETED, $statuses[$eMediaDeleted['id']]['status'], $type.' effacé volontairement, remis en '.$statuses[$eMediaDeleted['id']]['status']);

		}

	}

	/**
	 * Les modèles 3D importés vivent dans la base de chaque structure (`map\DecorUpload`) : lu depuis
	 * la base commune, comme le cron la laisse, le type levait « Package 'map' is not registered » et
	 * arrêtait toute la passe, verrou posé pour trois jours.
	 */
	public function testDecorUploadReadsStructureBases(): void {

		$eMediaOrphan = new Media([
			'type' => 'map-decor-upload',
			'hash' => substr(self::HASH, 0, 19).'m',
			'status' => Media::SEARCHING,
		]);

		Media::model()->insert($eMediaOrphan);

		// Le cron n'a aucune structure connectée, quand un test précédent de la classe en laisse une.
		$cleaned = \structure\StructureLib::keepConnection(function() {
			\structure\StructureLib::disconnectDatabase(array_diff_key(\Database::getPackages(), array_flip(\structure\StructureSetting::getPackages())));
			return MediaLib::getInstance('map-decor-upload')->clean();
		});

		$this->assertTrue($cleaned);
		$this->assertEquals(Media::SEARCHING, $this->getStatus($eMediaOrphan), 'modèle 3D orphelin réactivé alors que toutes les bases se lisent');

	}

	public function testNotePhotoStaysActive(): void {

		$eStructure = \structure\Structure::model()
			->select('id')
			->whereId(\structure\FixtureLib::F1)
			->get();

		$eUser = \user\User::model()
			->select('id')
			->whereEmail(\structure\FixtureLib::AUTHOR)
			->get();

		if($this->assertDecorPresent(($eStructure->notEmpty() and $eUser->notEmpty()), 'la structure F1 du décor et son administratrice, qui portent la note') === FALSE) {
			return;
		}

		$hashCited = substr(self::HASH, 0, 19).'n';
		$hashOrphan = substr(self::HASH, 0, 19).'o';

		$cMedia = new \Collection();

		foreach([$hashCited, $hashOrphan] as $hash) {

			$eMedia = new Media([
				'type' => 'editor',
				'hash' => $hash,
				'status' => Media::SEARCHING,
			]);

			Media::model()->insert($eMedia);
			$cMedia[$hash] = $eMedia;

		}

		// Le contenu s'écrit sous sa forme stockée, sans `build()` : ce test éprouve ce que `clean()` lit
		// en base, et `note/test/Note.t.php` éprouve déjà ce que `build()` garde d'une photo postée.
		$eNote = new \note\Note([
			'structure' => $eStructure,
			'title' => 'Photo du nettoyage',
			'content' => '<main><p>Avant</p><figure interactive="true"><image url="https://media.example.org/editor/'.$hashCited.'.jpg" color="#ffffff" width="1000" height="750" xyz="'.$hashCited.'" xyz-width="1000" xyz-height="750" xyz-version="1"/></figure></main>',
			'readers' => \note\Note::ADMIN,
			'createdBy' => $eUser,
			'cTarget' => new \Collection()
		]);

		// La note s'écrit dans la base de F1, migrée par `init()`, et la connexion se rend ensuite pour
		// que `clean()` parte de la base commune comme le cron.
		\structure\StructureLib::keepConnection(function() use($eStructure, $eNote) {
			\structure\FixtureLib::connect($eStructure, migrate: FALSE);
			\note\NoteLib::create($eNote);
		});

		MediaLib::getInstance('editor')->clean();

		$statuses = Media::model()
			->select('id', 'status')
			->whereId('IN', $cMedia->getIds())
			->getCollection(index: 'id');

		$this->assertEquals(Media::ACTIVE, $statuses[$cMedia[$hashCited]['id']]['status'], 'photo citée par une note laissée en '.$statuses[$cMedia[$hashCited]['id']]['status']);
		$this->assertEquals(Media::SEARCHING, $statuses[$cMedia[$hashOrphan]['id']]['status'], 'photo orpheline passée en '.$statuses[$cMedia[$hashOrphan]['id']]['status']);

	}

	public function testBatchesStayBounded(): void {

		$lib = new MediaCleanBatchProbeLib();

		// Deux lots au moins : 102 comptes fictifs portent une vignette, dans la transaction. Sans `UserLib::create()`,
		// qui écrirait un mot de passe et enverrait l'e-mail de bienvenue que ce cas n'éprouve pas.
		for($position = 0; $position < 102; $position++) {

			$eUser = new \user\User([
				'lastName' => 'Vignette '.$position,
				'email' => 'decor.media.vignette.'.$position.'@example.org',
				'vignette' => sprintf('zztestmediacleanvignette%06d', $position),
				'visibility' => \user\User::PRIVATE,
				'status' => \user\User::ACTIVE,
			]);

			\user\User::model()->insert($eUser);

		}

		$expected = \user\User::model()
			->where('vignette', '!=', NULL)
			->count();

		$this->assertTrue($expected > 101, 'moins de 102 vignettes en base : le lot ne se remplit jamais, le cas ne s\'éprouve pas ('.$expected.')');

		$lib->clean();

		$this->assertTrue(max($lib->batches ?: [0]) <= 101, 'lot de '.max($lib->batches ?: [0]).' hashes');
		$this->assertEquals($expected, array_sum($lib->batches), 'hashes envoyés au total');

	}

	public function testUnreadableStructureKeepsVignettes(): void {

		$eMediaOrphan = new Media([
			'type' => 'plant-vignette',
			'hash' => substr(self::HASH, 0, 19).'v',
			'status' => Media::SEARCHING,
		]);

		$eMediaDeleted = new Media([
			'type' => 'plant-vignette',
			'hash' => substr(self::HASH, 0, 19).'w',
			'status' => Media::DELETED,
		]);

		Media::model()->insert($eMediaOrphan);
		Media::model()->insert($eMediaDeleted);

		// Trois structures du décor citent chacune une vignette d'espèce, posée sur sa première espèce dans la
		// transaction : une base au milieu du parcours peut alors lever sans être la seule ni la dernière.
		foreach([\structure\FixtureLib::F1, \structure\FixtureLib::F2, \structure\FixtureLib::F3] as $position => $structure) {

			$eStructure = \structure\StructureLib::getById($structure);

			$this->inStructure($eStructure, function() use($eStructure, $position) {

				$ePlant = \plant\Plant::model()
					->select('id')
					->whereStructure($eStructure)
					->sort('id')
					->get();

				if($this->assertDecorPresent($ePlant->notEmpty(), 'une espèce dans la base de la structure #'.$eStructure['id']) === FALSE) {
					return;
				}

				// La vignette s'écrit sous sa forme stockée, sans l'envoi d'une image que ce cas n'éprouve pas
				\plant\Plant::model()->update($ePlant, [
					'vignette' => sprintf('zztestmediacleanplant%09d', $position),
				]);

			});

		}

		$libControl = new MediaCleanPlantVignetteProbeLib();
		$libControl->clean();

		$this->assertEquals(Media::SEARCHING, $this->getStatus($eMediaOrphan), 'vignette orpheline réactivée alors que toutes les bases se lisent');

		$structureIds = array_keys($libControl->hashesByStructure);

		if($this->assertDecorPresent(count($structureIds) > 2, 'trois structures au moins qui citent une vignette d\'espèce') === FALSE) {
			return;
		}

		// Une base au milieu du parcours, qui cite elle-même des vignettes.
		$structureFailing = $structureIds[intdiv(count($structureIds), 2)];

		$warnings = [];

		set_error_handler(function(int $code, string $message) use(&$warnings): bool {
			$warnings[] = $message;
			return TRUE;
		});

		try {
			$libFailing = new MediaCleanPlantVignetteProbeLib($structureFailing);
			$libFailing->clean();
		} finally {
			restore_error_handler();
		}

		$hashesExpected = $libControl->hashesByStructure;
		unset($hashesExpected[$structureFailing]);

		$this->assertEquals(['Vignettes plant-vignette non lues pour la structure #'.$structureFailing.' : Base illisible'], $warnings);
		$this->assertEquals($hashesExpected, $libFailing->hashesByStructure, 'vignettes réactivées par les autres structures');
		$this->assertEquals(Media::ACTIVE, $this->getStatus($eMediaOrphan), 'vignette orpheline laissée à la suppression malgré une base illisible');
		$this->assertEquals(Media::DELETED, $this->getStatus($eMediaDeleted), 'vignette effacée volontairement remise en service');

	}

	private function getStatus(Media $eMedia): string {

		return Media::model()
			->select('status')
			->whereId($eMedia['id'])
			->getValue('status');

	}

}

/**
 * Les vignettes d'espèces, dont on retient le nombre de hashes réactivés par structure, et dont la base
 * de `$structureFailing` lève à la lecture.
 */
class MediaCleanPlantVignetteProbeLib extends PlantVignetteLib {

	public array $hashesByStructure = [];

	public function __construct(
		private ?int $structureFailing = NULL
	) {
		$this->type = 'plant-vignette';
		parent::__construct();
	}

	protected function getHashesByStructure(\structure\Structure $eStructure): array {

		if($eStructure['id'] === $this->structureFailing) {
			throw new \Exception('Base illisible');
		}

		$hashes = parent::getHashesByStructure($eStructure);

		if($hashes !== []) {
			$this->hashesByStructure[$eStructure['id']] = count($hashes);
		}

		return $hashes;

	}

}

/**
 * Les vignettes d'utilisateur, dont on retient la taille de chaque lot au lieu d'écrire.
 */
class MediaCleanBatchProbeLib extends MediaLib {

	public array $batches = [];

	public function __construct() {

		$this->type = 'user-vignette';
		$this->settings = MediaSetting::$types[$this->type];
		$this->field = $this->settings['field'];

	}

	protected function activeMedias(array $hashes): void {
		$this->batches[] = count($hashes);
	}

}
?>
